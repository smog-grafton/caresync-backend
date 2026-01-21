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
        if (!Schema::hasTable('incidents')) {
            Schema::create('incidents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('resident_id')->constrained('residents')->onDelete('cascade');
                $table->foreignId('reported_by_user_id')->constrained('users')->onDelete('cascade');
                $table->enum('type', [
                    'fall',
                    'manual_handling',
                    'medication_error',
                    'safeguarding_concern',
                    'environmental_hazard',
                    'behavioural_incident',
                    'injury_wound',
                    'near_miss',
                    'other'
                ])->index();
                $table->enum('severity', ['low', 'medium', 'high', 'critical'])->default('medium')->index();
                $table->enum('status', ['reported', 'under_review', 'actioned', 'closed'])->default('reported')->index();
                $table->text('description');
                $table->dateTime('occurred_at');
                $table->string('location')->nullable();
                $table->boolean('observed')->default(false);
                $table->json('metadata')->nullable(); // Additional flexible data
                $table->timestamps();
                $table->softDeletes();

                $table->index(['resident_id', 'status']);
                $table->index(['reported_by_user_id', 'status']);
                $table->index(['type', 'severity']);
                $table->index('occurred_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('incidents');
    }
};
