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
        if (!Schema::hasTable('medication_administrations')) {
            Schema::create('medication_administrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medication_schedule_id')->constrained('medication_schedules')->onDelete('restrict');
                $table->foreignId('prescription_id')->constrained('prescriptions')->onDelete('restrict');
                $table->foreignId('resident_id')->constrained('residents')->onDelete('cascade');
                $table->foreignId('visit_id')->nullable()->constrained('visits')->onDelete('set null'); // Link to visit if administered during visit
                $table->foreignId('task_id')->nullable()->constrained('tasks')->onDelete('set null'); // Link to task if generated from schedule
                $table->foreignId('administered_by')->constrained('users')->onDelete('restrict'); // Staff who administered
                $table->foreignId('supervised_by')->nullable()->constrained('users')->onDelete('set null'); // Supervisor if override
                $table->datetime('scheduled_time')->notNull(); // When it was supposed to be given
                $table->datetime('administered_at')->nullable(); // When it was actually given
                $table->string('dosage_given')->nullable(); // Actual dosage given (may differ from prescription)
                $table->enum('status', ['given', 'missed', 'refused', 'delayed', 'error', 'partial'])->default('given')->index();
                $table->enum('refusal_reason', ['patient_refused', 'not_available', 'contraindicated', 'other'])->nullable();
                $table->text('reason_for_variance')->nullable(); // Why delayed, missed, or error
                $table->text('clinical_notes')->nullable(); // Nursing notes
                $table->json('evidence')->nullable(); // Photos, documents
                $table->boolean('is_late')->default(false)->index(); // Flagged as late administration
                $table->integer('minutes_late')->nullable(); // How many minutes late
                $table->boolean('is_early')->default(false)->index(); // Flagged as early administration
                $table->boolean('requires_incident')->default(false)->index(); // Whether this should trigger incident
                $table->foreignId('incident_id')->nullable()->constrained('incidents')->onDelete('set null'); // Linked incident if created
                $table->boolean('is_immutable')->default(false); // Locked after submission
                $table->text('override_reason')->nullable(); // If supervisor overrode
                $table->timestamps();
                $table->softDeletes();

                $table->index(['resident_id', 'administered_at']);
                $table->index(['visit_id', 'status']);
                $table->index(['administered_by', 'administered_at']);
                $table->index('scheduled_time');
                $table->index(['status', 'requires_incident']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medication_administrations');
    }
};
