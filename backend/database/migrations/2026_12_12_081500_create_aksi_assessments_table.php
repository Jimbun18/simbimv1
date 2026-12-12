<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aksi_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('semester', 20)->default('Gasal');
            $table->string('no_surat', 100)->nullable();
            $table->json('scores')->nullable()->comment('Daftar nilai kompetensi AKSI per item');
            $table->decimal('jumlah', 6, 2)->nullable();
            $table->decimal('indeks_prestasi', 5, 3)->nullable();
            $table->string('predikat', 50)->nullable();
            $table->text('keterangan')->nullable();
            $table->string('tanggal_rapor', 100)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id', 'semester'], 'aksi_student_ay_sem_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aksi_assessments');
    }
};
