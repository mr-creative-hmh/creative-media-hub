<?php

namespace Database\Factories;

use App\Models\MediaSegment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaSegment>
 */
class MediaSegmentFactory extends Factory
{
    /**
     * Callers pass episode_id (episodes have no factory).
     *
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = fake()->numberBetween(0, 120);

        return [
            'type' => MediaSegment::TYPE_INTRO,
            'start_seconds' => $start,
            'end_seconds' => $start + fake()->numberBetween(20, 90),
            'confidence' => 0.9,
            'source' => MediaSegment::SOURCE_AUTO,
        ];
    }

    public function credits(): static
    {
        return $this->state(fn (): array => ['type' => MediaSegment::TYPE_CREDITS]);
    }

    public function manual(): static
    {
        return $this->state(fn (): array => ['source' => MediaSegment::SOURCE_MANUAL, 'confidence' => 1]);
    }
}
