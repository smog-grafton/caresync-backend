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
        if (!Schema::hasTable('incident_tasks')) {
            Schema::create('incident_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('incident_id')->constrained('incidents')->onDelete('cascade');
                $table->foreignId('task_id')->constrained('tasks')->onDelete('cascade');
                $table->enum('task_type', ['corrective_action', 'preventive_measure', 'follow_up', 'review'])->default('corrective_action');
                $table->timestamps();

                $table->unique(['incident_id', 'task_id']);
                $table->index('incident_id');
                $table->index('task_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('incident_tasks');
    }
};
