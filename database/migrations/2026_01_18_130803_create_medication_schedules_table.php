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
        if (!Schema::hasTable('medication_schedules')) {
            Schema::create('medication_schedules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_id')->constrained('prescriptions')->onDelete('cascade');
                $table->time('scheduled_time')->notNull(); // e.g. 08:00:00
                $table->json('days_of_week')->nullable(); // ["Monday", "Tuesday"] or null for daily
                $table->foreignId('visit_id')->nullable()->constrained('visits')->onDelete('set null'); // Optional linkage to visit
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['prescription_id', 'scheduled_time']);
                $table->index(['visit_id', 'scheduled_time']);
                $table->index('scheduled_time');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medication_schedules');
    }
};
