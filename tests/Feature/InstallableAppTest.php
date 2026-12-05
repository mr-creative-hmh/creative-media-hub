<?php

namespace Tests\Feature;

use Tests\TestCase;

class InstallableAppTest extends TestCase
{
    public function test_pages_link_the_manifest_and_its_icons_exist(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);

        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertContains('512x512', array_column($manifest['icons'], 'sizes'));
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }

    public function test_the_offline_page_needs_nothing_from_the_server_but_its_icon(): void
    {
        $html = (string) file_get_contents(public_path('offline.html'));

        $this->assertStringContainsString('Server not reachable', $html);
        $this->assertDoesNotMatchRegularExpression('/(href|src)="(?!\/icon-192\.png)[^"#]+"/', $html);
    }
}
