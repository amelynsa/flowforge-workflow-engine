<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Workflow extends Model
{
    protected $fillable = [
        'tenant_id',
        'name',
    ];

    public function versions()
    {
        return $this->hasMany(WorkflowVersion::class);
    }

    public function latestVersion()
    {
        return $this->hasOne(WorkflowVersion::class)->latestOfMany();
    }

    public function runs()
    {
        return $this->hasMany(WorkflowRun::class);
    }
}
