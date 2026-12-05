<?php

namespace Tests\Unit;

use App\Models\AppSetting;
use App\Support\LibraryPaths;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryPathsTest extends TestCase
{
    use RefreshDatabase;

    public function test_paths_come_from_config_by_default(): void
    {
        config(['media.library_root' => 'E:\\Library\\', 'media.movies_folder' => 'Films', 'media.series_folder' => 'Shows']);

        $this->assertSame('E:/Library', LibraryPaths::root());
        $this->assertSame('E:/Library/Films', LibraryPaths::movies());
        $this->assertSame('E:/Library/Shows', LibraryPaths::series());
    }

    public function test_the_in_app_target_root_setting_wins_over_config(): void
    {
        config(['media.library_root' => 'H:/Entertainment']);
        AppSetting::set('organizer_default_target_root', 'G:/Media');

        $this->assertSame('G:/Media', LibraryPaths::root());
    }

    public function test_shorts_anthology_collections_are_configurable(): void
    {
        config(['media.shorts_anthology_collection_ids' => [1758656, 42]]);

        $this->assertTrue(LibraryPaths::isShortsAnthologyCollection('42'));
        $this->assertFalse(LibraryPaths::isShortsAnthologyCollection(7));
        $this->assertFalse(LibraryPaths::isShortsAnthologyCollection(null));
    }
}
