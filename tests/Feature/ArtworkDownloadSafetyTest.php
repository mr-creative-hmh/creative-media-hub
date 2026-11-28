<?php

namespace Tests\Feature;

use App\Services\Metadata\ArtworkDownloadService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArtworkDownloadSafetyTest extends TestCase
{
    public function test_non_image_artwork_is_never_saved_into_public_storage(): void
    {
        Http::fake(['artwork.test/*' => Http::response(str_repeat('<script>alert(1)</script>', 40))]);
        $remoteUrl = 'https://artwork.test/poster.html';
        $hashedName = md5($remoteUrl);

        $result = app(ArtworkDownloadService::class)->downloadPoster($remoteUrl);

        $this->assertStringStartsNotWith('/storage/', (string) $result);
        $this->assertEmpty(File::glob(public_path("storage/posters/{$hashedName}.*")));
    }
}
