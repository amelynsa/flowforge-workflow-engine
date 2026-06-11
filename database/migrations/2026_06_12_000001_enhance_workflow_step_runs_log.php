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
        Schema::table('workflow_step_runs', function (Blueprint $table) {
            $table->json('log')->nullable()->change();
            $table->index(['workflow_run_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('workflow_step_runs', function (Blueprint $table) {
            $table->text('log')->nullable()->change();
            $table->dropIndex(['workflow_run_id', 'status']);
        });
    }
};
