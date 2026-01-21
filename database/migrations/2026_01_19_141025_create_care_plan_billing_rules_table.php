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
        if (!Schema::hasTable('care_plan_billing_rules')) {
            Schema::create('care_plan_billing_rules', function (Blueprint $table) {
                $table->id();
                
                // Foreign key
                $table->foreignId('care_plan_id')->unique()->constrained()->cascadeOnDelete();
                
                // Billing model
                $table->enum('billing_model', ['monthly_flat', 'per_visit', 'per_task', 'hybrid', 'custom'])->default('monthly_flat');
                
                // Base fees
                $table->decimal('base_monthly_fee', 10, 2)->default(0);
                $table->decimal('base_weekly_fee', 10, 2)->default(0);
                
                // Per-unit rates
                $table->decimal('visit_rate', 10, 2)->default(0);
                $table->decimal('task_rate', 10, 2)->default(0);
                $table->decimal('incident_rate', 10, 2)->default(0);
                $table->decimal('medication_rate', 10, 2)->default(0);
                
                // Billing cycle
                $table->enum('billing_cycle', ['weekly', 'bi_weekly', 'monthly', 'quarterly'])->default('monthly');
                
                // Automation settings
                $table->boolean('auto_generate')->default(false);
                $table->boolean('bill_visits')->default(true);
                $table->boolean('bill_tasks')->default(false);
                $table->boolean('bill_incidents')->default(false);
                $table->boolean('bill_medications')->default(false);
                
                // Incident billing rules
                $table->enum('incident_billing_trigger', ['none', 'high_severity', 'all'])->default('none');
                
                // Custom rules (JSON)
                $table->longText('custom_rules')->nullable();
                
                // Active status
                $table->boolean('is_active')->default(true);
                
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('care_plan_billing_rules');
    }
};
