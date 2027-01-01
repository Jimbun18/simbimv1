<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tahfidz_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('nama', 100);
            $table->enum('jenis', ['iqro_tahfidz', 'alquran_tahfidz'])->default('iqro_tahfidz');
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->string('target_juz_atau_jilid', 100)->nullable();
            $table->text('keterangan')->nullable();
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->index(['jenis', 'status'], 'tg_jenis_status_idx');
            $table->index('teacher_id', 'tg_teacher_idx');
        });

        Schema::create('tahfidz_group_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('tahfidz_groups')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['group_id', 'student_id'], 'tgs_group_student_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tahfidz_group_students');
        Schema::dropIfExists('tahfidz_groups');
    }
};
