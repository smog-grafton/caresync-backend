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
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resident_id')->constrained()->onDelete('cascade');
            $table->foreignId('care_plan_id')->nullable()->constrained('care_plans')->onDelete('set null');
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('assigned_role')->nullable(); // Role slug if not user-specific
            $table->dateTime('due_date');
            $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal')->index();
            $table->enum('status', ['pending', 'in_progress', 'completed', 'missed'])->default('pending')->index();
            $table->json('proof')->nullable(); // Evidence: notes, photos, signatures
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['resident_id', 'status']);
            $table->index(['assigned_user_id', 'status']);
            $table->index(['due_date', 'status']);
            $table->index('care_plan_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
