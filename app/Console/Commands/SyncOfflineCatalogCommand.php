<?php

namespace App\Console\Commands;

use App\Services\Metadata\OfflineCatalogService;
use App\Services\Metadata\OmdbProvider;
use App\Services\Metadata\TmdbProvider;
use Illuminate\Console\Command;

class SyncOfflineCatalogCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'organizer:sync-offline-catalog
        {--source=all : Sync source (all, imdb, tmdb, omdb, local)}
        {--min-votes=200 : Minimum IMDb votes for dataset import}
        {--tmdb-pages=10 : Pages per TMDb discover stream}
        {--omdb-limit=30 : Max OMDb enrichment requests}
        {--backfill-db : Backfill missing genres on owned library items from the offline catalog}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Build or update the compact indexed offline SQLite reference catalog (IMDb, TMDb, OMDb, and pinned local library matches)';

    public function handle(OfflineCatalogService $catalog, TmdbProvider $tmdb, OmdbProvider $omdb): int
    {
        $source = strtolower((string) $this->option('source'));
        if (! in_array($source, ['all', 'imdb', 'tmdb', 'omdb', 'local'], true)) {
            $this->error("Invalid --source '{$source}'. Expected one of: all, imdb, tmdb, omdb, local.");

            return self::FAILURE;
        }

        $minVotes = max(0, (int) $this->option('min-votes'));
        $tmdbPages = max(1, (int) $this->option('tmdb-pages'));
        $omdbLimit = max(1, (int) $this->option('omdb-limit'));
        $backfillDb = (bool) $this->option('backfill-db');

        // Always sync local library first (or when explicitly requested) so manual pins exist before bulk imports
        if ($source === 'local' || $source === 'all') {
            $this->info('Syncing owned library items & preserving manual pins...');
            $localRes = $catalog->syncLocalLibrary(false);
            $this->line(sprintf(
                '  Movies: %d | Series: %d | Pinned Manual: %d | Collections: %d',
                $localRes['movies_synced'],
                $localRes['series_synced'],
                $localRes['pinned_manual'],
                $localRes['collections_imported']
            ));
        }

        if ($source === 'imdb' || $source === 'all') {
            $this->info("Downloading & importing IMDb public datasets (min-votes={$minVotes})...");

            try {
                $imdbRes = $catalog->syncImdbFromRemote(
                    $minVotes,
                    fn (int $count) => $this->line("  Processed {$count} IMDb records...")
                );
                $this->line(sprintf(
                    '  Imported: %d | Updated: %d | Skipped (low votes): %d | Preserved (pinned): %d',
                    $imdbRes['imported'],
                    $imdbRes['updated'],
                    $imdbRes['skipped_votes'],
                    $imdbRes['skipped_pinned']
                ));
            } catch (\Throwable $e) {
                $this->error('IMDb dataset sync failed: '.$e->getMessage());
                if ($source === 'imdb') {
                    return self::FAILURE;
                }
            }
        }

        if ($source === 'tmdb' || $source === 'all') {
            if (! $tmdb->isConfigured()) {
                $this->warn('TMDb API key is not configured; skipping TMDb discover pack.');
            } else {
                $this->info("Syncing TMDb discover pack ({$tmdbPages} pages/stream)...");
                $tmdbRes = $catalog->syncTmdbPack($tmdb, $tmdbPages);
                $this->line(sprintf(
                    '  Movies upserted: %d | Series upserted: %d',
                    $tmdbRes['movies_upserted'],
                    $tmdbRes['series_upserted']
                ));
            }
        }

        if ($source === 'omdb' || $source === 'all') {
            if (! $omdb->isConfigured()) {
                $this->warn('OMDb API key is not configured; skipping OMDb enrichment.');
            } else {
                $this->info("Enriching incomplete entries via OMDb / IMDb API (limit={$omdbLimit})...");
                $omdbRes = $catalog->enrichMissingWithOmdb($omdb, $omdbLimit);
                $this->line(sprintf(
                    '  Checked: %d | Enriched: %d',
                    $omdbRes['checked'],
                    $omdbRes['enriched']
                ));
            }
        }

        if ($backfillDb) {
            $this->info('Backfilling empty genres on owned library records from offline catalog...');
            $backfillRes = $catalog->syncLocalLibrary(true);
            $this->line("  Owned items backfilled: {$backfillRes['db_genres_backfilled']}");
        }

        $stats = $catalog->getStats();
        $sizeMb = round(((int) $stats['file_size_bytes']) / (1024 * 1024), 2);
        $this->newLine();
        $this->table(
            ['Metric', 'Value'],
            [
                ['Database Path', (string) $stats['path']],
                ['File Size', "{$sizeMb} MB"],
                ['Movies Indexed', (string) $stats['movies_count']],
                ['Series Indexed', (string) $stats['series_count']],
                ['Pinned Manual Matches', (string) $stats['pinned_count']],
                ['Collections Indexed', (string) $stats['collections_count']],
                ['Lookup Aliases', (string) $stats['aliases_count']],
            ]
        );

        return self::SUCCESS;
    }
}
