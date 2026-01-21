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
        if (!Schema::hasTable('resident_billing_preferences')) {
            Schema::create('resident_billing_preferences', function (Blueprint $table) {
                $table->id();
                
                // Foreign key
                $table->foreignId('resident_id')->unique()->constrained()->cascadeOnDelete();
                
                // Billing cycle
                $table->enum('billing_cycle', ['weekly', 'bi_weekly', 'monthly', 'quarterly'])->default('monthly');
                
                // Invoice generation
                $table->boolean('auto_invoice')->default(true);
                $table->integer('invoice_day')->nullable()->comment('Day of month/week for invoice generation (1-31 for monthly, 1-7 for weekly)');
                $table->time('invoice_time')->default('09:00:00');
                
                // Email preferences
                $table->string('invoice_email')->nullable();
                $table->boolean('email_invoices')->default(true);
                $table->boolean('email_payment_reminders')->default(true);
                
                // Currency preferences (can override system defaults)
                $table->string('currency_symbol')->nullable();
                $table->string('decimal_separator')->nullable();
                $table->string('thousands_separator')->nullable();
                
                // Payment preferences
                $table->enum('preferred_payment_method', ['cash', 'bank_transfer', 'check', 'card', 'mobile_money', 'other'])->nullable();
                $table->text('payment_notes')->nullable();
                
                // Billing address (if different from resident address)
                $table->text('billing_address')->nullable();
                $table->string('billing_contact_name')->nullable();
                $table->string('billing_contact_phone')->nullable();
                $table->string('billing_contact_email')->nullable();
                
                // Metadata
                $table->longText('metadata')->nullable();
                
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
        Schema::dropIfExists('resident_billing_preferences');
    }
};
