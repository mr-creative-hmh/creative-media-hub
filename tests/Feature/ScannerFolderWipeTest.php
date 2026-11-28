<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Models\WatchHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScannerFolderWipeTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_folder_scan_only_wipes_items_inside_that_exact_folder(): void
    {
        $inside = MediaItem::create(['title' => 'Inside', 'file_path' => 'H:/Movies/Inside (2020)/Inside.mkv']);
        $sibling = MediaItem::create(['title' => 'Sibling', 'file_path' => 'H:/Movies2/Sibling (2020)/Sibling.mkv']);

        $this->postJson(route('api.scanner.scan-folder'), ['path' => 'H:/Movies', 'scan_mode' => 'fresh'])->assertOk();

        $this->assertModelMissing($inside);
        $this->assertModelExists($sibling);
    }

    public function test_fresh_folder_scan_removes_dependent_rows_and_empty_series(): void
    {
        $movie = MediaItem::create(['title' => 'Inside', 'file_path' => 'H:/Movies/Inside.mkv']);
        $movieSubtitle = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'en',
            'language_name' => 'English',
            'file_path' => 'H:/Movies/Inside.en.srt',
            'format' => 'srt',
        ]);
        $history = WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_type' => MediaItem::class,
            'watchable_id' => $movie->id,
        ]);

        $series = Series::create(['title' => 'Show', 'folder_path' => 'H:/Movies/Show']);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1]);
        Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Pilot',
            'file_path' => 'H:/Movies/Show/S01E01.mkv',
        ]);

        $this->postJson(route('api.scanner.scan-folder'), ['path' => 'H:/Movies', 'scan_mode' => 'fresh'])->assertOk();

        $this->assertModelMissing($movieSubtitle);
        $this->assertModelMissing($history);
        $this->assertModelMissing($season);
        $this->assertModelMissing($series);
    }
}
