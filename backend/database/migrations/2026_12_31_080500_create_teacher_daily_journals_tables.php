<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_daily_journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->date('tanggal');
            $table->enum('status', ['draft', 'submitted', 'reviewed'])->default('draft');
            $table->text('catatan_umum')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['teacher_id', 'tanggal'], 'tdj_teacher_tanggal_unique');
            $table->index(['tanggal', 'status'], 'tdj_tanggal_status_idx');
        });

        Schema::create('teacher_daily_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained('teacher_daily_journals')->cascadeOnDelete();
            $table->json('schedule_ids')->nullable();
            $table->string('entry_key', 100)->nullable();
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->string('label_sesi', 160);
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->enum('jenis_entri', [
                'kbm',
                'tahfidz',
                'program_pagi',
                'pembiasaan',
                'kokurikuler',
                'madin',
                'tugas_lain',
            ])->default('kbm');
            $table->string('sub_tipe_tugas', 30)->nullable();
            $table->string('judul_atau_materi', 255)->nullable();
            $table->text('catatan')->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->boolean('publish_to_activities')->default(false);
            $table->foreignId('teaching_evidence_id')->nullable()->constrained('teaching_evidence')->nullOnDelete();
            $table->foreignId('daily_activity_id')->nullable()->constrained('daily_activities')->nullOnDelete();
            $table->enum('status', ['selesai', 'tugas_lain', 'dilewati'])->default('selesai');
            $table->timestamps();

            $table->index(['journal_id', 'jam_mulai'], 'tdje_journal_jam_idx');
            $table->unique(['journal_id', 'entry_key'], 'tdje_journal_key_unique');
        });

        Schema::create('teacher_daily_journal_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('teacher_daily_journal_entries')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('kelompok', 50)->nullable();
            $table->string('progres', 255);
            $table->string('nilai', 20)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('learning_progress_id')->nullable()->constrained('learning_progress')->nullOnDelete();
            $table->timestamps();

            $table->index(['entry_id', 'student_id'], 'tdjs_entry_student_idx');
        });

        if (Schema::hasTable('student_observations') && !Schema::hasColumn('student_observations', 'journal_entry_id')) {
            Schema::table('student_observations', function (Blueprint $table) {
                $table->foreignId('journal_entry_id')
                    ->nullable()
                    ->after('teacher_id')
                    ->constrained('teacher_daily_journal_entries')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('student_observations') && Schema::hasColumn('student_observations', 'journal_entry_id')) {
            Schema::table('student_observations', function (Blueprint $table) {
                $table->dropConstrainedForeignId('journal_entry_id');
            });
        }

        Schema::dropIfExists('teacher_daily_journal_students');
        Schema::dropIfExists('teacher_daily_journal_entries');
        Schema::dropIfExists('teacher_daily_journals');
    }
};
