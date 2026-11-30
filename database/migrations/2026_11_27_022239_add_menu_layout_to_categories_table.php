<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Layout menu menentukan cara kategori ditampilkan di aplikasi mobile
     * dan halaman admin yang dipakai untuk mengelolanya.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('menu_layout', 20)->default('video_lirik')->after('songcategoryname');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('menu_layout');
        });
    }
};
