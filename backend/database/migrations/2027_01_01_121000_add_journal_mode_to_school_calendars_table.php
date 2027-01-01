<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_calendars', function (Blueprint $table) {
            if (!Schema::hasColumn('school_calendars', 'mode_jurnal')) {
                $table->string('mode_jurnal', 20)
                    ->default('normal')
                    ->after('is_libur')
                    ->comment('normal | ganti_semua | sebagian');
            }
            if (!Schema::hasColumn('school_calendars', 'jam_mulai_khusus')) {
                $table->time('jam_mulai_khusus')->nullable()->after('mode_jurnal');
            }
            if (!Schema::hasColumn('school_calendars', 'jam_selesai_khusus')) {
                $table->time('jam_selesai_khusus')->nullable()->after('jam_mulai_khusus');
            }
        });
    }

    public function down(): void
    {
        Schema::table('school_calendars', function (Blueprint $table) {
            $table->dropColumn(['mode_jurnal', 'jam_mulai_khusus', 'jam_selesai_khusus']);
        });
    }
};
