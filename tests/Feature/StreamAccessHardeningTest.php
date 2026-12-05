<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Support\StreamAccessToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Malformed input to the stateless stream routes is refused cleanly instead of crashing.
 */
class StreamAccessHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected bool $authenticateAsAdmin = false;

    public function test_an_array_shaped_access_cookie_is_treated_as_signed_out(): void
    {
        $movie = MediaItem::create(['title' => 'Cookie Movie']);

        $response = $this->call('GET', route('stream.movie', $movie), [], [StreamAccessToken::COOKIE => ['forged']]);

        $response->assertStatus(401);
    }
}
