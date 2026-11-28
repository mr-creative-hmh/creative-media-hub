<?php

namespace Tests;

use App\Models\AppSetting;
use App\Models\User;
use App\Services\Downloader\Aria2Service;
use App\Services\Organizer\PhysicalOrganizerService;
use App\Support\StreamAccessToken;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\OfflineAria2Service;

abstract class TestCase extends BaseTestCase
{
    /**
     * Whether this test case should automatically authenticate as admin in setUp().
     */
    protected bool $authenticateAsAdmin = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Tests never reach real websites (TMDB, TVMaze, subtitle providers…): each test fakes
        // the requests it expects, and any other request fails loudly instead of hitting the network.
        Http::preventStrayRequests();
        $this->app->instance(Aria2Service::class, new OfflineAria2Service);
        PhysicalOrganizerService::resetStaticCaches();
        AppSetting::flushMemo();

        if ($this->authenticateAsAdmin && in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            $this->actingAsAdmin();
        }
    }

    /**
     * Authenticate the profile, including the stream access cookie that stateless stream routes rely on.
     *
     * @param  string|null  $guard
     */
    public function actingAs(Authenticatable $user, $guard = null): static
    {
        if ($user instanceof User) {
            $this->withCredentials()->withUnencryptedCookie(StreamAccessToken::COOKIE, StreamAccessToken::for($user));
        }

        return parent::actingAs($user, $guard);
    }

    /**
     * Authenticate as an administrator profile for protected test routes.
     */
    public function actingAsAdmin(?User $user = null): static
    {
        $admin = $user ?? User::where('role', 'admin')->first() ?? User::factory()->admin()->create();

        return $this->actingAs($admin);
    }

    /**
     * Authenticate as a standard viewer profile for protected test routes.
     */
    public function actingAsUser(?User $user = null): static
    {
        $viewer = $user ?? User::factory()->create();

        return $this->actingAs($viewer);
    }
}
