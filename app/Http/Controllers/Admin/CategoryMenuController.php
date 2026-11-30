<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Song;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CategoryMenuController extends Controller
{
    public function __construct(private readonly SongController $songs) {}

    /**
     * Halaman kelola lagu khusus satu kategori sesuai layout yang dipilih.
     */
    public function show(Request $request, Category $category): View
    {
        $request->merge(['menu_category' => $category->songcategoryid]);

        return match ($category->menu_layout) {
            Category::LAYOUT_MUSIK_LIRIK => app(MusicController::class)->index($request),
            Category::LAYOUT_LIRIK => app(LyricController::class)->index($request),
            default => $this->songs->index($request),
        };
    }

    /**
     * Cari lagu dari katalog yang belum menjadi anggota kategori ini.
     */
    public function searchSongs(Request $request, Category $category): JsonResponse
    {
        $query = Song::query()
            ->with('category')
            ->whereDoesntHave('categories', function ($categoryQuery) use ($category) {
                $categoryQuery->where('categories.songcategoryid', $category->songcategoryid);
            })
            ->orderBy('songtitle');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($songQuery) use ($search) {
                $songQuery->where('songtitle', 'like', "%{$search}%")
                    ->orWhere('songsinger', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'data' => $query->limit(20)->get(['songid', 'songtitle', 'songsinger', 'songcategory']),
        ]);
    }

    /**
     * Tambahkan lagu yang sudah ada ke kategori ini.
     */
    public function attachSong(Category $category, Song $song): RedirectResponse
    {
        $category->songs()->syncWithoutDetaching([$song->songid]);

        return back()->with('success', "Lagu \"{$song->songtitle}\" berhasil ditambahkan ke kategori {$category->songcategoryname}.");
    }

    /**
     * Keluarkan lagu dari kategori ini tanpa menghapus lagu dari katalog.
     */
    public function detachSong(Category $category, Song $song): RedirectResponse
    {
        if ((int) $song->songcategory === (int) $category->songcategoryid) {
            return back()->with('error', 'Lagu ini adalah anggota kategori utamanya dan tidak dapat dikeluarkan dari sini.');
        }

        $category->songs()->detach($song->songid);

        return back()->with('success', "Lagu \"{$song->songtitle}\" berhasil dikeluarkan dari kategori {$category->songcategoryname}.");
    }
}
