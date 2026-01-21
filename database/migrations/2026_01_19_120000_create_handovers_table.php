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
        if (!Schema::hasTable('handovers')) {
            Schema::create('handovers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('resident_id')->constrained('residents')->onDelete('cascade');
                $table->foreignId('visit_id')->nullable()->constrained('visits')->onDelete('set null');
                $table->foreignId('from_staff_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('to_staff_id')->nullable()->constrained('users')->onDelete('set null');
                $table->foreignId('business_id')->nullable()->constrained('businesses')->onDelete('cascade');
                
                $table->dateTime('shift_start');
                $table->dateTime('shift_end');
                $table->enum('shift_type', ['morning', 'afternoon', 'evening', 'night', 'custom'])->default('custom');
                
                $table->text('summary_notes')->nullable();
                $table->json('outstanding_medications')->nullable(); // Array of medication IDs or details
                $table->json('outstanding_tasks')->nullable(); // Array of task IDs or details
                $table->json('open_incidents')->nullable(); // Array of incident IDs or details
                $table->json('high_risk_flags')->nullable(); // Array of risk register IDs or details
                $table->json('care_observations')->nullable(); // Key observations from shift
                $table->json('metadata')->nullable(); // Additional flexible data
                
                $table->enum('status', ['pending', 'acknowledged', 'reviewed'])->default('pending')->index();
                $table->timestamp('acknowledged_at')->nullable();
                $table->foreignId('acknowledged_by')->nullable()->constrained('users')->onDelete('set null');
                $table->text('acknowledgment_notes')->nullable();
                
                $table->timestamps();
                $table->softDeletes();
                
                // Indexes for common queries
                $table->index('resident_id');
                $table->index('from_staff_id');
                $table->index('to_staff_id');
                $table->index('shift_start');
                $table->index('shift_end');
                $table->index(['resident_id', 'shift_start']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('handovers');
    }
};
