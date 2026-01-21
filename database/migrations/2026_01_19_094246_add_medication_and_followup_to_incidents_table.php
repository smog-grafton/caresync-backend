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
        if (Schema::hasTable('incidents')) {
            Schema::table('incidents', function (Blueprint $table) {
                // Add medication reference if it does not already exist
                if (!Schema::hasColumn('incidents', 'medication_id')) {
                    $table->foreignId('medication_id')
                        ->nullable()
                        ->after('visit_id')
                        ->constrained('medications')
                        ->nullOnDelete();
                }

                // Immediate action taken text field
                if (!Schema::hasColumn('incidents', 'immediate_action_taken')) {
                    $table->text('immediate_action_taken')
                        ->nullable()
                        ->after('description');
                }

                // Follow up required flag
                if (!Schema::hasColumn('incidents', 'follow_up_required')) {
                    $table->boolean('follow_up_required')
                        ->default(false)
                        ->after('immediate_action_taken')
                        ->index();
                }

                // Align status enum values with sprint spec if needed would require manual migration; we keep existing values
                // to avoid breaking data and policies.
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('incidents')) {
            Schema::table('incidents', function (Blueprint $table) {
                if (Schema::hasColumn('incidents', 'medication_id')) {
                    $table->dropConstrainedForeignId('medication_id');
                }

                if (Schema::hasColumn('incidents', 'immediate_action_taken')) {
                    $table->dropColumn('immediate_action_taken');
                }

                if (Schema::hasColumn('incidents', 'follow_up_required')) {
                    $table->dropColumn('follow_up_required');
                }
            });
        }
    }
};
