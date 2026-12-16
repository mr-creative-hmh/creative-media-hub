<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Services\Organizer\FilesystemScannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class OrganizerLoadVirtualLibraryTest extends TestCase
{
    use RefreshDatabase;

    private string $libraryDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->libraryDir = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_organizer_'.uniqid();
        File::ensureDirectoryExists($this->libraryDir.'/Movies');
        File::ensureDirectoryExists($this->libraryDir.'/TV Shows');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->libraryDir);

        parent::tearDown();
    }

    public function test_load_virtual_library_lists_existing_movie_and_episode_files(): void
    {
        $moviePath = $this->libraryDir.'/Movies/Heat (1995).mkv';
        $episodePath = $this->libraryDir.'/TV Shows/Dark - S01E01.mkv';
        File::put($moviePath, 'x');
        File::put($episodePath, 'x');

        $movie = MediaItem::create([
            'title' => 'Heat',
            'release_year' => 1995,
            'file_path' => $moviePath,
            'file_size_bytes' => 1536,
            'collection_name' => 'Mann Collection',
        ]);
        $movie->subtitles()->create(['language' => 'ar', 'file_path' => $this->libraryDir.'/Movies/Heat (1995).ar.srt']);
        MediaItem::create(['title' => 'Gone From Disk', 'file_path' => $this->libraryDir.'/Movies/missing.mkv']);
        MediaItem::create(['title' => 'No File']);

        $series = Series::create(['title' => 'Dark']);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 2, 'title' => 'Season 2']);
        Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 3,
            'title' => 'Ghosts',
            'file_path' => $episodePath,
            'resolution' => '2160p',
            'video_codec' => 'H.264',
        ]);

        $this->getJson(route('api.organizer.load-virtual'))
            ->assertOk()
            ->assertExactJson([
                'count' => 2,
                'files' => [
                    [
                        'path' => $moviePath,
                        'filename' => 'Heat (1995).mkv',
                        'size_bytes' => 1536,
                        'size_formatted' => '1.50 KB',
                        'collection_name' => 'Mann Collection',
                        'genres' => [],
                        'tmdb_id' => null,
                        'imdb_id' => null,
                        'parsed' => [
                            'type' => 'movie',
                            'title' => 'Heat',
                            'original_title' => null,
                            'original_language' => null,
                            'origin_country' => null,
                            'clean_title' => 'Heat',
                            'year' => 1995,
                            'resolution' => '1080p',
                            'codec' => 'HEVC',
                            'collection_name' => 'Mann Collection',
                        ],
                        'subtitles' => [
                            ['path' => $this->libraryDir.'/Movies/Heat (1995).ar.srt', 'language' => 'ar'],
                        ],
                    ],
                    [
                        'path' => $episodePath,
                        'filename' => 'Dark - S01E01.mkv',
                        'size_bytes' => null,
                        'size_formatted' => '450 MB',
                        'genres' => [],
                        'tmdb_id' => null,
                        'imdb_id' => null,
                        'parsed' => [
                            'type' => 'series',
                            'series_title' => 'Dark',
                            'original_title' => null,
                            'original_language' => null,
                            'origin_country' => null,
                            'season' => 2,
                            'episode' => 3,
                            'resolution' => '2160p',
                            'codec' => 'H.264',
                        ],
                        'subtitles' => [],
                    ],
                ],
            ]);
    }

    public function test_organizer_defaults_and_quick_access_folders_come_from_library_paths(): void
    {
        config([
            'media.library_root' => $this->libraryDir,
            'media.downloads_dir' => $this->libraryDir.'/missing-downloads',
        ]);

        $this->get(route('organizer.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('defaultWorkingDir', $this->libraryDir)
                ->where('watcherStatus.target_root', $this->libraryDir));

        $shortcuts = app(FilesystemScannerService::class)->browseDirectory(null)['shortcuts'];
        $paths = array_column($shortcuts, 'path');

        $this->assertContains($this->libraryDir, $paths);
        $this->assertContains($this->libraryDir.'/Movies', $paths);
        $this->assertContains($this->libraryDir.'/TV Shows', $paths);
        $this->assertNotContains($this->libraryDir.'/missing-downloads', $paths);
        $this->assertContains(['name' => 'TV Shows', 'path' => $this->libraryDir.'/TV Shows'], array_map(
            fn (array $shortcut): array => ['name' => preg_replace('/ \([A-Z]:\)$/', '', $shortcut['name']), 'path' => $shortcut['path']],
            $shortcuts,
        ));
    }
}
