<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE tahfidz_groups MODIFY jenis VARCHAR(40) NOT NULL DEFAULT 'iqro_tahfidz'");

        if (!Schema::hasColumn('tahfidz_groups', 'class_id')) {
            Schema::table('tahfidz_groups', function (Blueprint $table) {
                $table->foreignId('class_id')
                    ->nullable()
                    ->after('jenis')
                    ->constrained('classes')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tahfidz_groups', 'class_id')) {
            Schema::table('tahfidz_groups', function (Blueprint $table) {
                $table->dropConstrainedForeignId('class_id');
            });
        }
        DB::statement("ALTER TABLE tahfidz_groups MODIFY jenis ENUM('iqro_tahfidz','alquran_tahfidz') NOT NULL DEFAULT 'iqro_tahfidz'");
    }
};
