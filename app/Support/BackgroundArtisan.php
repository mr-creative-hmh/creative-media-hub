<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Runs an Artisan command as a detached background process.
 *
 * Long work triggered from a web request (e.g. fetching metadata for every episode of a series)
 * must not hold the request — and the app is usually served without a queue worker, so a queued
 * job would never run. This starts the CLI PHP binary detached, the same way aria2 is launched.
 */
class BackgroundArtisan
{
    /**
     * @param  array<string, scalar|bool>  $options  e.g. ['--series' => 12, '--force' => true]
     */
    public function run(string $command, array $options = []): bool
    {
        return $this->execute($command, $options, false);
    }

    /**
     * Launch a background Artisan command at lower OS scheduling priority so playback stays smooth.
     *
     * @param  array<string, scalar|bool>  $options  e.g. ['--path' => 'D:/Movies/Film.mkv']
     */
    public function runLowPriority(string $command, array $options = []): bool
    {
        return $this->execute($command, $options, true);
    }

    /**
     * @param  array<string, scalar|bool>  $options
     */
    protected function execute(string $command, array $options, bool $lowPriority): bool
    {
        $binary = $this->phpBinary();
        $arguments = [$binary];

        if (str_contains(strtolower(basename($binary)), 'frankenphp')) {
            $arguments[] = 'php-cli';
        }

        $arguments[] = base_path('artisan');
        $arguments[] = $command;

        foreach ($options as $name => $value) {
            if ($value === true) {
                $arguments[] = $name;
            } elseif ($value !== false) {
                $arguments[] = "{$name}={$value}";
            }
        }

        $commandLine = implode(' ', array_map('escapeshellarg', $arguments));

        try {
            if (PHP_OS_FAMILY === 'Windows') {
                $prefix = $lowPriority ? 'start "" /B /BELOWNORMAL ' : 'start "" /B ';
                $handle = popen($prefix.$commandLine.' > NUL 2>&1', 'r');
                if ($handle === false) {
                    throw new \RuntimeException('popen() failed');
                }
                pclose($handle);
            } else {
                $prefix = $lowPriority ? 'nice -n 10 ' : '';
                exec($prefix.$commandLine.' > /dev/null 2>&1 &');
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning("Could not start background command {$command}: ".$e->getMessage());

            return false;
        }
    }

    /**
     * The CLI PHP binary: under a FastCGI server PHP_BINARY points at php-cgi, which would
     * print HTTP headers instead of running the command cleanly.
     */
    protected function phpBinary(): string
    {
        $binary = PHP_BINARY;
        $directory = dirname($binary);

        foreach (['php.exe', 'php'] as $cli) {
            if (str_contains(strtolower(basename($binary)), 'cgi') && is_file("{$directory}/{$cli}")) {
                return "{$directory}/{$cli}";
            }
        }

        return $binary;
    }
}
