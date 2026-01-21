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
        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question');
            $table->text('answer');
            $table->string('category'); // e.g., 'getting_started', 'care_plans', 'visits', 'medications', 'incidents', 'billing', 'staff', 'security'
            $table->json('role_visibility')->nullable(); // Array of roles: ['facility_admin', 'supervisor', 'nurse', 'caregiver', 'doctor'] or ['all']
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->integer('order')->default(0); // For ordering within category
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            // Indexes
            $table->index('category');
            $table->index('is_active');
            $table->index('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('faqs');
    }
};
