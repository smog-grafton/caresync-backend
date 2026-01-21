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
        if (!Schema::hasTable('care_notes')) {
            Schema::create('care_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('resident_id')->constrained('residents')->onDelete('cascade');
                $table->foreignId('visit_id')->nullable()->constrained('visits')->onDelete('set null');
                $table->foreignId('staff_id')->constrained('users')->onDelete('cascade');
                $table->enum('mood', ['stable', 'improved', 'declined', 'critical'])->default('stable')->index();
                $table->text('condition_summary');
                $table->json('tasks_completed')->nullable(); // Array of task IDs or task details
                $table->text('observations')->nullable();
                $table->text('risks_noted')->nullable();
                $table->json('metadata')->nullable(); // Additional flexible data
                $table->timestamps();
                $table->softDeletes();

                $table->index(['resident_id', 'created_at']);
                $table->index(['staff_id', 'created_at']);
                $table->index(['visit_id', 'created_at']);
                $table->index('created_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('care_notes');
    }
};
