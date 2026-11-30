<?php

use App\Http\Controllers\Admin\AdSettingController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CategoryMenuController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LyricController;
use App\Http\Controllers\Admin\MusicController as AdminMusicController;
use App\Http\Controllers\Admin\NadaController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SongController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/migrate', function (): string {
    Artisan::call('migrate', ['--force' => true]);

    return Artisan::output();
});

Route::get('/optimize', function (): string {
    Artisan::call('optimize');

    return Artisan::output();
});

Route::get('/', function () {
    if (Auth::check() && Auth::user()->isAdmin()) {
        return redirect()->route('admin.dashboard');
    }

    return redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', function () {
        return redirect()->route('admin.dashboard');
    });
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Menu Iklan — konfigurasi banner & AdMob (dikelola terpisah dari Pengaturan).
    Route::prefix('ads')->name('ads.')->group(function () {
        Route::get('/', [AdSettingController::class, 'edit'])->name('edit');
        Route::match(['put', 'patch'], '/', [AdSettingController::class, 'update'])->name('update');
    });

    Route::prefix('menu/{category}')->name('menu.')->group(function () {
        Route::get('/', [CategoryMenuController::class, 'show'])->name('show');
        Route::get('/songs/search', [CategoryMenuController::class, 'searchSongs'])->name('songs.search');
        Route::post('/songs/{song}', [CategoryMenuController::class, 'attachSong'])->name('songs.attach');
        Route::delete('/songs/{song}', [CategoryMenuController::class, 'detachSong'])->name('songs.detach');
    });

    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])->name('index');
        Route::post('/', [CategoryController::class, 'store'])->name('store');
        Route::post('/{category}/move', [CategoryController::class, 'move'])->name('move');
        Route::post('/{category}/status', [CategoryController::class, 'updateStatus'])->name('update-status');
        Route::match(['put', 'patch'], '/{category}', [CategoryController::class, 'update'])->name('update');
        Route::delete('/{category}', [CategoryController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('songs')->name('songs.')->group(function () {
        Route::get('/', [SongController::class, 'index'])->name('index');
        Route::match(['get', 'post'], '/download-all', [SongController::class, 'downloadAll'])->name('download-all');
        Route::post('/', [SongController::class, 'store'])->name('store');
        Route::match(['put', 'patch'], '/{song}', [SongController::class, 'update'])->name('update');
        Route::delete('/{song}', [SongController::class, 'destroy'])->name('destroy');
    });

    // Menu Lirik — mengelola teks lirik untuk mode Teks Only di aplikasi.
    Route::prefix('lyrics')->name('lyrics.')->group(function () {
        Route::get('/', [LyricController::class, 'index'])->name('index');
        Route::match(['put', 'patch'], '/{song}', [LyricController::class, 'update'])->name('update');
    });

    // Menu Musik — unggah MP3 ke Google Drive untuk lagu dari katalog.
    Route::prefix('music')->name('music.')->group(function () {
        Route::get('/', [AdminMusicController::class, 'index'])->name('index');
        Route::post('/', [AdminMusicController::class, 'store'])->name('store');
        Route::match(['put', 'patch'], '/songs/{song}', [AdminMusicController::class, 'uploadForSong'])->name('songs.upload');
        Route::match(['put', 'patch'], '/{music}', [AdminMusicController::class, 'update'])->name('update');
        Route::post('/{music}/status', [AdminMusicController::class, 'updateStatus'])->name('update-status');
        Route::delete('/{music}', [AdminMusicController::class, 'destroy'])->name('destroy');
    });

    // Dikelola dari modal "Kelola Nada Lagu" di halaman Lagu.
    Route::prefix('nadas')->name('nadas.')->group(function () {
        Route::post('/', [NadaController::class, 'store'])->name('store');
        Route::match(['put', 'patch'], '/{nada}', [NadaController::class, 'update'])->name('update');
        Route::delete('/{nada}', [NadaController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'edit'])->name('edit');
        Route::patch('/', [ProfileController::class, 'update'])->name('update');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password.update');
    });

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingController::class, 'edit'])->name('edit');
        Route::match(['put', 'patch'], '/', [SettingController::class, 'update'])->name('update');
    });
});
