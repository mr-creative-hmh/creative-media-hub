<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Ensures the isolated SQLite cache/session/queue database exists and has
 * all ephemeral framework tables initialized before requests touch it.
 */
final class CacheDatabaseBootstrapper
{
    /**
     * Tracks connection+path pairs already verified in this worker process.
     *
     * @var array<string, true>
     */
    private static array $bootstrapped = [];

    public static function ensureReady(?string $connection = 'sqlite_cache'): void
    {
        $connectionName = $connection ?: 'sqlite_cache';
        $config = config("database.connections.{$connectionName}");

        if (! is_array($config) || ($config['driver'] ?? null) !== 'sqlite') {
            return;
        }

        $databasePath = (string) ($config['database'] ?? '');
        if ($databasePath === '') {
            return;
        }

        $cacheKey = "{$connectionName}|{$databasePath}";
        if (isset(self::$bootstrapped[$cacheKey])) {
            if ($databasePath === ':memory:' || is_file($databasePath)) {
                return;
            }

            unset(self::$bootstrapped[$cacheKey]);
        }

        if ($databasePath !== ':memory:') {
            File::ensureDirectoryExists(dirname($databasePath));
            if (! is_file($databasePath)) {
                @touch($databasePath);
            }
        }

        $schema = Schema::connection($connectionName);

        if (! $schema->hasTable('cache')) {
            $schema->create('cache', function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration')->index();
            });
        }

        if (! $schema->hasTable('cache_locks')) {
            $schema->create('cache_locks', function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration')->index();
            });
        }

        if (! $schema->hasTable('sessions')) {
            $schema->create('sessions', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        if (! $schema->hasTable('jobs')) {
            $schema->create('jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (! $schema->hasTable('job_batches')) {
            $schema->create('job_batches', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            });
        }

        if (! $schema->hasTable('failed_jobs')) {
            $schema->create('failed_jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }

        // Ensure fast pruning even if cache tables pre-dated the expiration index.
        if (! $schema->hasIndex('cache', 'cache_expiration_index')) {
            DB::connection($connectionName)->statement(
                'CREATE INDEX IF NOT EXISTS cache_expiration_index ON cache (expiration)'
            );
        }

        self::$bootstrapped[$cacheKey] = true;
    }

    public static function reset(): void
    {
        self::$bootstrapped = [];
    }
}
