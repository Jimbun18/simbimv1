<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('teacher_assignments', 'muatan_pelajaran')) {
            Schema::table('teacher_assignments', function (Blueprint $table) {
                $table->string('muatan_pelajaran', 100)
                    ->nullable()
                    ->after('subject_id')
                    ->comment('Opsional: nama mapel spesifik di dalam Tema (mis. Matematika, PJOK, Fikih)');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('teacher_assignments', 'muatan_pelajaran')) {
            Schema::table('teacher_assignments', function (Blueprint $table) {
                $table->dropColumn('muatan_pelajaran');
            });
        }
    }
};
