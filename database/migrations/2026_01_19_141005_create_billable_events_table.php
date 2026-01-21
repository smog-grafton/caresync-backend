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
        if (!Schema::hasTable('billable_events')) {
            Schema::create('billable_events', function (Blueprint $table) {
                $table->id();
                
                // Foreign keys
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->foreignId('resident_id')->constrained()->cascadeOnDelete();
                $table->foreignId('care_plan_id')->nullable()->constrained()->nullOnDelete();
                
                // Source tracking (polymorphic)
                $table->enum('source_type', ['visit', 'incident', 'task', 'medication', 'manual', 'care_plan'])->index();
                $table->unsignedBigInteger('source_id')->nullable();
                
                // Event details
                $table->string('event_number')->unique();
                $table->text('description');
                $table->decimal('quantity', 10, 2)->default(1);
                $table->decimal('unit_rate', 10, 2)->default(0);
                $table->decimal('total_amount', 10, 2)->default(0);
                
                // Status and workflow
                $table->enum('status', ['pending', 'approved', 'rejected', 'invoiced', 'void'])->default('pending')->index();
                $table->text('rejection_reason')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                
                // Timing
                $table->timestamp('occurred_at')->nullable();
                $table->date('billing_period_start')->nullable();
                $table->date('billing_period_end')->nullable();
                
                // Invoice linkage
                $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
                
                // Metadata
                $table->longText('metadata')->nullable(); // JSON for additional data
                
                $table->timestamps();
                $table->softDeletes();
                
                // Indexes
                $table->index(['business_id', 'status']);
                $table->index(['resident_id', 'status']);
                $table->index(['care_plan_id', 'status']);
                $table->index(['source_type', 'source_id']);
                $table->index('occurred_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billable_events');
    }
};
