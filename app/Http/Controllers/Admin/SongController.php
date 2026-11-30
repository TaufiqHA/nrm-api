<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\DownloadSongMedia;
use App\Models\Category;
use App\Models\Nada;
use App\Models\Song;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SongController extends Controller
{
    /**
     * Display a listing of songs.
     */
    public function index(Request $request): View
    {
        $query = Song::with(['category', 'categories']);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('songtitle', 'like', "%{$search}%")
                    ->orWhere('songsinger', 'like', "%{$search}%");
            });
        }

        $lockedCategory = $this->resolveLockedCategory($request);

        $categoryFilter = $lockedCategory?->songcategoryid ?? $request->input('category');

        if ($categoryFilter !== null && $categoryFilter !== '') {
            $query->whereHas('categories', function ($categoryQuery) use ($categoryFilter) {
                $categoryQuery->where('categories.songcategoryid', $categoryFilter);
            });
        }

        $songs = $query
            ->orderByRaw('CAST(songsinger AS UNSIGNED) ASC')
            ->orderBy('songtitle')
            ->paginate(10)
            ->withQueryString();
        $categories = Category::orderBy('sort_order')->orderBy('songcategoryname')->get();
        $nadas = Nada::orderBy('nada')->get();

        return view('admin.songs.index', compact('songs', 'categories', 'nadas', 'lockedCategory'));
    }

    /**
     * Store a newly created song in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $allowedNadas = array_unique(array_merge(['pria', 'wanita', '-'], Nada::pluck('nada')->toArray()));

        $validated = $request->validate([
            'songtitle' => ['required', 'string', 'max:255'],
            'songsinger' => ['required', 'string', 'max:255'],
            'songcategory' => ['required', 'integer', 'exists:categories,songcategoryid'],
            'songnada' => ['nullable', 'string', Rule::in($allowedNadas)],
            'songduration' => ['nullable', 'string', 'max:5'],
            'songurl' => ['required', 'string'],
        ], [
            'songtitle.required' => 'Judul lagu wajib diisi.',
            'songsinger.required' => 'Pencipta wajib diisi.',
            'songcategory.required' => 'Kategori lagu wajib dipilih.',
            'songcategory.exists' => 'Kategori yang dipilih tidak valid.',
            'songurl.required' => 'URL lagu wajib diisi.',
            'songnada.in' => 'Pilihan nada tidak valid.',
        ]);

        $validated['songyoutubeurl'] = Song::isYouTubeLink($validated['songurl'])
            ? $validated['songurl']
            : null;

        $song = Song::create($validated);

        $this->queueMediaDownload($song);

        return $this->redirectAfterSongChange($request)
            ->with('success', 'Lagu berhasil ditambahkan ke kategori.');
    }

    /**
     * Update the specified song in storage.
     */
    public function update(Request $request, Song $song): RedirectResponse
    {
        $allowedNadas = array_unique(array_merge(['pria', 'wanita', '-'], Nada::pluck('nada')->toArray()));

        $validated = $request->validate([
            'songtitle' => ['required', 'string', 'max:255'],
            'songsinger' => ['required', 'string', 'max:255'],
            'songcategory' => ['required', 'integer', 'exists:categories,songcategoryid'],
            'songnada' => ['nullable', 'string', Rule::in($allowedNadas)],
            'songduration' => ['nullable', 'string', 'max:5'],
            'songurl' => ['required', 'string'],
        ], [
            'songtitle.required' => 'Judul lagu wajib diisi.',
            'songsinger.required' => 'Pencipta wajib diisi.',
            'songcategory.required' => 'Kategori lagu wajib dipilih.',
            'songcategory.exists' => 'Kategori yang dipilih tidak valid.',
            'songurl.required' => 'URL lagu wajib diisi.',
            'songnada.in' => 'Pilihan nada tidak valid.',
        ]);

        $submittedUrl = $validated['songurl'];
        $isYoutube = Song::isYouTubeLink($submittedUrl);
        $previousYoutubeUrl = $song->songyoutubeurl;

        if ($isYoutube) {
            $validated['songyoutubeurl'] = $submittedUrl;

            if ($previousYoutubeUrl === $submittedUrl) {
                // Link YouTube tidak berubah: pertahankan URL file lokal di songurl.
                unset($validated['songurl']);
            }
        } else {
            $validated['songyoutubeurl'] = null;
        }

        $song->update($validated);

        if ($song->music !== null) {
            $song->music->update([
                'musictitle' => $song->songtitle,
                'musicartist' => $song->songsinger,
            ]);
        }

        if ($isYoutube && $previousYoutubeUrl !== $submittedUrl) {
            $this->queueMediaDownload($song, force: true);
        }

        return $this->redirectAfterSongChange($request)
            ->with('success', 'Data lagu berhasil diperbarui.');
    }

    /**
     * Queue downloads for every song that still needs local media.
     */
    public function downloadAll(Request $request): RedirectResponse
    {
        $force = $request->boolean('force');

        $songs = Song::query()
            ->whereNotNull('songyoutubeurl')
            ->where(function ($query) {
                $query->whereNull('download_status')
                    ->orWhereNotIn('download_status', ['pending', 'processing']);
            })
            ->get();

        if ($songs->isEmpty()) {
            return redirect()->route('admin.songs.index')
                ->with('success', 'Tidak ada lagu yang perlu diunduh.');
        }

        $disk = Storage::disk((string) config('youtube.disk', 'public'));
        $folder = trim((string) config('youtube.folder', 'songs'), '/');
        $queued = 0;

        foreach ($songs as $song) {
            $audioPath = $folder.'/'.$song->songid.'/audio.mp3';

            if (! $force && $disk->exists($audioPath)) {
                continue;
            }

            $this->queueMediaDownload($song, force: true);
            $queued++;
        }

        if ($queued === 0) {
            return redirect()->route('admin.songs.index')
                ->with('success', 'Semua lagu sudah memiliki file lokal. Gunakan ?force=1 untuk mengunduh ulang.');
        }

        return redirect()->route('admin.songs.index')
            ->with('success', "{$queued} lagu berhasil dimasukkan ke antrean unduhan.");
    }

    /**
     * Kembali ke halaman kategori asal bila aksi dilakukan dari menu kategori.
     */
    private function redirectAfterSongChange(Request $request): RedirectResponse
    {
        if ($request->filled('menu_category')) {
            return redirect()->route('admin.menu.show', $request->integer('menu_category'));
        }

        return redirect()->route('admin.songs.index');
    }

    /**
     * Kategori yang dikunci saat halaman dibuka dari menu sidebar kategori.
     */
    private function resolveLockedCategory(Request $request): ?Category
    {
        if (! $request->filled('menu_category')) {
            return null;
        }

        return Category::find($request->integer('menu_category'));
    }

    /**
     * Reset download state and dispatch the media download job.
     */
    protected function queueMediaDownload(Song $song, bool $force = false): void
    {
        $sourceUrl = $song->songyoutubeurl;

        if (! Song::isYouTubeLink($sourceUrl)) {
            return;
        }

        if (! $force && $song->isDownloadInProgress()) {
            return;
        }

        $song->forceFill([
            'download_status' => 'pending',
            'download_progress' => 0,
            'download_error' => null,
        ])->save();

        DownloadSongMedia::dispatch($song->songid, $sourceUrl);
    }

    /**
     * Remove the specified song from storage.
     */
    public function destroy(Request $request, Song $song): RedirectResponse
    {
        if ($song->music !== null) {
            $song->music->update(['songid' => null]);
        }

        $song->delete();

        return $this->redirectAfterSongChange($request)
            ->with('success', 'Lagu berhasil dihapus dari katalog.');
    }
}
