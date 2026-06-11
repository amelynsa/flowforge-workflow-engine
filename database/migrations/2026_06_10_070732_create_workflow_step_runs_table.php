<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('workflow_step_runs', function (Blueprint $table) {
        $table->id();
        $table->string('step');
        $table->string('status')->default('running');
        $table->text('log')->nullable();
        $table->timestamps();
        $table->foreignId('workflow_run_id')
    ->constrained('workflow_runs')
    ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_step_runs');
    }
};
