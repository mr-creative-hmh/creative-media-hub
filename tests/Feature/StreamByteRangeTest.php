<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StreamByteRangeTest extends TestCase
{
    use RefreshDatabase;

    private string $videoPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->videoPath = storage_path('framework/testing/range_'.uniqid().'.mp4');
        File::ensureDirectoryExists(dirname($this->videoPath));
        File::put($this->videoPath, '0123456789');
    }

    protected function tearDown(): void
    {
        File::delete($this->videoPath);

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function satisfiableRanges(): array
    {
        return [
            'bounded' => ['bytes=2-4', 'bytes 2-4/10', '234'],
            'open ended' => ['bytes=7-', 'bytes 7-9/10', '789'],
            'end past file size is clamped' => ['bytes=8-999999', 'bytes 8-9/10', '89'],
            'suffix' => ['bytes=-3', 'bytes 7-9/10', '789'],
        ];
    }

    #[DataProvider('satisfiableRanges')]
    public function test_satisfiable_range_returns_partial_content(string $range, string $contentRange, string $body): void
    {
        $movie = MediaItem::create(['title' => 'Range', 'file_path' => $this->videoPath]);

        $response = $this->get(route('stream.movie', $movie), ['Range' => $range]);

        $response->assertStatus(206);
        $response->assertHeader('Content-Range', $contentRange);
        $response->assertHeader('Content-Length', (string) strlen($body));
        $this->assertSame($body, $response->streamedContent());
    }

    public function test_range_starting_past_end_of_file_is_unsatisfiable(): void
    {
        $movie = MediaItem::create(['title' => 'Range', 'file_path' => $this->videoPath]);

        $this->get(route('stream.movie', $movie), ['Range' => 'bytes=10-'])
            ->assertStatus(416)
            ->assertHeader('Content-Range', 'bytes */10');
    }

    public function test_request_without_range_returns_whole_file(): void
    {
        $movie = MediaItem::create(['title' => 'Range', 'file_path' => $this->videoPath]);

        $response = $this->get(route('stream.movie', $movie));

        $response->assertOk();
        $this->assertSame('0123456789', $response->streamedContent());
    }
}
