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
        if (!Schema::hasTable('prescriptions')) {
            Schema::create('prescriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('resident_id')->constrained('residents')->onDelete('cascade');
                $table->foreignId('medication_id')->constrained('medications')->onDelete('restrict');
                $table->foreignId('care_plan_id')->nullable()->constrained('care_plans')->onDelete('set null');
                $table->string('prescribed_by')->nullable(); // Doctor name or facility
                $table->foreignId('prescribed_by_user_id')->nullable()->constrained('users')->onDelete('set null');
                $table->string('dosage')->notNull(); // e.g. "1 tablet", "5ml"
                $table->string('frequency')->notNull(); // e.g. "twice daily", "every 6 hours", "PRN"
                $table->enum('route', ['oral', 'iv', 'im', 'topical', 'inhalation', 'sublingual', 'rectal', 'other'])->default('oral');
                $table->date('start_date');
                $table->date('end_date')->nullable(); // NULL for chronic medications
                $table->text('instructions')->nullable();
                $table->text('warnings')->nullable(); // Special warnings or contraindications
                $table->boolean('is_prn')->default(false)->index(); // As needed medication
                $table->enum('status', ['active', 'paused', 'completed', 'cancelled'])->default('active')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
                $table->timestamp('paused_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->text('cancellation_reason')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['resident_id', 'status']);
                $table->index(['medication_id', 'status']);
                $table->index('start_date');
                $table->index('end_date');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prescriptions');
    }
};
