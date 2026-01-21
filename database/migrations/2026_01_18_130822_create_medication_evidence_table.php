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
        if (!Schema::hasTable('medication_evidence')) {
            Schema::create('medication_evidence', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medication_administration_id')->constrained('medication_administrations')->onDelete('cascade');
                $table->string('file_path')->notNull();
                $table->string('file_name')->nullable();
                $table->string('file_type')->nullable(); // MIME type
                $table->unsignedBigInteger('file_size')->nullable(); // Bytes
                $table->enum('evidence_type', ['photo', 'document', 'signature', 'other'])->default('photo');
                $table->text('notes')->nullable();
                $table->foreignId('uploaded_by')->constrained('users')->onDelete('restrict');
                $table->timestamps();

                $table->index('medication_administration_id');
                $table->index('evidence_type');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medication_evidence');
    }
};
