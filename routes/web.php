<?php

declare(strict_types=1);

use App\Http\Controllers\ActivitySummaryController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\CollectionManagementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\DiskOrganizerController;
use App\Http\Controllers\DownloadManagerController;
use App\Http\Controllers\EpisodeTitleController;
use App\Http\Controllers\FixMatchCollectionController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MediaScoutController;
use App\Http\Controllers\MediaSegmentController;
use App\Http\Controllers\MetadataManagementController;
use App\Http\Controllers\ScannerController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeriesController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StreamController;
use App\Http\Controllers\SubtitleController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\WatchController;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IssueStreamAccessCookie;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

$statelessMiddleware = [
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    ValidateCsrfToken::class,
    PreventRequestForgery::class,
    HandleAppearance::class,
    HandleInertiaRequests::class,
    AddLinkHeadersForPreloadedAssets::class,
    IssueStreamAccessCookie::class,
];

/*
|--------------------------------------------------------------------------
| Public Authentication Routes (LAN Friendly PIN Profile Selector)
|--------------------------------------------------------------------------
*/
Route::get('/login', [AuthController::class, 'loginView'])->name('login');
Route::get('/api/auth/profiles', [AuthController::class, 'getProfiles'])->name('api.auth.profiles');
Route::post('/api/auth/verify-pin', [AuthController::class, 'verifyPin'])->name('api.auth.verify-pin');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/api/auth/me', [AuthController::class, 'me'])->name('api.auth.me');

/*
|--------------------------------------------------------------------------
| Stateless Cinema Video Streaming & Instant Search (Pure HTTP Range)
|--------------------------------------------------------------------------
*/
Route::withoutMiddleware($statelessMiddleware)->middleware('stream.access')->group(function (): void {
    Route::get('/api/search/instant', [SearchController::class, 'instantSearch'])->name('api.search.instant');
    Route::get('/stream/movie/{mediaItem}', [StreamController::class, 'streamMovie'])->name('stream.movie');
    Route::get('/stream/episode/{episode}', [StreamController::class, 'streamEpisode'])->name('stream.episode');
    Route::get('/api/stream/episode/{episode}', [StreamController::class, 'streamEpisode'])->name('api.stream.episode');
    Route::get('/stream/subtitles/{subtitle}', [StreamController::class, 'streamSubtitle'])->name('stream.subtitle');
    Route::get('/stream/subtitles/{subtitle}/ass', [StreamController::class, 'streamSubtitleAss'])->name('stream.subtitle.ass');
    Route::get('/stream/remux/movie/{mediaItem}', [StreamController::class, 'streamRemuxMovie'])->name('stream.remux.movie');
    Route::get('/stream/remux/episode/{episode}', [StreamController::class, 'streamRemuxEpisode'])->name('stream.remux.episode');
    Route::get('/stream/mse/movie/{mediaItem}', [StreamController::class, 'streamMseMovie'])->name('stream.mse.movie');
    Route::get('/stream/mse/episode/{episode}', [StreamController::class, 'streamMseEpisode'])->name('stream.mse.episode');
    Route::get('/stream/preview/movie/{mediaItem}', [StreamController::class, 'previewMovie'])->name('stream.preview.movie');
    Route::get('/stream/preview/movie/{mediaItem}/sprite.json', [StreamController::class, 'previewMovieSpriteManifest'])->name('stream.preview.movie.sprite-manifest');
    Route::get('/stream/preview/movie/{mediaItem}/sprite', [StreamController::class, 'previewMovieSpriteImage'])->name('stream.preview.movie.sprite');
    Route::get('/stream/preview/episode/{episode}', [StreamController::class, 'previewEpisode'])->name('stream.preview.episode');
    Route::get('/stream/preview/episode/{episode}/sprite.json', [StreamController::class, 'previewEpisodeSpriteManifest'])->name('stream.preview.episode.sprite-manifest');
    Route::get('/stream/preview/episode/{episode}/sprite', [StreamController::class, 'previewEpisodeSpriteImage'])->name('stream.preview.episode.sprite');
});

/*
|--------------------------------------------------------------------------
| Core Cinema & Streaming Routes (Accessible by All Authenticated Profiles)
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function (): void {
    // 1. Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // 2. Movies Catalog & Details
    Route::get('/movies', [MediaController::class, 'index'])->name('movies.index');
    Route::get('/movies/{mediaItem}', [MediaController::class, 'show'])->name('movies.show');
    Route::get('/movie/{mediaItem}', [MediaController::class, 'show'])->name('movies.show.slug');
    Route::post('/movies/{mediaItem}/favorite', [MediaController::class, 'toggleFavorite'])->name('movies.favorite');

    // Full-screen player pages (refresh resumes, Back closes, shareable on the LAN)
    Route::get('/watch/movie/{mediaItem}', [WatchController::class, 'movie'])->name('watch.movie');
    Route::get('/watch/episode/{episode}', [WatchController::class, 'episode'])->name('watch.episode');
    Route::get('/api/vibes', [MediaController::class, 'getVibes'])->name('api.vibes');
    Route::get('/api/person/{person}', [MediaController::class, 'getCastExplorer'])->name('api.person');

    // 3. Movie Collections
    Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
    Route::get('/collections/{slug}', [CollectionController::class, 'show'])->name('collections.show');

    // 4. TV Series Catalog & Deep Links
    Route::get('/series', [SeriesController::class, 'index'])->name('series.index');
    Route::get('/series/{series}', [SeriesController::class, 'show'])->name('series.show');
    Route::get('/series/{series}/season/{seasonNumber}', [SeriesController::class, 'showSeason'])->name('series.season.show');
    Route::get('/series/{series}/season/{seasonNumber}/episode/{episodeNumber}', [SeriesController::class, 'showEpisode'])->name('series.episode.show');
    Route::get('/series/{series}/s/{seasonNumber}/e/{episodeNumber}', [SeriesController::class, 'showEpisode'])->name('series.episode.short');
    Route::post('/series/{series}/favorite', [SeriesController::class, 'toggleFavorite'])->name('series.favorite');

    // 5. In-Player Media Progress & Stream State
    Route::post('/api/playback/progress', [StreamController::class, 'saveProgress'])->name('api.playback.progress');
    Route::post('/api/watch-history/progress', [StreamController::class, 'saveProgress']);
    Route::get('/api/stream/playlist', [StreamController::class, 'getPlaylist'])->name('api.stream.playlist');
    Route::get('/api/media/duration', [StreamController::class, 'getMediaDuration'])->name('api.media.duration');
    Route::get('/api/media/seek-keyframe', [StreamController::class, 'getSeekKeyframe'])->name('api.media.seek-keyframe');

    // 6. Watch History Hub (Scoped to Active Profile)
    Route::get('/watch-history', [StreamController::class, 'watchHistoryPage'])->name('watch-history.index');
    Route::get('/api/watch-history', [StreamController::class, 'getWatchHistory'])->name('api.watch-history.index');
    Route::delete('/api/watch-history/{id}', [StreamController::class, 'deleteWatchHistory'])->name('api.watch-history.delete');
    Route::delete('/api/watch-history', [StreamController::class, 'clearWatchHistory'])->name('api.watch-history.clear');
    Route::post('/api/watch-history/clear-all', [StreamController::class, 'clearWatchHistory']);

    // 7. Player In-Stream Subtitle Search, Download & Arabic Generation
    Route::get('/api/subtitles/search', [SubtitleController::class, 'search'])->name('api.subtitles.search');
    Route::post('/api/subtitles/download', [SubtitleController::class, 'downloadForMedia'])->name('api.subtitles.download');
    Route::post('/api/subtitles/generate-arabic', [SubtitleController::class, 'generateArabic'])->name('api.subtitles.generate-arabic');
    Route::post('/api/subtitles/translate-arabic', [SubtitleController::class, 'generateArabic'])->name('api.subtitles.translate-arabic');
    Route::get('/api/subtitles/for-media', [SubtitleController::class, 'forMedia'])->name('api.subtitles.for-media');
    Route::get('/api/subtitles/list', [SubtitleController::class, 'forMedia'])->name('api.subtitles.list');
});

/*
|--------------------------------------------------------------------------
| Server Management Studio & Administrator Protected Hub
|--------------------------------------------------------------------------
| Completely hidden and inaccessible to regular viewer profiles.
*/
Route::middleware(['auth', 'admin', 'jobs.worker'])->group(function (): void {
    Route::get('/api/activity/summary', ActivitySummaryController::class)->name('api.activity.summary');

    // 1. User Management Studio
    Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
    Route::get('/api/users', [UserManagementController::class, 'index'])->name('api.users.index');
    Route::post('/api/users', [UserManagementController::class, 'store'])->name('api.users.store');
    Route::put('/api/users/{user}', [UserManagementController::class, 'update'])->name('api.users.update');
    Route::post('/api/users/{user}/reset-pin', [UserManagementController::class, 'resetPin'])->name('api.users.reset-pin');
    Route::delete('/api/users/{user}', [UserManagementController::class, 'destroy'])->name('api.users.destroy');

    // 2. Virtual Media Scanner & Job Center
    Route::get('/scanner', [ScannerController::class, 'index'])->name('scanner.index');
    Route::post('/api/scanner/directories', [ScannerController::class, 'addDirectory'])->name('api.scanner.directories.add');
    Route::delete('/api/scanner/directories/{index?}', [ScannerController::class, 'removeDirectory'])->name('api.scanner.directories.remove');
    Route::post('/api/scanner/start', [ScannerController::class, 'startScan'])->name('api.scanner.start');
    Route::post('/api/scanner/rescan-fresh', [ScannerController::class, 'rescanFresh'])->name('api.scanner.rescan-fresh');
    Route::post('/api/scanner/scan-folder', [ScannerController::class, 'scanFolder'])->name('api.scanner.scan-folder');
    Route::post('/api/scanner/process-batch', [ScannerController::class, 'processBatch'])->name('api.scanner.process-batch');
    Route::post('/api/scanner/pause', [ScannerController::class, 'pauseScan'])->name('api.scanner.pause');
    Route::post('/api/scanner/resume', [ScannerController::class, 'resumeScan'])->name('api.scanner.resume');
    Route::post('/api/scanner/cancel', [ScannerController::class, 'cancelScan'])->name('api.scanner.cancel');
    Route::get('/api/scanner/status', [ScannerController::class, 'getStatus'])->name('api.scanner.status');
    Route::post('/api/library/enrich-missing', [ScannerController::class, 'enrichMissing'])->name('api.library.enrich-missing');
    Route::post('/api/library/clear-demo', [ScannerController::class, 'clearDemoCatalog'])->name('api.library.clear-demo');
    Route::post('/api/scanner/clear-catalog', [ScannerController::class, 'clearDemoCatalog'])->name('api.scanner.clear-catalog');
    Route::delete('/api/media/{id}', [ScannerController::class, 'deleteSingleMedia'])->name('api.media.delete');

    // 3. Physical Disk Organizer Studio
    Route::get('/organizer', [DiskOrganizerController::class, 'index'])->name('organizer.index');
    Route::get('/api/organizer/load-virtual', [DiskOrganizerController::class, 'loadFromVirtualLibrary'])->name('api.organizer.load-virtual');
    Route::post('/api/organizer/scan', [DiskOrganizerController::class, 'scan'])->name('api.organizer.scan');
    Route::get('/api/organizer/browse-directory', [DiskOrganizerController::class, 'browseDirectory'])->name('api.organizer.browse-directory');
    Route::post('/api/organizer/plan/start', [DiskOrganizerController::class, 'startPlan'])->name('api.organizer.plan.start');
    Route::post('/api/organizer/plan/init', [DiskOrganizerController::class, 'startPlan'])->name('api.organizer.plan.init');
    Route::post('/api/organizer/plan/process-batch', [DiskOrganizerController::class, 'processPlanBatch'])->name('api.organizer.plan.process-batch');
    Route::post('/api/organizer/plan/batch', [DiskOrganizerController::class, 'processPlanBatch'])->name('api.organizer.plan.batch');
    Route::get('/api/organizer/plan/status', [DiskOrganizerController::class, 'getPlanStatus'])->name('api.organizer.plan.status');
    Route::post('/api/organizer/plan/pause', [DiskOrganizerController::class, 'pausePlan'])->name('api.organizer.plan.pause');
    Route::post('/api/organizer/plan/resume', [DiskOrganizerController::class, 'resumePlan'])->name('api.organizer.plan.resume');
    Route::post('/api/organizer/plan/cancel', [DiskOrganizerController::class, 'cancelPlan'])->name('api.organizer.plan.cancel');
    Route::post('/api/organizer/dry-run', [DiskOrganizerController::class, 'dryRun'])->name('api.organizer.dry-run');
    Route::post('/api/organizer/execute', [DiskOrganizerController::class, 'execute'])->name('api.organizer.execute');
    Route::post('/api/organizer/execute/init', [DiskOrganizerController::class, 'initExecution'])->name('api.organizer.execute-init');
    Route::post('/api/organizer/execute/batch', [DiskOrganizerController::class, 'processBatch'])->name('api.organizer.execute-batch');
    Route::get('/api/organizer/execute/status', [DiskOrganizerController::class, 'getExecutionStatus'])->name('api.organizer.execute-status');
    Route::post('/api/organizer/execute/pause', [DiskOrganizerController::class, 'pauseExecution'])->name('api.organizer.execute-pause');
    Route::post('/api/organizer/execute/resume', [DiskOrganizerController::class, 'resumeExecution'])->name('api.organizer.execute-resume');
    Route::post('/api/organizer/execute/cancel', [DiskOrganizerController::class, 'cancelExecution'])->name('api.organizer.execute-cancel');
    Route::post('/api/organizer/execute/scan-organized', [DiskOrganizerController::class, 'scanOrganized'])->name('api.organizer.execute-scan-organized');
    Route::get('/api/organizer/watcher', [DiskOrganizerController::class, 'getWatcherStatus'])->name('api.organizer.watcher.status');
    Route::post('/api/organizer/watcher/toggle', [DiskOrganizerController::class, 'toggleWatcher'])->name('api.organizer.watcher.toggle');
    Route::post('/api/organizer/watcher/folder', [DiskOrganizerController::class, 'updateWatchedFolders'])->name('api.organizer.watcher.folder');
    Route::post('/api/organizer/watcher/run-now', [DiskOrganizerController::class, 'runWatcherNow'])->name('api.organizer.watcher.run-now');
    Route::get('/api/organizer/offline-catalog/status', [DiskOrganizerController::class, 'getOfflineCatalogStatus'])->name('api.organizer.offline-catalog.status');
    Route::post('/api/organizer/offline-catalog/sync', [DiskOrganizerController::class, 'syncOfflineCatalog'])->name('api.organizer.offline-catalog.sync');
    Route::get('/api/organizer/history', [DiskOrganizerController::class, 'getExecutionHistory'])->name('api.organizer.history');
    Route::post('/api/organizer/runs/{runId}/undo', [DiskOrganizerController::class, 'undoExecutionRun'])->name('api.organizer.runs.undo');
    Route::get('/api/organizer/audit-library', [DiskOrganizerController::class, 'auditLibrary'])->name('api.organizer.audit-library');
    Route::post('/api/organizer/audit-library/merge-series', [DiskOrganizerController::class, 'mergeSplitSeries'])->name('api.organizer.audit-library.merge-series');
    Route::get('/api/organizer/identify', [DiskOrganizerController::class, 'identifyMedia'])->name('api.organizer.identify');
    Route::post('/api/organizer/offline-catalog/pin', [DiskOrganizerController::class, 'pinCatalogMatch'])->name('api.organizer.offline-catalog.pin');
    Route::get('/api/organizer/preferences', [DiskOrganizerController::class, 'getClassificationPreferences'])->name('api.organizer.preferences.get');
    Route::post('/api/organizer/preferences', [DiskOrganizerController::class, 'updateClassificationPreferences'])->name('api.organizer.preferences.update');

    // 4. Metadata Studio & Match Corrections
    Route::get('/metadata', [MetadataManagementController::class, 'index'])->name('metadata.index');
    Route::post('/api/metadata/batch-enrich', [MetadataManagementController::class, 'batchEnrich'])->name('api.metadata.batch-enrich');
    Route::post('/api/metadata/lookup-id', [MetadataManagementController::class, 'lookupId'])->name('api.metadata.lookup-id');
    Route::post('/api/metadata/{type}/{id}/reparse', [MetadataManagementController::class, 'reparseItem'])->name('api.metadata.reparse');
    Route::post('/api/metadata/{type}/{id}/convert-type', [MetadataManagementController::class, 'convertType'])->name('api.metadata.convert-type');
    Route::post('/api/metadata/{type}/{id}/rename-file', [MetadataManagementController::class, 'renameFile'])->name('api.metadata.rename-file');
    Route::post('/api/metadata/{type}/{id}/verify-file', [MetadataManagementController::class, 'verifyFile'])->name('api.metadata.verify-file');
    Route::post('/api/metadata/{type}/{id}/relocate-file', [MetadataManagementController::class, 'relocateFile'])->name('api.metadata.relocate-file');
    Route::get('/api/collections/list', [MetadataManagementController::class, 'listCollections'])->name('api.collections.list');
    Route::post('/api/metadata/movie/{id}/collection', [MetadataManagementController::class, 'updateMovieCollection'])->name('api.metadata.movie.collection');
    Route::delete('/api/metadata/{type}/{id}', [MetadataManagementController::class, 'deleteItem'])->name('api.metadata.delete-item');
    Route::get('/api/media/search-metadata', [MediaController::class, 'searchMetadata'])->name('api.media.search-metadata');
    Route::post('/api/media/{mediaItem}/fix-match', [MediaController::class, 'fixMatch'])->name('api.media.fix-match');
    Route::post('/api/media/{mediaItem}/update-metadata', [MediaController::class, 'updateMetadata'])->name('api.media.update-metadata');
    Route::get('/api/fix-match/collections', [FixMatchCollectionController::class, 'getCollections'])->name('api.fix-match.collections');
    Route::post('/api/fix-match/collection', [FixMatchCollectionController::class, 'updateCollection'])->name('api.fix-match.update-collection');
    Route::get('/api/series/search-metadata', [SeriesController::class, 'searchMetadata'])->name('api.series.search-metadata');
    Route::post('/api/series/{series}/fix-match', [SeriesController::class, 'fixMatch'])->name('api.series.fix-match');
    Route::post('/api/series/{series}/update-metadata', [SeriesController::class, 'updateMetadata'])->name('api.series.update-metadata');
    Route::get('/api/series/{series}/episode-titles', [EpisodeTitleController::class, 'index'])->name('api.series.episode-titles');
    Route::put('/api/series/{series}/episode-title-language', [EpisodeTitleController::class, 'updateSeriesLanguage'])->name('api.series.episode-title-language');
    Route::put('/api/seasons/{season}/episode-title-language', [EpisodeTitleController::class, 'updateSeasonLanguage'])->name('api.seasons.episode-title-language');
    Route::put('/api/episodes/{episode}/titles', [EpisodeTitleController::class, 'updateTitles'])->name('api.episodes.titles');
    Route::post('/api/series/{series}/detect-segments', [MediaSegmentController::class, 'detect'])->name('api.series.detect-segments');
    Route::post('/api/segments/detect-all', [MediaSegmentController::class, 'detectAll'])->name('api.segments.detect-all');
    Route::post('/api/segments/detect-all/stop', [MediaSegmentController::class, 'stopAll'])->name('api.segments.detect-all.stop');
    Route::get('/api/segments/seasons', [MediaSegmentController::class, 'seasons'])->name('api.segments.seasons');
    Route::get('/intro-credits', [MediaSegmentController::class, 'index'])->name('segments.index');
    Route::get('/api/segments/detect-all/status', [MediaSegmentController::class, 'status'])->name('api.segments.detect-all.status');
    Route::put('/api/episodes/{episode}/segments/{type}', [MediaSegmentController::class, 'update'])->whereIn('type', ['intro', 'credits'])->name('api.episodes.segments.update');
    Route::delete('/api/episodes/{episode}/segments/{type}', [MediaSegmentController::class, 'destroy'])->whereIn('type', ['intro', 'credits'])->name('api.episodes.segments.destroy');
    Route::get('/api/collections/management/overview', [CollectionManagementController::class, 'overview'])->name('api.collections.management.overview');
    Route::post('/api/collections/management/sync-tmdb', [CollectionManagementController::class, 'syncTmdb'])->name('api.collections.management.sync-tmdb');
    Route::post('/api/collections/management/detach-movie', [CollectionManagementController::class, 'detachMovie'])->name('api.collections.management.detach-movie');
    Route::post('/api/collections/management/assign-movie', [CollectionManagementController::class, 'assignMovie'])->name('api.collections.management.assign-movie');
    Route::post('/api/collections/management/update-collection', [CollectionManagementController::class, 'updateCollection'])->name('api.collections.management.update-collection');
    Route::get('/api/collections/management/search-movies', [CollectionManagementController::class, 'searchMovies'])->name('api.collections.management.search-movies');

    // 5. Media Scout (Admin Only)
    Route::get('/scout', [MediaScoutController::class, 'index'])->name('scout.index');
    Route::get('/api/scout/gaps', [MediaScoutController::class, 'getGaps'])->name('api.scout.gaps');
    Route::get('/api/scout/upgrades', [MediaScoutController::class, 'getUpgrades'])->name('api.scout.upgrades');
    Route::post('/api/scout/refresh', [MediaScoutController::class, 'refresh'])->name('api.scout.refresh');
    Route::get('/api/scout/torrents', [MediaScoutController::class, 'getTorrents'])->name('api.scout.torrents');
    Route::get('/api/scout/discover/search', [MediaScoutController::class, 'discoverSearch'])->name('api.scout.discover.search');
    Route::get('/api/scout/discover/series-details', [MediaScoutController::class, 'discoverSeriesDetails'])->name('api.scout.discover.series-details');
    Route::post('/api/scout/download', [MediaScoutController::class, 'download'])->name('api.scout.download');
    Route::post('/api/scout/organize-and-scan', [MediaScoutController::class, 'organizeAndScan'])->name('api.scout.organize-and-scan');

    // 6. Real Downloader & Torrent Ingestion Center (Admin Only)
    Route::get('/downloads', [DownloadManagerController::class, 'index'])->name('downloads.index');
    Route::get('/api/downloads/list', [DownloadManagerController::class, 'list'])->name('api.downloads.list');
    Route::get('/api/downloads/daemon/status', [DownloadManagerController::class, 'daemonStatus'])->name('api.downloads.daemon.status');
    Route::post('/api/downloads/daemon/stop', [DownloadManagerController::class, 'stopDaemon'])->name('api.downloads.daemon.stop');
    Route::post('/api/downloads', [DownloadManagerController::class, 'store'])->name('api.downloads.store');
    Route::post('/api/downloads/inspect', [DownloadManagerController::class, 'inspect'])->name('api.downloads.inspect');
    Route::get('/api/downloads/settings', [DownloadManagerController::class, 'getSettings'])->name('api.downloads.settings');
    Route::post('/api/downloads/settings', [DownloadManagerController::class, 'saveSettings'])->name('api.downloads.settings.save');
    Route::post('/api/downloads/process-batch', [DownloadManagerController::class, 'processBatch'])->name('api.downloads.process-batch');
    Route::post('/api/downloads/{id}/pause', [DownloadManagerController::class, 'pause'])->name('api.downloads.pause');
    Route::post('/api/downloads/{id}/stop', [DownloadManagerController::class, 'stop'])->name('api.downloads.stop');
    Route::post('/api/downloads/{id}/resume', [DownloadManagerController::class, 'resume'])->name('api.downloads.resume');
    Route::post('/api/downloads/{id}/retry', [DownloadManagerController::class, 'retry'])->name('api.downloads.retry');
    Route::post('/api/downloads/{id}/organize', [DownloadManagerController::class, 'organize'])->name('api.downloads.organize');
    Route::delete('/api/downloads/{id}', [DownloadManagerController::class, 'destroy'])->name('api.downloads.destroy');

    // 7. Subtitles Server Hub Diagnostics
    Route::get('/subtitles', [SubtitleController::class, 'index'])->name('subtitles.index');
    Route::post('/api/subtitles/verify-engine', [SubtitleController::class, 'verifyEngine'])->name('api.subtitles.verify-engine');
    Route::post('/api/subtitles/check', [SubtitleController::class, 'checkHealth'])->name('api.subtitles.check');
    Route::post('/api/subtitles/health-check/start', [SubtitleController::class, 'startHealthJob'])->name('api.subtitles.health-start');
    Route::post('/api/subtitles/health-check/batch', [SubtitleController::class, 'processHealthBatch'])->name('api.subtitles.health-batch');
    Route::get('/api/subtitles/health-check/status', [SubtitleController::class, 'getHealthJobStatus'])->name('api.subtitles.health-status');
    Route::post('/api/subtitles/health-check/pause', [SubtitleController::class, 'pauseHealthJob'])->name('api.subtitles.health-pause');
    Route::post('/api/subtitles/health-check/resume', [SubtitleController::class, 'resumeHealthJob'])->name('api.subtitles.health-resume');
    Route::post('/api/subtitles/health-check/cancel', [SubtitleController::class, 'cancelHealthJob'])->name('api.subtitles.health-cancel');
    Route::get('/api/subtitles/stats', [SubtitleController::class, 'stats'])->name('api.subtitles.stats');
    Route::get('/api/subtitles/library', [SubtitleController::class, 'library'])->name('api.subtitles.library');
    Route::get('/api/subtitles/series/{series}', [SubtitleController::class, 'seriesDetails'])->whereNumber('series')->name('api.subtitles.series');
    Route::post('/api/subtitles/upload', [SubtitleController::class, 'upload'])->name('api.subtitles.upload');
    Route::post('/api/subtitles/reprobe-embedded', [SubtitleController::class, 'reprobeEmbedded'])->name('api.subtitles.reprobe-embedded');
    Route::post('/api/subtitles/auto-sync', [SubtitleController::class, 'autoSync'])->name('api.subtitles.auto-sync');
    Route::post('/api/subtitles/batch-acquire/start', [SubtitleController::class, 'batchAcquireStart'])->name('api.subtitles.batch-acquire-start');
    Route::post('/api/subtitles/batch-acquire/batch', [SubtitleController::class, 'batchAcquireProcess'])->name('api.subtitles.batch-acquire-batch');
    Route::get('/api/subtitles/batch-acquire/status', [SubtitleController::class, 'batchAcquireStatus'])->name('api.subtitles.batch-acquire-status');
    Route::post('/api/subtitles/batch-acquire/cancel', [SubtitleController::class, 'batchAcquireCancel'])->name('api.subtitles.batch-acquire-cancel');
    Route::get('/api/subtitles/{subtitle}/preview', [SubtitleController::class, 'preview'])->whereNumber('subtitle')->name('api.subtitles.preview');
    Route::patch('/api/subtitles/{subtitle}', [SubtitleController::class, 'update'])->whereNumber('subtitle')->name('api.subtitles.update');
    Route::delete('/api/subtitles/{subtitle}', [SubtitleController::class, 'destroy'])->whereNumber('subtitle')->name('api.subtitles.destroy');
    Route::post('/api/subtitles/{subtitle}/shift', [SubtitleController::class, 'autoSync'])->whereNumber('subtitle')->name('api.subtitles.shift');
    Route::post('/api/subtitles/{subtitle}/extract', [SubtitleController::class, 'extractEmbedded'])->whereNumber('subtitle')->name('api.subtitles.extract');

    // 8. Storage Analytics
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');

    // 9. Documentation
    Route::inertia('/docs', 'Docs/Index')->name('docs.index');

    // 10. System Settings & API Providers
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/api/settings', [SettingsController::class, 'update'])->name('api.settings.update');
    Route::post('/api/settings/test-provider', [SettingsController::class, 'testProvider'])->name('api.settings.test-provider');
    Route::get('/api/settings/media-cache-stats', [SettingsController::class, 'getMediaCacheStats'])->name('api.settings.media-cache-stats');
    Route::post('/api/settings/clear-media-cache', [SettingsController::class, 'clearMediaCache'])->name('api.settings.clear-media-cache');
    Route::post('/api/settings/optimize-storage', [SettingsController::class, 'optimizeStorage'])->name('api.settings.optimize-storage');

    // 11. Database Backup & Disaster Recovery
    Route::get('/api/database/backups', [DatabaseBackupController::class, 'listBackups'])->name('api.database.backups.list');
    Route::post('/api/database/backups/create', [DatabaseBackupController::class, 'createBackup'])->name('api.database.backups.create');
    Route::get('/api/database/backup/export', [DatabaseBackupController::class, 'exportJson'])->name('api.database.backup.export');
    Route::get('/api/database/backups/download/{filename}', [DatabaseBackupController::class, 'downloadLocal'])->name('api.database.backups.download');
    Route::delete('/api/database/backups/{filename}', [DatabaseBackupController::class, 'deleteLocal'])->name('api.database.backups.delete');
    Route::post('/api/database/restore/upload', [DatabaseBackupController::class, 'restoreUpload'])->name('api.database.restore.upload');
    Route::post('/api/database/restore/local', [DatabaseBackupController::class, 'restoreLocal'])->name('api.database.restore.local');
    Route::get('/api/library/backup', [DatabaseBackupController::class, 'exportJson'])->name('api.library.backup');
    Route::post('/api/library/restore', [DatabaseBackupController::class, 'restoreUpload'])->name('api.library.restore');
});
