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
        Schema::create('workflow_runs', function (Blueprint $table) {
    $table->id();

    $table->foreignId('workflow_id')
          ->constrained()
          ->cascadeOnDelete();

    $table->enum('status', ['running', 'success', 'failed', 'cancelled'])
          ->default('running');

    $table->timestamp('started_at')->nullable();
    $table->timestamp('finished_at')->nullable();

    $table->timestamps();

    $table->index(['workflow_id', 'status']);
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_runs');
    }
};
