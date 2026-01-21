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
        if (!Schema::hasTable('incident_evidence')) {
            Schema::create('incident_evidence', function (Blueprint $table) {
                $table->id();
                $table->foreignId('incident_id')->constrained('incidents')->onDelete('cascade');
                $table->foreignId('uploaded_by_user_id')->constrained('users')->onDelete('cascade');
                $table->string('file_path');
                $table->string('file_name')->nullable();
                $table->string('file_type')->nullable(); // photo, document, etc.
                $table->string('mime_type')->nullable();
                $table->integer('file_size')->nullable(); // in bytes
                $table->text('note')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index('incident_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('incident_evidence');
    }
};
