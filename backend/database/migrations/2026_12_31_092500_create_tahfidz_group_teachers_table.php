<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tahfidz_group_teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('tahfidz_groups')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['group_id', 'teacher_id'], 'tgt_group_teacher_unique');
        });

        // Migrasi data teacher_id lama (jika ada) ke tabel pivot
        $existing = DB::table('tahfidz_groups')->whereNotNull('teacher_id')->get(['id', 'teacher_id']);
        foreach ($existing as $row) {
            DB::table('tahfidz_group_teachers')->updateOrInsert(
                ['group_id' => $row->id, 'teacher_id' => $row->teacher_id],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tahfidz_group_teachers');
    }
};
