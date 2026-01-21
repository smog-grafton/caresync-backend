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
        Schema::table('residents', function (Blueprint $table) {
            // Add NHS number or internal ID for UK-based care systems
            $table->string('nhs_number')->nullable()->after('id');
            $table->string('internal_id')->nullable()->after('nhs_number');
            
            // Communication needs and preferences
            $table->text('communication_needs')->nullable()->after('cognitive_status');
            $table->text('communication_preferences')->nullable()->after('communication_needs');
            
            // Add index for faster lookups
            $table->index('nhs_number');
            $table->index('internal_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('residents', function (Blueprint $table) {
            $table->dropIndex(['nhs_number']);
            $table->dropIndex(['internal_id']);
            $table->dropColumn(['nhs_number', 'internal_id', 'communication_needs', 'communication_preferences']);
        });
    }
};
