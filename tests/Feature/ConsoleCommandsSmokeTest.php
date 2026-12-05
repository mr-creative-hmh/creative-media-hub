<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every maintenance command boots, runs against an empty library and exits successfully. Storage
 * and the library root point at a throwaway folder so no command can touch the real index or drive.
 */
class ConsoleCommandsSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir().'/cmh_command_smoke_'.uniqid());
        File::makeDirectory($this->sandbox.'/library/Movies', 0755, true);
        File::makeDirectory($this->sandbox.'/library/TV Shows', 0755, true);
        File::makeDirectory($this->sandbox.'/storage/app', 0755, true);
        File::makeDirectory($this->sandbox.'/downloads', 0755, true);

        $this->app->useStoragePath($this->sandbox.'/storage');
        config([
            'media.library_root' => $this->sandbox.'/library',
            'media.downloads_dir' => $this->sandbox.'/downloads',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function commands(): array
    {
        return [
            'audit collections' => ['library:audit-collections', ['--dry-run' => true]],
            'audit physical movies' => ['library:audit-physical-movies', ['--dry-run' => true]],
            'backfill collections' => ['media:backfill-collections', []],
            'build index' => ['library:build-index', []],
            'cache all artwork' => ['library:cache-all-artwork', []],
            'check subtitles' => ['subtitles:check', ['--dry-run' => true, '--path' => '{library}']],
            'deduplicate subtitles' => ['subtitles:deduplicate-and-sync', ['--dry-run' => true, '--path' => '{library}']],
            'enrich episodes' => ['media:enrich-episodes', []],
            'normalize resolutions' => ['library:normalize-resolutions', []],
            'repair embedded subtitles' => ['subtitles:repair-embedded', ['--dry-run' => true]],
            'sanitize' => ['library:sanitize', ['--dry-run' => true]],
            'sync collections' => ['library:sync-collections', ['--dry-run' => true]],
            'translate episodes' => ['media:translate-episodes', []],
            'organizer watch' => ['organizer:watch', ['--dry-run' => true]],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    #[DataProvider('commands')]
    public function test_command_runs_successfully_on_an_empty_library(string $command, array $options): void
    {
        $options = array_map(
            fn (mixed $value): mixed => $value === '{library}' ? $this->sandbox.'/library' : $value,
            $options,
        );

        $this->artisan($command, $options)->assertSuccessful();
    }

    public function test_scheduled_organizer_watch_does_nothing_while_the_watcher_is_off(): void
    {
        AppSetting::set('organizer_watcher_enabled', '0');

        $this->artisan('organizer:watch')
            ->expectsOutput('The organizer watcher is turned off; nothing to do.')
            ->assertSuccessful();

        $this->assertNull(AppSetting::get('organizer_watcher_last_check'));
    }

    public function test_organizer_watch_reports_a_check_while_the_watcher_is_on(): void
    {
        AppSetting::set('organizer_watcher_enabled', '1');

        $this->artisan('organizer:watch')
            ->expectsOutput('Scanned: 0, Ready: 0, Organized: 0')
            ->assertSuccessful();

        $this->assertNotNull(AppSetting::get('organizer_watcher_last_check'));
    }
}
