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
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // e.g., 'visit_assigned', 'incident_reported', 'task_overdue', 'care_plan_updated', 'invoice_sent', 'payment_overdue', 'shift_handover', 'alert'
            $table->string('title');
            $table->text('message');
            $table->json('data')->nullable(); // Additional data like entity_id, entity_type, action_url
            $table->string('icon')->nullable(); // Icon class name
            $table->string('color')->default('primary'); // Theme color: primary, error, warning, info, success
            $table->string('priority')->default('normal'); // low, normal, high, urgent
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            
            // Indexes
            $table->index('type');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
