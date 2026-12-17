<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RuntimeConfigurationTest extends TestCase
{
    public function test_frankenphp_caddyfile_and_production_ini_are_configured(): void
    {
        $caddyfile = base_path('Caddyfile');
        $phpIni = base_path('config/php-production.ini');

        $this->assertFileExists($caddyfile);
        $this->assertFileExists($phpIni);

        $caddyContent = File::get($caddyfile);
        $this->assertStringContainsString('auto_https off', $caddyContent);
        $this->assertStringContainsString('{$SERVER_NAME:http://:8088}', $caddyContent);
        $this->assertStringContainsString('encode zstd gzip', $caddyContent);
        $this->assertStringContainsString('php_server', $caddyContent);
        $this->assertStringNotContainsString('try_files {path}', $caddyContent);
        $this->assertStringContainsString('X-Accel-Buffering "no"', $caddyContent);

        $iniContent = File::get($phpIni);
        $this->assertStringContainsString('opcache.enable = 1', $iniContent);
        $this->assertStringContainsString('opcache.jit = tracing', $iniContent);
        $this->assertStringContainsString('realpath_cache_size = 16M', $iniContent);
        $this->assertStringContainsString('max_execution_time = 120', $iniContent);
    }

    public function test_windows_launchers_and_setup_script_exist_with_app_mode_support(): void
    {
        $startBat = base_path('Start-CreativeMediaHub.bat');
        $stopBat = base_path('Stop-CreativeMediaHub.bat');
        $vbs = base_path('Launch-CreativeMediaHub-App.vbs');
        $setupPs1 = base_path('scripts/setup-frankenphp.ps1');

        $this->assertFileExists($startBat);
        $this->assertFileExists($stopBat);
        $this->assertFileExists($vbs);
        $this->assertFileExists($setupPs1);

        $startContent = File::get($startBat);
        $this->assertStringContainsString('frankenphp.exe', $startContent);
        $this->assertStringContainsString('Caddyfile', $startContent);
        $this->assertStringContainsString('http://127.0.0.1:%PORT%', $startContent);
        $this->assertStringContainsString('PHPRC', $startContent);
        $this->assertStringContainsString('--app=%URL%', $startContent);
        $this->assertStringContainsString('--lan', $startContent);

        $setupContent = File::get($setupPs1);
        $this->assertStringContainsString('extension=pdo_sqlite', $setupContent);
        $this->assertStringContainsString('extension=mbstring', $setupContent);
        $this->assertStringContainsString('curl.cainfo', $setupContent);
        $this->assertStringContainsString('openssl.cafile', $setupContent);
        $this->assertStringContainsString('cacert.pem', $setupContent);

        $vbsContent = File::get($vbs);
        $this->assertStringContainsString('--app --silent', $vbsContent);
    }

    public function test_env_example_and_runtime_configs_reflect_dual_sqlite_and_persistent_sessions(): void
    {
        $this->assertIsArray(config('database.connections.sqlite_cache'));
        $this->assertSame('sqlite', config('database.connections.sqlite_cache.driver'));
        $this->assertFalse(config('database.connections.sqlite_cache.foreign_key_constraints'));
        $this->assertFalse(config('media.auto_generate_seek_previews'));
        $this->assertFalse(config('media.auto_detect_segments'));
        $this->assertSame(500, config('media.seek_sprites_max_mb'));

        $envExample = File::get(base_path('.env.example'));
        $this->assertStringContainsString('SESSION_CONNECTION=sqlite_cache', $envExample);
        $this->assertStringContainsString('SESSION_LIFETIME=43200', $envExample);
        $this->assertStringContainsString('DB_CACHE_CONNECTION=sqlite_cache', $envExample);
        $this->assertStringContainsString('MEDIA_AUTO_GENERATE_SEEK_PREVIEWS=false', $envExample);
    }
}
