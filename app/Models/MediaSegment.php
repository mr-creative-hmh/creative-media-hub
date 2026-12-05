<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A skippable part of an episode: its intro or its end credits.
 *
 * @property int $id
 * @property int $episode_id
 * @property string $type intro|credits
 * @property float $start_seconds
 * @property float $end_seconds
 * @property float $confidence
 * @property string $source auto|manual
 * @property ?CarbonImmutable $created_at
 * @property ?CarbonImmutable $updated_at
 * @property-read ?Episode $episode
 */
class MediaSegment extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    public const TYPE_INTRO = 'intro';

    public const TYPE_CREDITS = 'credits';

    public const SOURCE_AUTO = 'auto';

    public const SOURCE_MANUAL = 'manual';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_seconds' => 'float',
            'end_seconds' => 'float',
            'confidence' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Episode, $this>
     */
    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }
}
