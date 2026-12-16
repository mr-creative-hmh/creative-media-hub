<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Redundant single-column or duplicate prefix indexes superseded by Laravel's own *_unique constraints.
     *
     * @var array<string, list<string>>
     */
    protected array $redundantIndexes = [
        'watch_histories' => [
            'idx_watch_histories_user_watchable',
        ],
    ];

    /**
     * Hot-path composite and lookup indexes for seasons, episodes, genres, and watch history.
     *
     * @var array<string, array<string, list<string>>>
     */
    protected array $missingIndexes = [
        'seasons' => [
            'idx_seasons_series_season' => ['series_id', 'season_number'],
        ],
        'episodes' => [
            'idx_episodes_season_episode' => ['season_id', 'episode_number'],
        ],
        'genreables' => [
            'idx_genreables_genre_morph' => ['genre_id', 'genreable_type', 'genreable_id'],
        ],
        'watch_histories' => [
            'idx_watch_histories_user_completed_watched' => ['user_id', 'is_completed', 'last_watched_at'],
        ],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->redundantIndexes as $tableName => $indexNames) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($indexNames as $indexName) {
                if (Schema::hasIndex($tableName, $indexName)) {
                    Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                        $table->dropIndex($indexName);
                    });
                }
            }
        }

        foreach ($this->missingIndexes as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($indexes as $indexName => $columns) {
                if (! Schema::hasIndex($tableName, $indexName)) {
                    Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                        $table->index($columns, $indexName);
                    });
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->missingIndexes as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach (array_keys($indexes) as $indexName) {
                if (Schema::hasIndex($tableName, $indexName)) {
                    Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                        $table->dropIndex($indexName);
                    });
                }
            }
        }

        $restorableIndexes = [
            'watch_histories' => [
                'idx_watch_histories_user_watchable' => ['user_id', 'watchable_type', 'watchable_id'],
            ],
        ];

        foreach ($restorableIndexes as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($indexes as $indexName => $columns) {
                if (! Schema::hasIndex($tableName, $indexName)) {
                    Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                        $table->index($columns, $indexName);
                    });
                }
            }
        }
    }
};
