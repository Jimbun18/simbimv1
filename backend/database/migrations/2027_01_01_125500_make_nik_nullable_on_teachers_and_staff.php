<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->char('nik', 16)->nullable()->change();
        });
        Schema::table('staff', function (Blueprint $table) {
            $table->char('nik', 16)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->char('nik', 16)->nullable(false)->change();
        });
        Schema::table('staff', function (Blueprint $table) {
            $table->char('nik', 16)->nullable(false)->change();
        });
    }
};
