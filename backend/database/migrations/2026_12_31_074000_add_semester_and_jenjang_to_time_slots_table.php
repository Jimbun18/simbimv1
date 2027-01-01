<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_slots', function (Blueprint $table) {
            $table->string('nama', 60)->change();
            $table->foreignId('semester_id')
                ->nullable()
                ->after('hari')
                ->constrained('semesters')
                ->nullOnDelete();
            $table->string('jenjang', 20)
                ->nullable()
                ->after('semester_id')
                ->comment('Opsional: 1-2, 3-4, 5-6, atau null (umum)');
            $table->index(['semester_id', 'jenjang', 'hari'], 'time_slots_sem_jenjang_hari_idx');
        });
    }

    public function down(): void
    {
        Schema::table('time_slots', function (Blueprint $table) {
            $table->dropIndex('time_slots_sem_jenjang_hari_idx');
            $table->dropConstrainedForeignId('semester_id');
            $table->dropColumn('jenjang');
            $table->string('nama', 30)->change();
        });
    }
};
