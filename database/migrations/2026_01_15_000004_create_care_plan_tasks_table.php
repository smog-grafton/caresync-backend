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
        Schema::create('care_plan_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('care_plan_id')->constrained()->onDelete('cascade');
            $table->foreignId('task_id')->nullable()->constrained('tasks')->onDelete('set null');
            $table->string('intervention_key')->nullable(); // Key to identify which intervention generated this task
            $table->date('scheduled_date');
            $table->enum('status', ['pending', 'completed', 'missed', 'cancelled'])->default('pending');
            $table->timestamps();

            $table->index(['care_plan_id', 'scheduled_date']);
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('care_plan_tasks');
    }
};
