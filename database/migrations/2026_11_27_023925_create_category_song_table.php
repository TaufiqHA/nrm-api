<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Relasi banyak-ke-banyak antara lagu dan kategori.
     *
     * Kategori utama lagu tetap disimpan di `tb_songs.songcategory`; tabel ini
     * menampung keanggotaan tambahan sehingga satu lagu dapat muncul di
     * beberapa kategori sekaligus.
     */
    public function up(): void
    {
        Schema::create('category_song', function (Blueprint $table) {
            $table->unsignedInteger('songcategoryid');
            $table->unsignedInteger('songid');
            $table->primary(['songcategoryid', 'songid']);
            $table->foreign('songcategoryid')
                ->references('songcategoryid')
                ->on('categories')
                ->cascadeOnDelete();
            $table->foreign('songid')
                ->references('songid')
                ->on('tb_songs')
                ->cascadeOnDelete();
        });

        DB::table('tb_songs')
            ->select(['songid', 'songcategory'])
            ->whereNotNull('songcategory')
            ->orderBy('songid')
            ->chunkById(500, function ($songs): void {
                $rows = $songs->map(fn ($song) => [
                    'songcategoryid' => $song->songcategory,
                    'songid' => $song->songid,
                ])->all();

                DB::table('category_song')->insertOrIgnore($rows);
            }, 'songid');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('category_song');
    }
};
