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
        Schema::create('residents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->nullable()->constrained('businesses')->onDelete('cascade');
            
            // Demographics
            $table->string('full_name');
            $table->date('date_of_birth')->nullable();
            $table->integer('age')->nullable();
            $table->enum('gender', ['male', 'female', 'other', 'prefer_not_to_say'])->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip_code')->nullable();
            $table->string('country')->default('US');
            
            // Medical Information
            $table->json('medical_conditions')->nullable(); // Array of conditions
            $table->text('allergies')->nullable(); // Can be JSON or text
            $table->text('dietary_preferences')->nullable();
            
            // Functional Status
            $table->enum('mobility_status', [
                'independent',
                'cane',
                'walker',
                'assisted',
                'wheelchair',
                'bedridden'
            ])->default('independent');
            $table->enum('cognitive_status', [
                'normal',
                'mild_impairment',
                'moderate_impairment',
                'severe_impairment'
            ])->default('normal');
            
            // Emergency & Care Planning
            $table->json('emergency_contacts')->nullable(); // Array of contacts
            $table->json('advance_care_plans')->nullable(); // DNR, POA, etc.
            $table->json('risk_flags')->nullable(); // Fall risk, elopement risk, etc.
            
            // Additional Notes
            $table->text('notes')->nullable();
            $table->string('photo')->nullable(); // Profile photo path
            
            // Status
            $table->boolean('is_active')->default(true);
            $table->date('admission_date')->nullable();
            $table->date('discharge_date')->nullable();
            
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index('business_id');
            $table->index('full_name');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('residents');
    }
};
