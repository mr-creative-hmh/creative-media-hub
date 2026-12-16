<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * @property int $id
 * @property string $key
 * @property ?string $value
 * @property string $type
 * @property ?CarbonImmutable $created_at
 * @property ?CarbonImmutable $updated_at
 */
class AppSetting extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    private const CACHE_KEY = 'app_settings.all';

    private const CACHE_TTL_SECONDS = 300;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(function (): void {
            static::flushMemo();
        });

        static::deleted(function (): void {
            static::flushMemo();
        });
    }

    public static function flushMemo(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = static::allSettings();
        $cached = $all[$key] ?? null;

        if ($cached === null) {
            return $default;
        }

        return match ($cached['type']) {
            'boolean' => filter_var($cached['value'], FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $cached['value'],
            'json' => json_decode((string) $cached['value'], true),
            default => $cached['value'],
        };
    }

    public static function set(string $key, mixed $value, string $type = 'string'): void
    {
        $storedValue = is_array($value) ? json_encode($value) : (string) $value;
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $storedValue, 'type' => $type]
        );
        static::flushMemo();
    }

    /**
     * Batch-load all application settings into the request memo cache + underlying cache store.
     *
     * @return array<string, array{value: ?string, type: string}>
     */
    protected static function allSettings(): array
    {
        /** @var array<string, array{value: ?string, type: string}> $settings */
        $settings = Cache::memo()->remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            $map = [];
            foreach (static::query()->get(['key', 'value', 'type']) as $row) {
                $map[$row->key] = [
                    'value' => $row->value,
                    'type' => (string) ($row->type ?: 'string'),
                ];
            }

            return $map;
        });

        return $settings;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'string',
            'type' => 'string',
        ];
    }
}
