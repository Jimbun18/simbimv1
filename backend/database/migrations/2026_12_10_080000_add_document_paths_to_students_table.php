<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (!Schema::hasColumn('students', 'kartu_keluarga_path')) {
                $table->string('kartu_keluarga_path', 255)
                    ->nullable()
                    ->after('foto_path');
            }
            if (!Schema::hasColumn('students', 'akta_kelahiran_path')) {
                $table->string('akta_kelahiran_path', 255)
                    ->nullable()
                    ->after('kartu_keluarga_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('students', 'kartu_keluarga_path')) {
                $cols[] = 'kartu_keluarga_path';
            }
            if (Schema::hasColumn('students', 'akta_kelahiran_path')) {
                $cols[] = 'akta_kelahiran_path';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
