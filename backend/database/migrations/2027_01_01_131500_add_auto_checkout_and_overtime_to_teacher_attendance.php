<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_attendance', function (Blueprint $table) {
            if (!Schema::hasColumn('teacher_attendance', 'auto_checkout')) {
                $table->boolean('auto_checkout')->default(false)->after('jam_keluar');
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_diajukan')) {
                $table->boolean('lembur_diajukan')->default(false)->after('auto_checkout');
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_jam_mulai')) {
                $table->time('lembur_jam_mulai')->nullable()->after('lembur_diajukan');
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_jam_selesai')) {
                $table->time('lembur_jam_selesai')->nullable()->after('lembur_jam_mulai');
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_durasi_menit')) {
                $table->unsignedInteger('lembur_durasi_menit')->default(0)->after('lembur_jam_selesai');
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_alasan')) {
                $table->text('lembur_alasan')->nullable()->after('lembur_durasi_menit');
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_status')) {
                $table->string('lembur_status', 20)->default('none')->after('lembur_alasan')
                    ->comment('none | pending | approved | rejected');
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_disetujui_oleh')) {
                $table->foreignId('lembur_disetujui_oleh')->nullable()->after('lembur_status')
                    ->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_disetujui_pada')) {
                $table->timestamp('lembur_disetujui_pada')->nullable()->after('lembur_disetujui_oleh');
            }
            if (!Schema::hasColumn('teacher_attendance', 'lembur_catatan_kepsek')) {
                $table->text('lembur_catatan_kepsek')->nullable()->after('lembur_disetujui_pada');
            }
        });
    }

    public function down(): void
    {
        Schema::table('teacher_attendance', function (Blueprint $table) {
            if (Schema::hasColumn('teacher_attendance', 'lembur_disetujui_oleh')) {
                $table->dropConstrainedForeignId('lembur_disetujui_oleh');
            }
            $table->dropColumn([
                'auto_checkout',
                'lembur_diajukan',
                'lembur_jam_mulai',
                'lembur_jam_selesai',
                'lembur_durasi_menit',
                'lembur_alasan',
                'lembur_status',
                'lembur_disetujui_pada',
                'lembur_catatan_kepsek',
            ]);
        });
    }
};
