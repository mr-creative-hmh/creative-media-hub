<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\DevTools\DevTools;
use Tests\TestCase;

/**
 * The Inertia DevTools request recorder stays off unless explicitly enabled.
 */
class InertiaDevToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_devtools_recorder_is_off_by_default_and_writes_nothing(): void
    {
        $this->assertFalse(config('inertia.devtools.enabled'));
        $this->assertFalse(DevTools::enabled());

        $path = config('inertia.devtools.storage.path');
        $before = File::isDirectory($path) ? count(File::files($path)) : 0;

        $this->get(route('home'))->assertOk();

        $after = File::isDirectory($path) ? count(File::files($path)) : 0;
        $this->assertSame($before, $after);
    }
}
