@if (! empty($lockedCategory))
    <div id="addExistingSongModal" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/70 p-4 backdrop-blur-xs hidden">
        <div class="w-full max-w-lg rounded-2xl border border-slate-800 bg-slate-900 p-5 shadow-xl space-y-4 sm:p-6">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-base font-semibold text-white">Tambah Lagu ke Kategori</h3>
                    <p class="mt-1 text-xs text-slate-400">{{ $lockedCategory->songcategoryname }}</p>
                </div>
                <button type="button" onclick="closeAddExistingSongModal()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-800 hover:text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="relative">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-slate-400">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </div>
                <input type="text"
                       id="addExistingSongSearch"
                       placeholder="Cari judul lagu atau nomor lagu..."
                       autocomplete="off"
                       oninput="debouncedSearchExistingSongs()"
                       class="block h-12 w-full rounded-xl border border-slate-800 bg-slate-950 pl-12 pr-4 text-sm text-white placeholder-slate-400 focus:border-blue-500 focus:outline-hidden focus:ring-1 focus:ring-blue-500 transition-colors">
            </div>

            <div id="addExistingSongResults" class="max-h-80 min-h-24 space-y-2 overflow-y-auto">
                <p class="py-8 text-center text-xs text-slate-400">Memuat lagu...</p>
            </div>

            <div class="flex items-center justify-end border-t border-slate-800 pt-3">
                <button type="button" onclick="closeAddExistingSongModal()" class="rounded-xl border border-slate-800 px-4 py-2 text-sm font-medium text-slate-300 hover:bg-slate-800 hover:text-white transition-colors">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <script>
        const addExistingSongSearchUrl = @json(route('admin.menu.songs.search', $lockedCategory));
        const addExistingSongAttachUrl = @json(route('admin.menu.songs.attach', [$lockedCategory, '__SONG__']));
        let addExistingSongTimer = null;

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, (character) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            }[character]));
        }

        function openAddExistingSongModal() {
            document.getElementById('addExistingSongModal').classList.remove('hidden');
            document.getElementById('addExistingSongSearch').value = '';
            document.getElementById('addExistingSongSearch').focus();
            searchExistingSongs();
        }

        function closeAddExistingSongModal() {
            document.getElementById('addExistingSongModal').classList.add('hidden');
        }

        function debouncedSearchExistingSongs() {
            clearTimeout(addExistingSongTimer);
            addExistingSongTimer = setTimeout(searchExistingSongs, 250);
        }

        async function searchExistingSongs() {
            const input = document.getElementById('addExistingSongSearch');
            const container = document.getElementById('addExistingSongResults');
            const query = input.value.trim();

            container.innerHTML = '<p class="py-8 text-center text-xs text-slate-400">Memuat lagu...</p>';

            try {
                const response = await fetch(`${addExistingSongSearchUrl}?search=${encodeURIComponent(query)}`, {
                    headers: { 'Accept': 'application/json' },
                });

                if (!response.ok) throw new Error('request failed');

                const result = await response.json();
                const songs = Array.isArray(result.data) ? result.data : [];

                if (songs.length === 0) {
                    container.innerHTML = '<p class="py-8 text-center text-xs text-slate-400">Tidak ada lagu yang cocok.</p>';
                    return;
                }

                container.innerHTML = songs.map((song) => `
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-800 bg-slate-950 px-3.5 py-2.5">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-white">${escapeHtml(song.songtitle)}</p>
                            <p class="truncate text-xs text-slate-400">${escapeHtml(song.songsinger)} · ${escapeHtml(song.category?.songcategoryname ?? 'Tanpa kategori')}</p>
                        </div>
                        <button type="button"
                                data-song-title="${escapeHtml(song.songtitle)}"
                                onclick="attachExistingSong(${Number(song.songid)}, this)"
                                class="shrink-0 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-blue-500 active:bg-blue-700 transition-colors">
                            Add
                        </button>
                    </div>
                `).join('');
            } catch (error) {
                container.innerHTML = '<p class="py-8 text-center text-xs text-rose-400">Gagal memuat daftar lagu.</p>';
            }
        }

        async function attachExistingSong(songId, button) {
            const songTitle = button?.dataset.songTitle ?? 'lagu ini';
            if (button) {
                button.disabled = true;
                button.textContent = 'Menambahkan...';
            }

            try {
                const response = await fetch(addExistingSongAttachUrl.replace('__SONG__', songId), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });

                if (!response.ok) throw new Error('request failed');

                window.location.reload();
            } catch (error) {
                if (button) {
                    button.disabled = false;
                    button.textContent = 'Add';
                }
                alert(`Gagal menambahkan "${songTitle}" ke kategori.`);
            }
        }

        window.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeAddExistingSongModal();
            }
        });
    </script>
@endif
