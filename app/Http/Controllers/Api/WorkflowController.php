<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Models\WorkflowRun;
use App\Models\WorkflowStepRun;
use App\Jobs\ExecuteWorkflowJob;
use App\Services\DAGParser;

class WorkflowController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'definition' => 'required|array',
        ]);

        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        DB::beginTransaction();

        try {
            $workflow = Workflow::create([
                'tenant_id' => $tenantId,
                'name' => $request->name,
            ]);

            WorkflowVersion::create([
                'workflow_id' => $workflow->id,
                'version' => 1,
                'definition' => $request->definition,
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Workflow created',
                'data' => $workflow->load('versions'),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Failed to create workflow',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function trigger(Request $request)
    {
        $data = $request->validate([
            'workflow_id' => 'required|exists:workflows,id',
            'nodes' => 'present|array',
            'edges' => 'present|array',
            'max_retries' => 'nullable|integer|min:1|max:5',
        ]);

        DB::beginTransaction();

        try {
            $workflow = Workflow::where('id', $data['workflow_id'])
                ->where('tenant_id', Auth::user()->tenant_id)
                ->first();

            if (!$workflow) {
                return response()->json([
                    'message' => 'Workflow not found',
                ], 404);
            }

            $parser = new DAGParser();
            $workflowDefinition = [
                'nodes' => $data['nodes'],
                'edges' => $data['edges'],
            ];

            if (!$parser->validate($workflowDefinition)) {
                return response()->json([
                    'message' => 'Cycle detected in workflow',
                ], 422);
            }

            $run = WorkflowRun::create([
                'workflow_id' => $workflow->id,
                'status' => 'running',
                'started_at' => now(),
            ]);

            dispatch(new ExecuteWorkflowJob(
                $run->id,
                $workflowDefinition,
                $data['max_retries'] ?? 3
            ));

            DB::commit();

            return response()->json([
                'workflow_run_id' => $run->id,
                'status' => 'running',
                'message' => 'Workflow execution started',
            ], 202);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Workflow trigger failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function stream($id)
    {
        return response()->stream(function () use ($id) {
            $lastStepCount = 0;
            $completed = false;
            $maxIterations = 150;
            $iterations = 0;

            while (!$completed && $iterations < $maxIterations) {
                $iterations++;

                $run = WorkflowRun::find($id);

                if (!$run) {
                    echo "data: " . json_encode(['error' => 'Run not found']) . "\n\n";
                    ob_flush();
                    flush();
                    break;
                }

                $steps = WorkflowStepRun::where('workflow_run_id', $id)
                    ->orderBy('id', 'desc')
                    ->limit(50)
                    ->get()
                    ->reverse();

                $stepCount = $steps->count();
                $isTerminal = in_array($run->status, ['success', 'failed', 'partial_success']);

                if ($stepCount > $lastStepCount || $isTerminal) {
                    $formattedSteps = $steps->map(function ($step) {
                        $logData = json_decode($step->log, true) ?? ['message' => $step->log];

                        return [
                            'id' => $step->id,
                            'step' => $step->step,
                            'status' => $step->status,
                            'message' => $logData['message'] ?? $step->log,
                            'timestamp' => $logData['timestamp'] ?? $step->created_at?->toISOString(),
                            'level' => $logData['level'] ?? 'info',
                        ];
                    });

                    echo "data: " . json_encode([
                        'run_id' => $run->id,
                        'status' => $run->status,
                        'started_at' => $run->started_at?->toISOString(),
                        'finished_at' => $run->finished_at?->toISOString(),
                        'steps' => $formattedSteps,
                        'completed' => $isTerminal,
                    ]) . "\n\n";

                    ob_flush();
                    flush();
                    $lastStepCount = $stepCount;
                }

                if ($isTerminal) {
                    $completed = true;
                } else {
                    sleep(2);
                }
            }

            echo "data: " . json_encode(['stream_complete' => true]) . "\n\n";
            ob_flush();
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function stats()
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        $stats = WorkflowRun::whereHas('workflow', function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId);
        })
        ->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as success,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
            SUM(CASE WHEN status = 'partial_success' THEN 1 ELSE 0 END) as partial_success,
            SUM(CASE WHEN status = 'running' THEN 1 ELSE 0 END) as running
        ")
        ->first();

        return response()->json($stats);
    }

    public function runs(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        $query = WorkflowRun::whereHas('workflow', function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId);
        })
        ->with('workflow:id,name');

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        return response()->json(
            $query->latest()->paginate(10)
        );
    }

    public function runDetail($id)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        $run = WorkflowRun::whereHas('workflow', function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId);
        })
        ->with(['steps', 'workflow:id,name'])
        ->findOrFail($id);

        return response()->json($run);
    }

    public function index()
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        $workflows = Workflow::where('tenant_id', $tenantId)
            ->with('latestVersion')
            ->latest()
            ->paginate(10);

        return response()->json($workflows);
    }

    public function show($id)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        $workflow = Workflow::where('tenant_id', $tenantId)
            ->with(['versions' => function ($q) {
                $q->orderBy('version', 'desc');
            }])
            ->findOrFail($id);

        return response()->json([
            'data' => $workflow,
            'latest_version' => $workflow->versions->first(),
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        $workflow = Workflow::where('tenant_id', $tenantId)
            ->findOrFail($id);

        $latestVersion = WorkflowVersion::where('workflow_id', $workflow->id)
            ->max('version');

        WorkflowVersion::create([
            'workflow_id' => $workflow->id,
            'version' => $latestVersion + 1,
            'definition' => $request->definition,
        ]);

        $workflow->update([
            'name' => $request->name,
        ]);

        return response()->json([
            'message' => 'Workflow updated',
        ]);
    }

    public function destroy($id)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        $workflow = Workflow::where('tenant_id', $tenantId)
            ->findOrFail($id);

        $workflow->delete();

        return response()->json([
            'message' => 'Workflow deleted',
        ]);
    }

    public function rollback($id, $version)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $tenantId = $user->tenant_id;

        $workflow = Workflow::where('tenant_id', $tenantId)
            ->findOrFail($id);

        $oldVersion = WorkflowVersion::where('workflow_id', $workflow->id)
            ->where('version', $version)
            ->firstOrFail();

        $latestVersion = WorkflowVersion::where('workflow_id', $workflow->id)
            ->max('version');

        WorkflowVersion::create([
            'workflow_id' => $workflow->id,
            'version' => $latestVersion + 1,
            'definition' => $oldVersion->definition,
        ]);

        return response()->json([
            'message' => "Rollback to version {$version}",
        ]);
    }
}
