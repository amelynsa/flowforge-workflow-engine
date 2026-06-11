<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowVersion extends Model
{
    protected $fillable = [
        'workflow_id',
        'version',
        'definition',
    ];

    protected $casts = [
        'definition' => 'array',
    ];

    public function workflow()
    {
        return $this->belongsTo(
            Workflow::class
        );
    }
}
