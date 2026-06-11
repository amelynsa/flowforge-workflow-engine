<?php

namespace App\Jobs;

use App\Models\WorkflowRun;
use App\Models\WorkflowStepRun;
use App\Services\DAGParser;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExecuteWorkflowJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;
    public $timeout = 300;

    public function __construct(
        public int $workflowRunId,
        public array $workflowDefinition,
        public int $maxRetries = 3
    ) {}

    public function handle(): void
{
    $run = WorkflowRun::find($this->workflowRunId);

    if (!$run || $run->status !== 'running') {
        return;
    }

    try {
        $parser = new DAGParser();

        if (!$parser->validate($this->workflowDefinition)) {
            $this->logStepSafe($run, 'dag_validation', 'failed', 'Cycle detected in workflow');
            $this->finalizeRun($run);
            return;
        }

        $sortedSteps = $parser->topologicalSort($this->workflowDefinition);

        foreach ($sortedSteps as $step) {
            $this->executeStepWithRetry($run, $step);
        }

        $this->finalizeRun($run);

    } catch (\Throwable $e) {

        // 🔴 SAFEGUARD 1: error utama
        $this->logStepSafe($run, 'job', 'failed', 'Job error: ' . $e->getMessage());

        $run->fresh()->update([
            'status' => 'failed',
            'finished_at' => now(),
        ]);

    } finally {

        // 🔴 SAFEGUARD 2 (PALING PENTING)
        // Pastikan tidak ada status "running" yang lolos
        $freshRun = $run->fresh();

        if ($freshRun && $freshRun->status === 'running') {
            $freshRun->update([
                'status' => 'failed',
                'finished_at' => now(),
            ]);
        }
    }
}

    private function executeStepWithRetry(WorkflowRun $run, string $step): void
    {
        $attempt = 0;
        $success = false;

        while ($attempt < $this->maxRetries && !$success) {
            $attempt++;

            try {
                $this->logStep($run, $step, 'running', "Attempt {$attempt} started");

                usleep(200000);

                $this->logStep($run, $step, 'success', "Completed successfully on attempt {$attempt}");

                $success = true;
            } catch (\Throwable $e) {
                $this->logStepSafe($run, $step, 'failed', "Attempt {$attempt} failed: " . $e->getMessage());

                if ($attempt >= $this->maxRetries) {
                    $this->logStepSafe($run, $step, 'failed', "Max retries ({$this->maxRetries}) exceeded");
                } else {
                    usleep(300000);
                }
            }
        }
    }

    private function logStep(WorkflowRun $run, string $step, string $status, string $message): void
    {
        WorkflowStepRun::create([
            'workflow_run_id' => $run->id,
            'step' => $step,
            'status' => $status,
            'log' => json_encode([
                'timestamp' => now()->toISOString(),
                'level' => $status === 'failed' ? 'error' : 'info',
                'message' => $message,
            ]),
        ]);
    }

    /**
     * Safe logging — never throws. Used in catch blocks
     * where a second exception would hide the original error.
     */
    private function logStepSafe(WorkflowRun $run, string $step, string $status, string $message): void
    {
        try {
            $this->logStep($run, $step, $status, $message);
        } catch (\Throwable $e) {
            // Swallow — never let logging kill the job
            logger()->error('WorkflowStepRun log failed', [
                'run_id' => $run->id,
                'step' => $step,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function finalizeRun(WorkflowRun $run): void
    {
        $hasFailed = WorkflowStepRun::where('workflow_run_id', $run->id)
            ->where('status', 'failed')
            ->exists();

        $hasSuccess = WorkflowStepRun::where('workflow_run_id', $run->id)
            ->where('status', 'success')
            ->exists();

        if ($hasFailed && $hasSuccess) {
            $status = 'partial_success';
        } elseif ($hasFailed) {
            $status = 'failed';
        } else {
            $status = 'success';
        }

        // Use fresh() to avoid stale model state
        $run->fresh()->update([
            'status' => $status,
            'finished_at' => now(),
        ]);
    }
}
