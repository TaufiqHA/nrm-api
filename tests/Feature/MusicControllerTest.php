<?php

use App\Models\Category;
use App\Models\Music;
use App\Models\Song;
use App\Services\GoogleDriveService;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

test('music endpoint only returns active music', function () {
    Music::create([
        'musictitle' => 'Aktif',
        'musicartist' => 'Artis',
        'musicfileid' => 'drive-aktif',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    Music::create([
        'musictitle' => 'Nonaktif',
        'musicfileid' => 'drive-nonaktif',
        'is_active' => false,
        'sort_order' => 2,
    ]);

    $response = $this->getJson('/api/music');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.musictitle', 'Aktif')
        ->assertJsonPath('data.0.stream_url', url('/api/music/1/stream'));
});

test('music endpoint excludes music that is still uploading', function () {
    Music::create([
        'musictitle' => 'Sedang Unggah',
        'musicfileid' => null,
        'is_active' => true,
        'sort_order' => 1,
        'upload_status' => 'pending',
    ]);

    $this->getJson('/api/music')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('music endpoint returns music whose drive file exists despite stale status', function () {
    Music::create([
        'musictitle' => 'File Lama',
        'musicfileid' => 'drive-1',
        'is_active' => true,
        'sort_order' => 1,
        'upload_status' => 'failed',
        'upload_error' => 'Worker berhenti sebelum menyimpan status.',
    ]);

    $this->getJson('/api/music')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.musictitle', 'File Lama');
});

test('music endpoint can search by title or artist', function () {
    Music::create([
        'musictitle' => 'Pujian Pagi',
        'musicartist' => 'Tim Musik',
        'musicfileid' => 'drive-1',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    Music::create([
        'musictitle' => 'Sore',
        'musicartist' => 'Lain',
        'musicfileid' => 'drive-2',
        'is_active' => true,
        'sort_order' => 2,
    ]);

    $this->getJson('/api/music?search=Tim Musik')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.musictitle', 'Pujian Pagi');
});

test('music endpoint filters music by song category', function () {
    $firstCategory = Category::factory()->create(['songcategoryname' => 'Pujian']);
    $secondCategory = Category::factory()->create(['songcategoryname' => 'Ibadah']);

    $firstSong = Song::factory()->create([
        'songtitle' => 'Lagu Pujian',
        'songcategory' => $firstCategory->songcategoryid,
    ]);
    $secondSong = Song::factory()->create([
        'songtitle' => 'Lagu Ibadah',
        'songcategory' => $secondCategory->songcategoryid,
    ]);

    Music::create([
        'songid' => $firstSong->songid,
        'musictitle' => $firstSong->songtitle,
        'musicfileid' => 'drive-1',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    Music::create([
        'songid' => $secondSong->songid,
        'musictitle' => $secondSong->songtitle,
        'musicfileid' => 'drive-2',
        'is_active' => true,
        'sort_order' => 2,
    ]);

    $this->getJson("/api/music?songcategory={$firstCategory->songcategoryid}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.musictitle', 'Lagu Pujian')
        ->assertJsonPath('data.0.songcategory', $firstCategory->songcategoryid);
});

test('music endpoint returns uploaded music linked to a catalog song', function () {
    $song = Song::factory()->create([
        'songtitle' => 'Pujian Sore',
        'songsinger' => '7',
    ]);

    Music::create([
        'songid' => $song->songid,
        'musictitle' => $song->songtitle,
        'musicartist' => $song->songsinger,
        'musicfileid' => 'drive-1',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->getJson('/api/music')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.songid', $song->songid)
        ->assertJsonPath('data.0.musictitle', 'Pujian Sore')
        ->assertJsonPath('data.0.musicartist', '7');
});

test('music endpoint includes lyric from the linked catalog song', function () {
    $song = Song::factory()->create([
        'songtitle' => 'Pujian Sore',
        'songsinger' => '7',
        'songlyric' => "Ayat 1\nBeribu lidah patutlah\n\nReff\nMenyembah Dia",
    ]);

    Music::create([
        'songid' => $song->songid,
        'musictitle' => $song->songtitle,
        'musicartist' => $song->songsinger,
        'musicfileid' => 'drive-1',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->getJson('/api/music')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.songlyric', "Ayat 1\nBeribu lidah patutlah\n\nReff\nMenyembah Dia")
        ->assertJsonMissingPath('data.0.song');
});

test('music endpoint returns null lyric when music has no linked song', function () {
    Music::create([
        'musictitle' => 'Musik Mandiri',
        'musicfileid' => 'drive-1',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->getJson('/api/music')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.songlyric', null);
});

test('stream endpoint proxies drive content with range support', function () {
    $music = Music::create([
        'musictitle' => 'Stream',
        'musicfileid' => 'drive-1',
        'musicfilename' => 'stream.mp3',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->mock(GoogleDriveService::class, function (MockInterface $mock) {
        $mock->shouldReceive('openStream')
            ->once()
            ->with('drive-1', 'bytes=0-3')
            ->andReturn([
                'status' => 206,
                'headers' => [
                    'Content-Type' => 'audio/mpeg',
                    'Content-Length' => '4',
                    'Content-Range' => 'bytes 0-3/100',
                    'Accept-Ranges' => 'bytes',
                ],
                'body' => Utils::streamFor('ID3x'),
            ]);
    });

    $response = $this->withHeaders(['Range' => 'bytes=0-3'])
        ->get('/api/music/'.$music->musicid.'/stream');

    $response->assertStatus(206)
        ->assertHeader('Content-Type', 'audio/mpeg')
        ->assertHeader('Content-Range', 'bytes 0-3/100');

    expect($response->streamedContent())->toBe('ID3x');
});

test('stream endpoint serves an existing drive file despite stale status', function () {
    $music = Music::create([
        'musictitle' => 'File Lama',
        'musicfileid' => 'drive-1',
        'musicfilename' => 'lama.mp3',
        'is_active' => true,
        'sort_order' => 1,
        'upload_status' => 'failed',
    ]);

    $this->mock(GoogleDriveService::class, function (MockInterface $mock) {
        $mock->shouldReceive('openStream')
            ->once()
            ->with('drive-1', null)
            ->andReturn([
                'status' => 200,
                'headers' => [
                    'Content-Type' => 'audio/mpeg',
                    'Content-Length' => '4',
                ],
                'body' => Utils::streamFor('ID3x'),
            ]);
    });

    $response = $this->get('/api/music/'.$music->musicid.'/stream');

    $response->assertOk()
        ->assertHeader('Content-Type', 'audio/mpeg');

    expect($response->streamedContent())->toBe('ID3x');
});

test('stream endpoint returns 404 when drive file is missing', function () {
    $music = Music::create([
        'musictitle' => 'Hilang',
        'musicfileid' => 'drive-hilang',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->mock(GoogleDriveService::class, function (MockInterface $mock) {
        $mock->shouldReceive('openStream')
            ->once()
            ->andThrow(new RuntimeException('File musik tidak ditemukan di Google Drive.'));
    });

    $this->get('/api/music/'.$music->musicid.'/stream')->assertStatus(404);
});
