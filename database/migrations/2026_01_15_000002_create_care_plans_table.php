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
        Schema::create('care_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resident_id')->constrained()->onDelete('cascade');
            $table->foreignId('template_id')->nullable()->constrained('care_plan_templates')->onDelete('set null');
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('goals'); // Array of goals with descriptions
            $table->json('interventions'); // Array of interventions with details
            $table->json('frequency'); // Daily/weekly/custom schedule configuration
            $table->json('responsible_roles'); // Array of role slugs (e.g., ["nurse", "caregiver"])
            $table->date('review_date')->nullable();
            $table->date('next_review_date')->nullable();
            $table->enum('status', ['active', 'paused', 'completed', 'archived'])->default('active')->index();
            $table->date('started_at')->nullable();
            $table->date('ended_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['resident_id', 'status']);
            $table->index('review_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('care_plans');
    }
};
