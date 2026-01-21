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
        if (!Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->string('payment_number')->unique();
                
                // Foreign keys
                $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                
                // Payment details
                $table->date('payment_date');
                $table->decimal('amount', 10, 2);
                $table->enum('method', ['cash', 'bank_transfer', 'check', 'card', 'mobile_money', 'other'])->default('cash');
                $table->string('reference_number')->nullable();
                
                // Notes
                $table->text('notes')->nullable();
                
                // Metadata
                $table->longText('metadata')->nullable(); // JSON
                
                $table->timestamps();
                $table->softDeletes();
                
                // Indexes
                $table->index(['invoice_id', 'payment_date']);
                $table->index('payment_date');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
