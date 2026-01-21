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
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'source_type')) {
                $table->enum('source_type', ['manual', 'automated', 'recurring'])->default('manual')->after('care_plan_id');
            }
            if (!Schema::hasColumn('invoices', 'billable_event_ids')) {
                $table->longText('billable_event_ids')->nullable()->after('source_type')->comment('JSON array of billable event IDs');
            }
            if (!Schema::hasColumn('invoices', 'billing_period_start')) {
                $table->date('billing_period_start')->nullable()->after('due_date');
            }
            if (!Schema::hasColumn('invoices', 'billing_period_end')) {
                $table->date('billing_period_end')->nullable()->after('billing_period_start');
            }
            if (!Schema::hasColumn('invoices', 'auto_generated')) {
                $table->boolean('auto_generated')->default(false)->after('source_type');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'source_type')) {
                $table->dropColumn('source_type');
            }
            if (Schema::hasColumn('invoices', 'billable_event_ids')) {
                $table->dropColumn('billable_event_ids');
            }
            if (Schema::hasColumn('invoices', 'billing_period_start')) {
                $table->dropColumn('billing_period_start');
            }
            if (Schema::hasColumn('invoices', 'billing_period_end')) {
                $table->dropColumn('billing_period_end');
            }
            if (Schema::hasColumn('invoices', 'auto_generated')) {
                $table->dropColumn('auto_generated');
            }
        });
    }
};
