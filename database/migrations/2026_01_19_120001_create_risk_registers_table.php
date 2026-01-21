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
        if (!Schema::hasTable('risk_registers')) {
            Schema::create('risk_registers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('resident_id')->constrained('residents')->onDelete('cascade');
                $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
                $table->foreignId('business_id')->nullable()->constrained('businesses')->onDelete('cascade');
                
                $table->enum('risk_type', [
                    'fall_risk',
                    'allergy_risk',
                    'behavioral_risk',
                    'medication_sensitivity',
                    'infection_risk',
                    'mobility_risk',
                    'cognitive_risk',
                    'nutritional_risk',
                    'pressure_ulcer_risk',
                    'wandering_risk',
                    'choking_risk',
                    'other'
                ])->index();
                
                $table->enum('severity', ['low', 'medium', 'high', 'critical'])->default('medium')->index();
                
                $table->string('title', 255);
                $table->text('description');
                $table->text('mitigation_plan')->nullable(); // How to prevent/manage the risk
                $table->text('triggers')->nullable(); // What triggers this risk
                $table->text('interventions')->nullable(); // What to do if risk occurs
                
                $table->boolean('active')->default(true)->index();
                $table->date('identified_date')->nullable();
                $table->date('review_date')->nullable(); // Next review date
                $table->date('resolved_date')->nullable();
                
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->onDelete('set null');
                $table->timestamp('last_reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                
                $table->json('linked_incidents')->nullable(); // Array of incident IDs
                $table->json('linked_medications')->nullable(); // Array of medication IDs
                $table->json('metadata')->nullable();
                
                $table->timestamps();
                $table->softDeletes();
                
                // Indexes for common queries
                $table->index('resident_id');
                $table->index('created_by');
                $table->index(['resident_id', 'active']);
                $table->index(['resident_id', 'severity', 'active']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('risk_registers');
    }
};
