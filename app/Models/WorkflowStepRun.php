<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowStepRun extends Model
{
    protected $fillable = [
    'workflow_run_id',
    'step',
    'status',
    'log'
];
public function run()
{
    return $this->belongsTo(WorkflowRun::class);
}
}
