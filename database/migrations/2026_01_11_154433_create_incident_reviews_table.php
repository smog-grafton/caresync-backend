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
        if (!Schema::hasTable('incident_reviews')) {
            Schema::create('incident_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('incident_id')->constrained('incidents')->onDelete('cascade');
                $table->foreignId('reviewed_by_user_id')->constrained('users')->onDelete('cascade');
                $table->text('actions_taken')->nullable();
                $table->text('lessons_learned')->nullable();
                $table->boolean('external_reported')->default(false);
                $table->string('external_reporting_body')->nullable(); // CQC, insurer, etc.
                $table->dateTime('signed_off_at')->nullable();
                $table->json('recommendations')->nullable(); // For care plan updates
                $table->boolean('requires_care_plan_update')->default(false);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['incident_id', 'reviewed_by_user_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('incident_reviews');
    }
};
