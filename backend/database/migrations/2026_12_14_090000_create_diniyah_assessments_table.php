<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diniyah_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->json('scores')->nullable();
            $table->json('attendance')->nullable();
            $table->json('personality')->nullable();
            $table->string('keputusan', 30)->nullable();
            $table->string('keputusan_kelas', 50)->nullable();
            $table->string('kepala_madrasah_nama', 150)->nullable();
            $table->string('tanggal_rapor', 120)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id'], 'diniyah_student_year_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diniyah_assessments');
    }
};
