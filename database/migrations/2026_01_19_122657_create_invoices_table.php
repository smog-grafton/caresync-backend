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
        if (!Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_number')->unique();
                
                // Foreign keys
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->foreignId('resident_id')->constrained()->cascadeOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('care_plan_id')->nullable()->constrained('care_plans')->nullOnDelete();
                
                // Invoice details
                $table->date('invoice_date');
                $table->date('due_date')->nullable();
                $table->enum('status', ['draft', 'pending', 'paid', 'partial', 'overdue', 'cancelled'])->default('draft')->index();
                
                // Amounts
                $table->decimal('subtotal', 10, 2)->default(0);
                $table->decimal('tax_amount', 10, 2)->default(0);
                $table->decimal('discount_amount', 10, 2)->default(0);
                $table->decimal('total_amount', 10, 2)->default(0);
                $table->decimal('amount_paid', 10, 2)->default(0);
                $table->decimal('amount_due', 10, 2)->default(0);
                
                // Line items (JSON)
                $table->longText('line_items')->nullable(); // JSON array of items
                
                // Notes
                $table->text('notes')->nullable();
                $table->text('terms')->nullable();
                
                // Email tracking
                $table->timestamp('sent_at')->nullable();
                $table->integer('sent_count')->default(0);
                
                // Metadata
                $table->longText('metadata')->nullable(); // JSON
                
                $table->timestamps();
                $table->softDeletes();
                
                // Indexes
                $table->index(['business_id', 'status']);
                $table->index(['resident_id', 'status']);
                $table->index('invoice_date');
                $table->index('due_date');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
