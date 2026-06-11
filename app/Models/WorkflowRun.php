<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowRun extends Model
{
    protected $fillable = [
    'workflow_id',
    'status',
    'started_at',
    'finished_at'
];

 protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime'
    ];

public function steps()
{
    return $this->hasMany(WorkflowStepRun::class);
}
public function workflow()
{
    return $this->belongsTo(
        Workflow::class
    );
}
}
