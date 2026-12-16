<?php

namespace App\Console\Commands;

use App\Services\Subtitles\SubtitleHealthCheckService;
use Illuminate\Console\Command;

class RepairLibrarySubtitlesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'subtitles:repair-library
        {--dry-run : Preview database and embedded subtitle repairs without modifying anything}
        {--fix : Persist repairs to the database (required to apply changes)}
        {--reprobe-all : Re-probe every video with embedded subtitles instead of only suspect rows}
        {--series= : Filter repair to a specific series or movie title}
        {--no-orphans : Skip pruning missing external subtitle DB records}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Prune missing external subtitle DB rows, normalize legacy ISO codes, and re-probe/repair misclassified embedded subtitle tracks';

    public function handle(SubtitleHealthCheckService $healthService): int
    {
        $explicitDryRun = (bool) $this->option('dry-run');
        $explicitFix = (bool) $this->option('fix');
        $dryRun = $explicitDryRun || ! $explicitFix;

        $this->info($dryRun
            ? '🔍 Running library subtitle repair in DRY-RUN mode (no database writes)...'
            : '🛠️ Running library subtitle repair in FIX mode...');

        $report = $healthService->repairLibrarySubtitles([
            'dry_run' => $dryRun,
            'prune_orphans' => ! (bool) $this->option('no-orphans'),
            'normalize_db_codes' => true,
            'repair_embedded' => true,
            'reprobe_all' => (bool) $this->option('reprobe-all'),
            'series_filter' => $this->option('series') ? (string) $this->option('series') : null,
        ]);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Mode', $report['dry_run'] ? 'Dry Run' : 'Live Fix'],
                ['External Orphans Found', (string) $report['orphans_found']],
                ['External Orphans Pruned', (string) $report['orphans_pruned']],
                ['Legacy DB Codes Normalized', (string) $report['db_codes_normalized']],
                ['Embedded Media Scanned (FFprobe)', (string) $report['embedded_parents_scanned']],
                ['Embedded Media Repaired', (string) $report['embedded_parents_repaired']],
                ['Embedded Tracks Updated/Created', (string) $report['embedded_tracks_updated']],
                ['Embedded Tracks Pruned', (string) $report['embedded_tracks_pruned']],
                ['Missing Video Files Skipped', (string) $report['missing_video_files']],
            ]
        );

        if (! empty($report['details'])) {
            $sample = array_slice($report['details'], 0, 30);
            $this->line('');
            $this->info('Sample Findings (up to 30):');
            foreach ($sample as $detail) {
                $type = $detail['type'] ?? 'change';
                $label = $detail['media'] ?? $detail['file_path'] ?? ('#'.($detail['subtitle_id'] ?? '?'));
                $transition = isset($detail['from'], $detail['to'])
                    ? " [{$detail['from']} -> {$detail['to']}]"
                    : (isset($detail['to']) ? " [-> {$detail['to']}]" : '');
                $action = $detail['action'] ?? '';
                $this->line(" - [{$type}] {$label}{$transition} ({$action})");
            }
        }

        if ($dryRun && ($report['orphans_found'] > 0 || $report['db_codes_normalized'] > 0 || $report['embedded_tracks_updated'] > 0 || $report['embedded_tracks_pruned'] > 0)) {
            $this->comment('Re-run with --fix to apply these repairs to the database.');
        }

        return self::SUCCESS;
    }
}
