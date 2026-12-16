<?php

namespace App\Console\Commands;

use App\Services\Organizer\OrganizerLibraryAuditService;
use App\Support\LibraryPaths;
use Illuminate\Console\Command;

class AuditOrganizerLibraryCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'organizer:audit-library
        {--root= : Library root path (defaults to configured library root)}
        {--fix-split-series : Merge split series folders on disk and relink episode/subtitle DB paths}';

    /**
     * @var string
     */
    protected $description = 'Audit library for misclassified movie genre folders and already-split series year-range folders';

    public function handle(OrganizerLibraryAuditService $auditService): int
    {
        $rootOption = $this->option('root');
        $root = is_string($rootOption) && trim($rootOption) !== '' ? trim($rootOption) : LibraryPaths::root();
        if ($root === '') {
            $this->error('Library root directory could not be resolved. Pass --root=...');

            return self::FAILURE;
        }

        $report = $auditService->audit($root, false);
        $summary = $report['summary'];

        $this->info("Audited Library Root: {$report['library_root']}");
        $this->line(sprintf(
            'Movies scanned: %d | Misclassified genre folders: %d | Split series groups: %d',
            $summary['movies_scanned'],
            $summary['misclassified_movies_count'],
            $summary['split_series_count']
        ));

        if ($report['misclassified_movies'] !== []) {
            $this->newLine();
            $this->warn('Misclassified Movies:');
            $this->table(
                ['ID', 'Title', 'Current Folder Genre', 'Recommended', 'Source'],
                array_map(static fn (array $m): array => [
                    (string) $m['media_item_id'],
                    (string) $m['title'],
                    (string) $m['current_folder_genre'],
                    (string) $m['recommended_genre'],
                    (string) $m['source'],
                ], $report['misclassified_movies'])
            );
        }

        if ($report['split_series_folders'] !== []) {
            $this->newLine();
            $this->warn('Split Series Folders Detected:');
            $rows = [];
            foreach ($report['split_series_folders'] as $group) {
                $legacyNames = implode(', ', array_column($group['legacy_folders'], 'label'));
                $rows[] = [
                    (string) $group['base_title'],
                    $legacyNames,
                    (string) $group['target_label'],
                ];
            }
            $this->table(['Series', 'Legacy Folder(s)', 'Target Year-Range Folder'], $rows);

            if ((bool) $this->option('fix-split-series')) {
                $merged = $auditService->mergeSplitSeriesFolders($report['split_series_folders']);
                $this->info('Merged '.count($merged).' split series folder(s) and updated DB paths.');
            }
        }

        return self::SUCCESS;
    }
}
