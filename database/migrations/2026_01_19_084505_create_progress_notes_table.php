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
        if (!Schema::hasTable('progress_notes')) {
            Schema::create('progress_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('resident_id')->constrained('residents')->onDelete('cascade');
                $table->foreignId('author_id')->constrained('users')->onDelete('cascade');
                $table->date('period_start');
                $table->date('period_end');
                $table->text('summary');
                $table->text('medication_effectiveness')->nullable();
                $table->text('care_plan_changes')->nullable();
                $table->text('recommendations')->nullable();
                $table->json('metadata')->nullable(); // Additional flexible data
                $table->timestamps();
                $table->softDeletes();

                $table->index(['resident_id', 'created_at']);
                $table->index(['author_id', 'created_at']);
                $table->index(['period_start', 'period_end']);
                $table->index('created_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('progress_notes');
    }
};
