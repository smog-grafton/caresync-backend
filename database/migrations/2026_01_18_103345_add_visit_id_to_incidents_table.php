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
        if (Schema::hasTable('incidents') && !Schema::hasColumn('incidents', 'visit_id')) {
            Schema::table('incidents', function (Blueprint $table) {
                $table->foreignId('visit_id')->nullable()->after('resident_id')->constrained('visits')->onDelete('set null');
                $table->index('visit_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('incidents') && Schema::hasColumn('incidents', 'visit_id')) {
            Schema::table('incidents', function (Blueprint $table) {
                $table->dropForeign(['visit_id']);
                $table->dropIndex(['visit_id']);
                $table->dropColumn('visit_id');
            });
        }
    }
};
