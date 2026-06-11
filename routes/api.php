<?php

use Illuminate\Support\Facades\Route;

use App\Services\DAGParser;
use App\Services\WorkflowExecutor;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\WorkflowController;

/*
|--------------------------------------------------------------------------
| TEST ROUTES (DEV ONLY - REMOVE IN PRODUCTION)
|--------------------------------------------------------------------------
*/

Route::get('/dag-test', function () {

    $workflow = [
        'nodes' => [
            ['id' => 'A'],
            ['id' => 'B'],
            ['id' => 'C'],
        ],
        'edges' => [
            ['from' => 'A', 'to' => 'B'],
            ['from' => 'B', 'to' => 'C'],
        ]
    ];

    return (new DAGParser())->topologicalSort($workflow);
});

Route::get('/executor-test', function () {

    return response()->json(
        (new WorkflowExecutor())->run(['A', 'B', 'C'])
    );
});


/*
|--------------------------------------------------------------------------
| AUTH (PUBLIC)
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);


/*
|--------------------------------------------------------------------------
| PROTECTED ROUTES (JWT)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:api', 'throttle:60,1'])->group(function () {

    /*
    |--------------------------------------
    | READ ACCESS (all authenticated users)
    |--------------------------------------
    */

    Route::get('/workflows', [WorkflowController::class, 'index']);
    Route::get('/workflows/stats', [WorkflowController::class, 'stats']);
    Route::get('/workflows/runs', [WorkflowController::class, 'runs']);
    Route::get('/workflows/runs/{id}', [WorkflowController::class, 'runDetail']);
    Route::get('/workflows/{id}/stream', [WorkflowController::class, 'stream']);
    Route::get('/workflows/{id}', [WorkflowController::class, 'show'])
        ->where('id', '[0-9]+');


    /*
    |--------------------------------------
    | EDITOR + ADMIN
    |--------------------------------------
    */

    Route::middleware('role:admin,editor')->group(function () {

        Route::post('/workflows', [WorkflowController::class, 'store']);
        Route::post('/workflows/trigger', [WorkflowController::class, 'trigger']);

        Route::put('/workflows/{id}', [WorkflowController::class, 'update']);
        Route::post('/workflows/{id}/rollback/{version}', [WorkflowController::class, 'rollback']);
    });


    /*
    |--------------------------------------
    | ADMIN ONLY
    |--------------------------------------
    */

    Route::middleware('role:admin')->group(function () {
        Route::delete('/workflows/{id}', [WorkflowController::class, 'destroy']);
    });

});
