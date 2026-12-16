# Embedded Subtitle Playback & Lightweight High-Performance Runtime Plan

**Status:** Completed (Phases 1, 2 & 3 Verified & Pushed)  
**Scope:** Forensic root-cause analysis & 3-phase remediation plan for:

1. Embedded subtitles failing to display during playback (investigated live on _Bad Day (2026)_).
2. High Laravel Herd / Node / SQLite / background-FFmpeg resource consumption, plus an ultra-lightweight native Windows runtime upgrade.

---

## 1. Executive Summary

A live forensic audit on the workspace database (`database/database.sqlite`), media drive (`H:`), Herd PHP 8.5 configuration, application logs, and running Windows processes uncovered exact, reproducible root causes for both issues:

1. **Why _Bad Day_’s embedded Arabic subtitle didn’t show:** _Bad Day_ (`1.94 GB` MKV, `37` embedded `subrip` subtitle streams) requires **`38.66s`** for FFmpeg to read the entire container and extract track `0:s:2` on HDD `H:`. Herd’s `php.ini` enforces **`max_execution_time = 30`** (wall-clock seconds on Windows, including `proc_open` pipe waits), and `StreamController::streamSubtitle()` never calls `@set_time_limit(0)`. PHP fatally aborts at 30s with an HTTP 500 error (confirmed verbatim in `storage/logs/laravel.log`). Meanwhile, `useCinemaSubtitles.ts` never checks `res.ok`, so it silently parses the HTML 500 error page into `0` cues with no error feedback.
2. **Why the environment consumes excessive resources:** Every library scan unconditionally triggers background `media:generate-seek-previews` and `media:detect-segments --all` jobs (`storage/app/seek-previews` has accumulated **`4,534` folders / ~`1.77M` JPEGs / ~`4.4 GB`**, hammering NTFS and Windows Defender). On top of that, `.env` stores `cache`, `sessions`, and `queue` inside `database/database.sqlite`, bloating it to **`186.9 MB`** (**`81.5%` / `152.4 MB` dead freelist pages**, **`21.24 MB` cache table** vs. only **`~6.2 MB`** of actual catalog data), `storage/logs/laravel.log` has grown to **`195.5 MB`**, `AppLayout.vue` fans out 4 status requests on every boot, and Herd + Nginx + `php-cgi` + `24` `node.exe` processes (`1.91 GB` RAM observed) carry heavy dev overhead for daily media streaming.

---

## 2. Part 1 — Forensic Audit: Embedded Arabic Subtitles Not Showing on _Bad Day_

### 2.1 Verified Live Evidence

- **Database Record (`media_items.id = 1475`)**:
    - Path: `H:/Entertainment/Movies/Comedy/Bad Day (2026)/Bad Day (2026) [1080p].mkv` (`1.94 GB`, `HEVC / H.265`, `Dolby Digital Plus`, `6173s`).
    - Subtitles: `37` embedded `subrip` tracks (`subtitles.id = 65980..66016`); Arabic track is `id = 65982` (`file_path = embedded:2:H:/...`, `language = ar`, `is_default = 1`).
- **`ffprobe` Stream Verification**:
    - `37` subtitle streams confirmed. Stream `0:s:2` (`global_idx = 4`, `codec = subrip`, `language = ara`) matches DB track `65982`.
- **Cold-Cache FFmpeg Benchmarks on Drive `H:`**:
    - _Bad Day_ (`1.94 GB`, `0:s:2`, full scan): **`38.66s`** -> produced `154,002` bytes of valid Arabic WebVTT (`SubtitleStreamService::streamSubtitle(65982)` succeeded via CLI `max_execution_time = 0` returning `161,625` bytes).
    - _Whalefall_ (`1.40 GB`, `0:s:0`, full scan without `-vn -an -dn`): **`24.50s`**.
    - _You Can See Everything_ (`2.16 GB`, `0:s:0`, full scan even with `-vn -an -dn`): **`36.79s`**.
    - _How to Rob a Bank_ (`2.18 GB`, `0:s:3`, cold 5-minute window `-t 300 -vn -an -dn`): **`2.05s`** (**~18× faster**).
    - _Bad Day_ (`1.94 GB`, mid-movie 5-minute seek window `-ss 1800 -t 300 -copyts -vn -an -dn`): **`0.83s`** (`97,645` bytes).
- **Exact Crash Proof in `storage/logs/laravel.log`**:
    - Multiple entries including `[2026-12-16 20:59:18] local.ERROR: Maximum execution time of 30 seconds exceeded ... at vendor/symfony/process/Pipes/WindowsPipes.php:142` (also seen on `2026-12-16 20:28:44`, `2026-12-14 21:11:45`, `2026-12-11 22:26:07`).

#### 2.1.1 Git History Audit: Did Recent Subtitle Changes Break Subtitle Sync/Playback?

A direct `git log` and `git show` diff inspection across `b79a4d5`, `e976871`, `48135cd`, and `3b75765` confirms:

- **No regression to seek alignment or subtitle sync was introduced.** `app/Services/Streaming/SubtitleStreamService.php` has **not** been modified since Dec 2 (`48135cd`), and the playback/seek synchronization pipeline in `useCinemaPlayback.ts` and `useCinemaSubtitles.ts` (`resolveStreamStart`, `remuxStartOffset`, `onTimeUpdateCallback`, `updateActiveCue`, `subtitleDelay`) was completely untouched.
- Recent commits only unified language metadata via `SubtitleLanguageRegistry`, fixed scanner/sync language misclassification (`b79a4d5`), grouped non-primary languages in `CinemaSubtitlesModal.vue`, and added the admin "Save delay to file" action (`e976871`).
- **Why subtitles worked previously yet failed on _Bad Day_:** External `.srt` files load in `<0.1s`, and smaller MKVs (`<~1.5 GB`) extract in `<25s` (staying under Herd's 30s `max_execution_time`). _Bad Day (2026)_ is a `1.94 GB` MKV with `37` embedded tracks and no external `.ar.srt`; full extraction took **`38.66s`**, exposing the latent missing `@set_time_limit(0)` bug present since commit `3b75765`.
- **Strict Sync-Preservation Guarantee (Phase 1):**
    - Phase 1 will **NOT** alter keyframe seeking, `resolveStreamStart`, `remuxStartOffset`, `onTimeUpdateCallback`, or subtitle delay math.
    - Both windowed fast-start (`-copyts`) and full extraction keep exact absolute container timestamps (`00:00:19.291 --> 00:00:20.208`). Seeking forward or backward outside an active 7-minute window before background extraction finishes seamlessly fetches a window centered on the new seek time (or swaps immediately to the completed full cache), keeping every forward/backward seek locked to video and audio sync.

### 2.2 Five Root Causes Identified

1. **PHP 30s Wall-Clock Timeout Kills Subtitle Extraction (`php.ini` / Controllers)**
    - Herd’s `C:/Users/hasan/.config/herd/bin/php85/php.ini` enforces `max_execution_time = 30`. On Windows, `max_execution_time` counts real wall-clock time including `proc_open` pipe reads.
    - `StreamController::streamSubtitle()` (`app/Http/Controllers/StreamController.php:106-113`), `streamSubtitleAss()` (`L118-125`), `SubtitleController::preview()` (`app/Http/Controllers/SubtitleController.php:471-523`), and `extractEmbedded()` (`L664-734`) never call `@set_time_limit(0)` (unlike video streaming methods in `StreamController`). Any MKV larger than ~1.7 GB on HDD `H:` times out and returns HTTP 500.
2. **Silent Frontend Failure, Missing Cancellation & Overlapping Cue Loss (`useCinemaSubtitles.ts` / `CinemaPlayer.vue`)**
    - `loadSubtitleTrack()` (`resources/js/composables/player/useCinemaSubtitles.ts:258-261`) calls `fetch('/stream/subtitles/${subId}')` and `res.text()` without checking `if (!res.ok)`. When the server returns HTTP 500, `parseWebVTTContent()` parses the HTML error page into `0` cues with no error toast, no retry, and no UI spinner (`isFetchingSubtitle` is not displayed in `CinemaPlayer.vue`).
    - There is no `AbortController` or request sequence token if the user switches tracks while a slow extraction is in flight.
    - `updateActiveCue()` (`L201`) uses `parsedCues.value.find(...)` rather than `.filter(...)`, hiding simultaneous cues (e.g., on-screen text + spoken dialogue).
3. **Blocking Full-Disk Single-Track Extraction Without Single-Flight Lock (`EmbeddedSubtitleDetectorService.php`)**
    - `extractViaFfmpeg()` (`app/Services/Subtitles/EmbeddedSubtitleDetectorService.php:275-286`) and `extractToAss()` (`L244-273`) omit `-vn -an -dn`, perform a blocking full-file read inside the HTTP request, have no per-video `Cache::lock` (parallel requests thrash the HDD), and only extract a single track per 2 GB disk pass.
4. **8-Byte Empty Cache Poisoning & Unhandled Bitmap Subtitle Codecs**
    - Library codec audit across all `subtitles` where `is_embedded = 1`: `subrip` (`5,948`), `srt` (`129`), `hdmv_pgs_subtitle` (`45`), `ass` (`32`), `dvd_subtitle` (`25`), `mov_text` (`4`), `sub` (`1`) — **70 embedded bitmap tracks (`PGS` / `DVD VobSub`)** exist in the library.
    - FFmpeg cannot transcode image-based PGS/DVD subtitles to WebVTT. When `extractViaFfmpeg()` fails, `extractToWebVtt()` (`L179-189`) falls back to `extractMatroskaBlocksToVtt()`, which returns `"WEBVTT\n\n"` (8 bytes). Because `"WEBVTT\n\n"` is non-empty, it bypasses `if (empty($vtt))` and caches an **8-byte empty `.vtt` file** on disk (confirmed live in `storage/app/subtitles/cache/`: `63f88cbb...vtt` and `8dfeebec...vtt`, both 8 bytes).
    - `findBestSubtitle()` in `useCinemaSubtitles.ts` can also auto-select bitmap tracks that will never render as text.
5. **No-Cache Headers on Already-Extracted Tracks (`SubtitleStreamService.php`)**
    - `SubtitleStreamService::streamSubtitle()` (`app/Services/Streaming/SubtitleStreamService.php:48, 75, 92`) sends `Cache-Control: no-cache, no-store, must-revalidate` even when serving already-cached `.vtt` files, forcing unnecessary re-fetches.

---

## 3. Part 2 — Forensic Audit: Laravel Herd & Application Resource Consumption

### 3.1 Verified Live Findings

1. **Unbounded Automatic Seek-Preview & Segment Spawning (`VirtualLibraryScannerService.php`)**
    - `startSeekPreviewGeneration()` (`app/Services/Scanner/VirtualLibraryScannerService.php:227-233`) automatically spawns both `php artisan media:generate-seek-previews` and `php artisan media:detect-segments --all` in the background after every scan.
    - Live footprint in `storage/app/seek-previews/`: **`4,534` directories**. Across a 10-directory sample (`avg 390 JPEGs / 989 KB` per folder), the total estimated footprint is **~`1,768,260` files (~`4.38 GB`)**, generating intense NTFS metadata churn and Windows Defender (`MsMpEng.exe`, `428 MB` RAM) real-time scanning load.
2. **Severe SQLite Fragmentation, Expired Cache Pile-Up & Index Gaps (`database/database.sqlite` & `.env`)**
    - **Database Bloat:** Total size is **`186.9 MB`** (`WAL` mode). `PRAGMA page_count = 47,847`, `freelist_count = 39,011` (`page_size = 4,096`) -> **`152.4 MB` (`81.5%`) is dead unreclaimed freelist space**.
    - **Expired Cache Pile-Up (`88.2%` Dead Rows):** Out of `1,999` rows in `cache` (**`21.24 MB`**), **`1,763` rows (`15.57 MB`) are already expired** — including `1,384` orphaned legacy `cmh_bin_hdr_v3_*` rows (`13.65 MB`) no longer referenced anywhere in `app/`, plus a single `3.81 MB` row (`scout_low_res_media_v2`) — because Laravel's database cache driver never auto-prunes expired rows, while core relational tables (`media_items` `0.82 MB`, `episodes` `3.17 MB`, `series` `0.12 MB`, `subtitles` `1.62 MB`, `media_segments` `0.41 MB`, `download_items` `0.05 MB`, `watch_histories` `<0.01 MB`) total only **`~6.19 MB`**.
    - **SQLite Pragma Audit:** Laravel 13 `SQLiteConnector` activates `journal_mode=wal`, `synchronous=1`, `temp_store=2`, and `mmap_size=268435456`, **but** `auto_vacuum = 0` (`NONE`, so deleted pages never return to the OS) and `cache_size = -64000` allocates **64 MB of page cache per PHP thread/worker** for a `~6.2 MB` catalog DB.
    - **Duplicate & Missing SQLite Indexes:**
        - _3 redundant duplicate indexes_ waste write I/O: `media_items.idx_media_items_title` (duplicates `media_items_title_index`), `series.idx_series_title` (duplicates `series_title_index`), and `watch_histories.idx_watch_histories_user_watchable` (duplicates `watch_histories_user_watchable_unique`).
        - _High-impact missing composite/lookup indexes_: `seasons(series_id, season_number)`, `episodes(season_id, episode_number)`, `episodes(file_path)` & `media_items(file_path)`, `genreables(genre_id, genreable_type, genreable_id)`, and `watch_histories(user_id, is_completed, last_watched_at)`.
    - **Fragmented Cache Locations & Windows Concurrency Constraint:** Caches are scattered across `database.sqlite` (`cache`), `storage/app/seek-previews/`, `storage/app/subtitles/cache/`, and `storage/app/cache/media_streams/`, while `SettingsController::clearMediaCache()` only clears `media_streams`. Furthermore, under multi-threaded Windows FrankenPHP, `CACHE_STORE=file` suffers from NTFS mandatory file-locking collisions (`PermissionDeniedException`), whereas isolating volatile data into a second SQLite WAL database (`database/cache.sqlite`) avoids both single-DB contention and NTFS file-lock errors without needing Redis or Docker.
3. **195.5 MB Unrotated Debug Log & Debug Mode Overhead**
    - `.env` has `APP_ENV=local`, `APP_DEBUG=true`, `LOG_CHANNEL=stack` (`single`), and `LOG_LEVEL=debug`.
    - `storage/logs/laravel.log` alone is **`193.75 MB`** (`storage/logs` = **`195.51 MB`**), causing Monolog appends and exception serialization to waste disk I/O and RAM.
4. **Boot Request Fan-Out & Unguarded Admin Polling (`AppLayout.vue`)**
    - `AppLayout.vue` (`resources/js/components/layout/AppLayout.vue:88-104`) fires 4 separate HTTP calls on initial mount (`fetchStatus()`, `resumeOrganizerRun()`, `startBackgroundWorker()`, plus `refreshSegmentJob()` for admins). The first 3 are not guarded by `is_admin`, causing unnecessary 403/admin checks for regular profiles, and admin status endpoints hit `EnsureJobsWorker` middleware (`app/Http/Middleware/EnsureJobsWorker.php`).
5. **Heavy Dev Runtime Stack vs. Tuned Production Runtime**
    - Live process snapshot showed `24` `node.exe` processes (`1,911.1 MB` RAM combined), `HerdHelper.exe` (`27.4 MB`), and Herd PHP 8.5 (`opcache.jit = disable`, `opcache.validate_timestamps = 1`, `realpath_cache_size = 4096K`, `max_execution_time = 30`).
    - Meanwhile, `Start-CreativeMediaHub.bat` uses `php artisan serve --host=127.0.0.1 --port=8088`, which is single-threaded and blocks concurrent HTTP requests whenever a stream, probe, or subtitle extraction is active.
    - **Online Research Result (March 2026 Milestone):** **FrankenPHP** now has **official native Windows support** (`frankenphp-windows-x86_64.zip` / `irm https://frankenphp.dev/install.ps1 | iex`), embedding Go + Caddy + PHP-ZTS into a single lightweight binary without needing Docker or WSL2.

---

## 4. Part 3 — Phased Implementation Plan

### Phase 1: Instant, Reliable Embedded Subtitle Playback & Codec Hardening

1. **Two-Stage Progressive Subtitle Extraction (`~1–2s` First Cue on Cold HDD)**
    - **Timeouts & Flags**: Add `@set_time_limit(0)` to `StreamController::streamSubtitle()`, `streamSubtitleAss()`, `SubtitleController::preview()`, and `extractEmbedded()`. Add `-vn -an -dn` to `EmbeddedSubtitleDetectorService::extractViaFfmpeg()` and `extractToAss()`.
    - **Windowed Fast-Start Extraction**: Add `EmbeddedSubtitleDetectorService::extractWindowToWebVtt(string $videoPath, int $streamIndex, float $atSeconds, int $durationSeconds = 420): string` running `ffmpeg -ss <max(0, at-10)> -t 420 -copyts -i <video> -vn -an -dn -map 0:s:<idx> -f webvtt -` when `?window=1&at=<sec>` is requested and the full `.vtt` cache is not yet built (returning header `X-Subtitle-Partial: 1`).
    - **Single-Pass Multi-Output Background Cache Warmup**: Create `app/Console/Commands/ExtractEmbeddedSubtitleCommand.php` (`subtitles:extract-embedded {subtitle}`), triggered via `BackgroundArtisan` under a per-video `Cache::lock` when serving a windowed subtitle. In **one sequential HDD pass**, extract the requested track plus preferred sibling text tracks (`ar`, `en`) to atomic `.tmp` files and `rename()` them into `storage/app/subtitles/cache/`.
    - **Poison Cache Guard**: Reject caching whenever extracted VTT has `<= 20` bytes or zero timestamp cues (`-->`); clean existing empty `.vtt` cache artifacts (`<= 20` bytes).
    - **Response Caching**: Return `ETag` + `Cache-Control: private, max-age=300` when serving complete cached tracks (`X-Subtitle-Partial: 0`).
2. **Explicit Bitmap Subtitle Handling (`hdmv_pgs_subtitle`, `dvd_subtitle`)**
    - Add `EmbeddedSubtitleDetectorService::isBitmapCodec(string $codec): bool` and expose `is_bitmap` in `MediaSubtitleSyncService::subtitlesFor()`.
    - Update `SubtitleStreamService::streamSubtitle()` to return HTTP `422` (`X-Subtitle-Reason: bitmap_unsupported`) for bitmap streams instead of pretending to extract WebVTT.
    - Update `useCinemaSubtitles.ts` (`findBestSubtitle()`) to skip `is_bitmap` tracks during auto-selection, and update `CinemaSubtitlesModal.vue` to badge them (`Image-based / PGS`) with quick links to Search Online / AI Translate.
3. **Frontend Player Resilience & UX (`useCinemaSubtitles.ts`, `CinemaPlayer.vue`)**
    - Check `if (!res.ok)` on both `/stream/subtitles/{id}` and `/ass` requests; show a clear localized toast (`bitmap_unsupported` vs extraction failure) instead of silently parsing error HTML.
    - Add `AbortController` + monotonic load token so fast track switching cancels prior in-flight requests cleanly.
    - Support two-stage loading: request `?window=1&at=<currentTime>` for uncached embedded tracks (rendering cues in ~1–2s), then silently upgrade to the full track once the background extractor finishes (`X-Subtitle-Partial: 0`).
    - Surface a subtle loading pill in `CinemaPlayer.vue` when `subtitles.isFetchingSubtitle` is true.
    - Replace `.find()` with `.filter()` joined by `<br>` in `updateActiveCue()` so overlapping cues render together.
4. **Phase 1 Verification & Delivery**
    - Add PHPUnit feature/unit tests (`EmbeddedSubtitleExtractionTest`, `SubtitleStreamTest` covering timeouts disabled, windowed extraction, bitmap 422 response, empty-cache rejection, and locking).
    - Add Vitest unit tests (`useCinemaSubtitles.test.ts` covering `!res.ok` handling, `AbortController` cancellation, bitmap auto-select skip, two-stage partial->full upgrade, and overlapping cues).
    - Verify live playback extraction directly on _Bad Day_ (`id=1475`, Arabic `id=65982`).
    - Run full test/lint/type CI (`composer ci:check`) and push Phase 1 to GitHub.

### Phase 2: Application Efficiency, Storage Hygiene & Polling Reduction

1. **One Sprite Sheet Per Video & Stop Unbounded Background FFmpeg Storms**
    - **Why replacing individual JPEGs matters:** Pre-generating 1 JPEG every 10 seconds across `5,795` library items (`754` movies + `5,041` episodes) created `4,534` folders (~`1,768,260` files, ~`4.38 GB`), saturating Windows NTFS metadata and Windows Defender real-time scanning (`MsMpEng.exe`).
    - **Upgraded Sprite Sheet Strategy (Opted In):**
        1. **One Sprite Sheet + JSON Manifest per Video (`storage/app/cache/seek-sprites/<hash>.jpg` + `<hash>.json`):** Single-pass FFmpeg tile extraction (`-skip_frame nokey -i <video> -an -sn -vf "fps=1/10,scale=160:90:force_original_aspect_ratio=decrease,pad=160:90:(ow-iw)/2:(oh-ih)/2,tile=10x<rows>" -q:v 7`) reduces ~`400` JPEG files per video down to **1 image + 1 tiny JSON** (`~99.7%` fewer files, `~65–75%` smaller disk footprint).
        2. **Instant 60fps Scrubber Rendering (`CinemaScrubber.vue` + `StreamController`):** Add `GET /stream/preview/{movie|episode}/{id}/sprite` and `/sprite.json`. When a sprite exists, the browser fetches **1 cached image** for the entire movie/episode and slices hovered timestamps via CSS `background-position` (`0` extra HTTP requests while dragging).
        3. **Zero-Stall On-Demand Fallback:** When a video has no sprite yet, hovering falls back seamlessly to `SeekPreviewService::frameFor()` (`~150–300ms`) and dispatches one low-priority (`BELOW_NORMAL`) background sprite build for **only the video currently being watched**.
        4. **Disable post-scan bulk preview/segment storms** (`media.auto_generate_seek_previews` default `false`, `media.auto_detect_segments` default `false` in `config/media.php`), enforce a **`500 MB` LRU cap** on `seek-sprites`, and reclaim the legacy `4,534` folders / `~1.77M` JPEGs (`~4.4 GB`) via `media:optimize-storage`.
    - Launch any background Windows FFmpeg workers at `BELOW_NORMAL` priority (`start "" /B /BELOWNORMAL`) so playback and UI remain responsive.
2. **Dual-SQLite Isolation, Laravel 13 Caching Best Practices & Schema Index Tuning**
    - **Dual-SQLite Architecture (`database/database.sqlite` + `database/cache.sqlite`):**
        - `sqlite` (`database/database.sqlite`): Dedicated strictly to relational catalog/user/watch-history data (`~6–10 MB`). Configured pragmas: `WAL`, `synchronous=NORMAL`, `auto_vacuum=INCREMENTAL`, `busy_timeout=5000`, `cache_size=-16000` (16 MB), `temp_store=MEMORY`, `mmap_size=67108864` (64 MB), `foreign_keys=ON`.
        - `sqlite_cache` (`database/cache.sqlite`): Isolated ephemeral store for `cache`, `cache_locks`, `sessions`, and `jobs` (`DB_CACHE_CONNECTION=sqlite_cache`, `DB_CACHE_LOCK_CONNECTION=sqlite_cache`, `SESSION_CONNECTION=sqlite_cache`, `DB_QUEUE_CONNECTION=sqlite_cache`). Configured pragmas: `WAL`, `synchronous=NORMAL`, `auto_vacuum=INCREMENTAL`, `busy_timeout=5000`, `cache_size=-8000` (8 MB), `temp_store=MEMORY`, `foreign_keys=OFF`. Auto-created/migrated if missing and safely resettable anytime without risking library data or backups.
    - **Laravel 13 Smart Caching (`laravel-best-practices/rules/caching.md`):**
        - Batch-load `AppSetting` in 1 cached read via `Cache::memo()->remember('app_settings.all', 300, ...)` with automatic invalidation on `saved`/`deleted` (eliminating up to 16 repeated `AppSetting::get()` SQLite queries per request across 20+ services).
        - Use `Cache::flexible()` (stale-while-revalidate) for Dashboard stats, vibes, and collections so reads never block users on cold recomputation.
        - Trim `QualityUpgradeAuditService` (`scout_low_res_media_v2`, currently `3.81 MB`) by selecting only needed columns and storing compact UI fields.
        - Add scheduled self-cleaning in `routes/console.php` (`DELETE FROM cache WHERE expiration < ?`, `DELETE FROM sessions WHERE last_activity < ?`, `PRAGMA incremental_vacuum(200)`, `PRAGMA optimize`) so neither SQLite file can bloat again.
    - **SQLite Schema Index Cleanup (`laravel-best-practices/rules/db-performance.md`):**
        - Drop the 3 redundant duplicate indexes (`idx_media_items_title`, `idx_series_title`, `idx_watch_histories_user_watchable`).
        - Add missing composite/lookup indexes: `seasons(series_id, season_number)`, `episodes(season_id, episode_number)`, `episodes(file_path)`, `media_items(file_path)`, `genreables(genre_id, genreable_type, genreable_id)`, and `watch_histories(user_id, is_completed, last_watched_at)`.
    - **Unified Storage & Cache Health Center:**
        - Expand `SettingsController`, `Settings/Index.vue`, and `php artisan media:optimize-storage` into one unified dashboard showing live sizes & one-click cleanup across all 6 stores: `database.sqlite` (size, freelist, incremental/full `VACUUM`), `cache.sqlite` (size, expired rows, prune/flush), `seek-sprites` + legacy `seek-previews`, `subtitles/cache`, `media_streams`, and `storage/logs` (`LOG_CHANNEL=daily`, `LOG_DAILY_DAYS=7`, `LOG_LEVEL=warning` in production).
3. **Consolidate Boot Polling & Guard Admin Routes (`AppLayout.vue`)**
    - Guard admin background polls (`fetchStatus`, `resumeOrganizerRun`, `startBackgroundWorker`) in `AppLayout.vue` strictly behind `is_admin`.
    - Add a single aggregated `GET /api/activity/summary` endpoint returning scanner, organizer, downloader, and segment job summaries in one request instead of 4 separate mount requests.
4. **Phase 2 Verification & Delivery**
    - PHPUnit tests for `SeekSpriteService`, Dual-SQLite `sqlite_cache` bootstrap, `AppSetting` memoized caching, `media:optimize-storage`, `/api/activity/summary`, and scanner opt-in flags.
    - Vitest tests for `CinemaScrubber.vue` sprite rendering + single-frame fallback.
    - Run full CI (`composer ci:check`) and push Phase 2 to GitHub.

### Phase 3: Lightweight, High-Performance Windows Runtime (FrankenPHP + Standalone App Experience)

1. **Primary Runtime — Native Windows FrankenPHP (`frankenphp.exe`)**
    - **What it replaces:** Replaces the heavy Herd GUI + Nginx + `php-cgi` worker pool + `npm run dev` (`node.exe`) + single-threaded `php artisan serve` with **one single native Go + Caddy + PHP-ZTS binary** (`~60–100 MB` RAM) that boots in `<1s` on `http://127.0.0.1:8088` (with optional LAN `0.0.0.0:8088` access for TVs and phones).
    - **Classic Caddyfile PHP-ZTS Mode:** Keeps `StreamedResponse` byte-ranges, `proc_open` FFmpeg pipes, and request-scoped static caches 100% safe with zero cross-request state leaks. (Optional Octane Worker Mode remains an isolated future opt-in.)
    - Configure `Caddyfile`: direct static asset serving (`public/build/*` with long cache headers, zstd/gzip compression), clean PHP routing to `public/index.php`, unbuffered streaming headers (`flush_interval -1`) for `/stream/*`, and optional LAN binding (`:8088`).
2. **Standalone App Window & Persistent Login UX (No Browser Clutter or Re-Login Loops)**
    - **Dedicated Desktop Window (`--app` / PWA Mode):** Launching Creative Media Hub via the upgraded `Start-CreativeMediaHub.bat` (plus an optional silent `.vbs` desktop launcher and stop script) starts `frankenphp.exe` silently in the background and opens Creative Media Hub directly in its own standalone borderless desktop window (Edge/Chrome `--app=http://127.0.0.1:8088` or installed PWA, with its own taskbar icon and no browser tabs or address bar).
    - **Persistent Auto-Login (`SESSION_LIFETIME=43200`):** `.env` currently defaults to `SESSION_LIFETIME=120` (2 hours), forcing frequent profile re-logins. Updating the default to `SESSION_LIFETIME=43200` (30 days) with `SESSION_DRIVER=database` + `SESSION_CONNECTION=sqlite_cache` and persistent cookies keeps logins 100% concurrency-safe under multi-threaded Windows FrankenPHP — once you select your profile and enter your PIN on your PC, reopening the app lands straight on your Dashboard while keeping PIN/Kids controls intact for family and LAN devices.
3. **Tuned Production PHP INI & Scripts**
    - Provide `config/php-production.ini` with `opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.interned_strings_buffer=16`, `opcache.max_accelerated_files=20000`, `opcache.validate_timestamps=0` (or `60` in hybrid dev), `opcache.jit=tracing`, `opcache.jit_buffer_size=64M`, `realpath_cache_size=16M`, `max_execution_time=120`.
    - Provide `scripts/setup-frankenphp.ps1` to download and verify the official Windows `frankenphp-windows-x86_64.zip` release, build frontend assets (`npm run build`), and run `php artisan optimize`.
    - Upgrade `Start-CreativeMediaHub.bat` to auto-detect `frankenphp.exe` and launch `frankenphp run --config Caddyfile` (with tuned PHP fallback), avoiding `node.exe` processes completely during playback.
    - Update `docs/LOCAL_MEDIA_SERVER_DEPLOYMENT.md` comparing Herd Dev vs `php artisan serve` vs Native FrankenPHP.
4. **Phase 3 Verification & Packaging**
    - Verify static build + FrankenPHP Caddyfile syntax (`frankenphp validate` if binary present, plus automated config/route tests), run full `composer ci:check`, push Phase 3 to GitHub, and build the final release update `.zip` package.

---

## 5. Expected Impact Summary (Before vs. After)

| Metric                               | Current Measured Baseline                                        | Target After All 3 Phases                                                                     |
| :----------------------------------- | :--------------------------------------------------------------- | :-------------------------------------------------------------------------------------------- |
| **Embedded Arabic Sub on ~2 GB MKV** | HTTP 500 timeout after 30s (0 cues shown)                        | **~1–2s** first cue via window, **`<10ms`** once cached                                       |
| **`database/database.sqlite` Size**  | **`186.9 MB`** (`81.5%` dead freelist + `21.2 MB` cache)         | **~`6–10 MB`** catalog DB + **`<5 MB`** isolated `cache.sqlite`                               |
| **`storage/logs/laravel.log` Size**  | **`195.5 MB`** (unrotated debug stack)                           | **`<5 MB`** (7-day daily rotation, warning level)                                             |
| **Seek Previews Storage**            | **~`1.77M` JPEGs / ~`4.4 GB`** (`4,534` folders)                 | **1 Sprite Sheet + JSON per video** (~`500 MB` LRU cap, `~99.7%` fewer files)                 |
| **Cache & Storage Management**       | 4 fragmented stores (`1,763` expired DB cache rows never pruned) | **Unified Cache/Storage Health UI**, `Cache::memo`/`flexible`, scheduled `incremental_vacuum` |
| **App Mount Poll Requests**          | 4 separate endpoints on every layout mount                       | **1** aggregated `/api/activity/summary` (admin-only)                                         |
| **Runtime Memory (Playback Mode)**   | Herd + Nginx + php-cgi + 24 Node processes (~`500 MB–2+ GB`)     | Single `frankenphp.exe` (~`60–100 MB`, **0 Node processes**)                                  |

---

## 6. Open Decisions for User Review

1. **Execution Cadence**: Proceed sequentially **Phase 1 -> Phase 2 -> Phase 3**, running full CI + tests and pushing to GitHub after each phase, then creating the final update `.zip` package after Phase 3?
2. **Seek Previews (`1 Sprite Sheet per Video`) & Cleanup**: Opted in — generate 1 sprite sheet + JSON manifest per watched video (`~180–300 KB`, 60fps scrubber hover), disable automatic post-scan bulk generation, enforce a **`500 MB` LRU cap**, and reclaim the legacy `~4.4 GB` / `1.77M` files via `media:optimize-storage`?
3. **Dual-SQLite + Caching + Index Upgrades**: Approve isolating `cache` / `cache_locks` / `sessions` / `jobs` into `database/cache.sqlite` (concurrency-safe on Windows FrankenPHP with `auto_vacuum=INCREMENTAL`), adding the 5 missing indexes / dropping 3 duplicates, batch-caching `AppSetting`, and building the Unified Storage & Cache Health controls in Settings?
4. **Phase 3 Runtime & App UX**: Confirm **Native Windows FrankenPHP** (`frankenphp.exe` + `Caddyfile`) + **standalone App Mode window** (`--app`, LAN-accessible) + **30-day persistent session (`SESSION_LIFETIME=43200`)**?
