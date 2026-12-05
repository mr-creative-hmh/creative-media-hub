<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\Subtitle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Styled (ASS/SSA) subtitles are served as their original script for the player's renderer.
 */
class AssSubtitleTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    private const SCRIPT = "[Script Info]\nScriptType: v4.00+\n\n[V4+ Styles]\nFormat: Name, Fontname\nStyle: Default,Arial\n\n[Events]\nFormat: Layer, Start, End, Style, Text\nDialogue: 0,0:00:01.00,0:00:03.00,Default,{\\c&H00FFFF&}Hello\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir().'/cmh_ass_'.uniqid());
        File::makeDirectory($this->sandbox, 0755, true);
        $this->app->useStoragePath($this->sandbox.'/storage');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_an_ass_file_is_served_with_its_styling_intact(): void
    {
        $subtitle = $this->subtitleFor($this->sandbox.'/Movie.en.ass', self::SCRIPT);

        $response = $this->get(route('stream.subtitle.ass', $subtitle))->assertOk();

        $this->assertStringContainsString('{\\c&H00FFFF&}Hello', $response->getContent());
        $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
    }

    public function test_a_track_that_is_not_really_ass_is_not_found(): void
    {
        $subtitle = $this->subtitleFor($this->sandbox.'/Movie.en.srt', "1\n00:00:01,000 --> 00:00:03,000\nHello\n");

        $this->get(route('stream.subtitle.ass', $subtitle))->assertNotFound();
    }

    public function test_an_embedded_ass_track_is_extracted_without_conversion(): void
    {
        Process::fake(['*' => Process::result(str_replace("\n[Events]", "\0\n[Events]", self::SCRIPT))]);
        $video = $this->sandbox.'/Movie.mkv';
        File::put($video, 'video');
        $movie = MediaItem::create(['title' => 'Styled', 'file_path' => $video]);
        $subtitle = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'en',
            'format' => 'ass',
            'file_path' => "embedded:2:{$video}",
            'is_embedded' => true,
        ]);

        $this->get(route('stream.subtitle.ass', $subtitle))
            ->assertOk()
            ->assertSee('[Script Info]', false)
            ->assertDontSee("\0", false);

        Process::assertRan(fn ($process): bool => in_array('0:s:2', $process->command, true)
            && in_array('copy', $process->command, true));
    }

    public function test_kids_profile_cannot_read_subtitles_of_a_restricted_title(): void
    {
        $subtitle = $this->subtitleFor($this->sandbox.'/Movie.en.ass', self::SCRIPT, ['content_rating' => 'R']);
        $this->actingAs(User::factory()->kids()->create());

        $this->assertContains($this->get(route('stream.subtitle.ass', $subtitle))->status(), [403, 404]);
    }

    public function test_pages_are_not_cross_origin_isolated_so_the_renderer_worker_can_load(): void
    {
        $response = $this->get(route('home'))->assertOk();

        $response->assertHeaderMissing('Cross-Origin-Embedder-Policy');
        $response->assertHeaderMissing('Cross-Origin-Opener-Policy');
    }

    /**
     * @param  array<string, mixed>  $movieAttributes
     */
    private function subtitleFor(string $path, string $contents, array $movieAttributes = []): Subtitle
    {
        File::put($path, $contents);
        $movie = MediaItem::create(['title' => 'Styled Movie', ...$movieAttributes]);

        return Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'en',
            'format' => 'ass',
            'file_path' => $path,
        ]);
    }
}
