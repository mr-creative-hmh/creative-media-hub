<div align="center">

<img src="public/favicon.svg" alt="Creative Media Hub Logo" width="140" height="140" />

# 🎬 Creative Media Hub

### **Next-Generation Personal Cinema Streaming Server & Smart Media Library**

_The high-performance, self-hosted media platform for movies, TV series, real-time subtitle translation, and instant Windows portable streaming._

[![Developer](https://img.shields.io/badge/Developer-Eng._Hasan_Mohammad_Hasan-06B6D4?style=for-the-badge&logo=github&logoColor=white)](https://github.com/mr-creative-hmh)
[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![Vue 3](https://img.shields.io/badge/Vue.js-3.5-4FC08D?style=for-the-badge&logo=vue.js&logoColor=white)](https://vuejs.org)
[![Inertia.js](https://img.shields.io/badge/Inertia.js-3.0-9553E9?style=for-the-badge&logo=inertia&logoColor=white)](https://inertiajs.com)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-v4-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white)](https://tailwindcss.com)
[![PWA Ready](https://img.shields.io/badge/PWA-Ready-5A0FC8?style=for-the-badge&logo=pwa&logoColor=white)](https://web.dev/progressive-web-apps/)
[![LAN Server](https://img.shields.io/badge/LAN_Streaming-Zero_Config-06B6D4?style=for-the-badge&logo=wifi&logoColor=white)](http://localhost:8088)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg?style=for-the-badge)](https://opensource.org/licenses/MIT)

</div>

---

## 📚 Complete Technical Documentation Suite

For deep architectural specifications, internal pipeline lifecycles, directory layouts, developer setup, and REST APIs, explore our modular documentation suite:

| Document                                                  | Description                                                                                                                               |
| :-------------------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------- |
| 🏛️ **[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)**       | Deep Clean Layered Architecture, Ports & Adapters, Hexagonal boundaries, and SQLite WAL concurrency model.                                |
| 📁 **[docs/STRUCTURE.md](docs/STRUCTURE.md)**             | Full directory tree, controller responsibilities, service boundaries, domain models, and Vue 3 components map.                            |
| ⚙️ **[docs/PROCESSES.md](docs/PROCESSES.md)**             | In-depth walkthrough of all 9 core pipelines (Virtual Scanner, Scene Parser, Metadata Waterfall, Boxsets Clustering, Remuxer, Hardlinks). |
| 🛠️ **[docs/DEVELOPER_GUIDE.md](docs/DEVELOPER_GUIDE.md)** | Contributor guide, local setup, running PHPUnit/Pest automated tests, adding new metadata providers, and coding standards.                |
| 📡 **[docs/API_REFERENCE.md](docs/API_REFERENCE.md)**     | Complete REST & Streaming API reference with query parameters, request payloads, and response structures.                                 |

---

## 🌟 Visual Showcase

<div align="center">

### 🖥️ Dashboard & Cinema Hero Showcase

![Dashboard Showcase](docs/screenshots/dashboard.png)

### 🎬 4K Movies Catalog with Regional Cinema Filters

![Movies Showcase](docs/screenshots/movies.png)

### 🍿 Movie Boxsets & Franchise Sagas (2+ Films Verified)

![Collections Showcase](docs/screenshots/collections.png)

### 📺 TV Series & Episodic Hub

![Series Showcase](docs/screenshots/series.png)

### 🎯 Fix Match & Error Resolution Studio

![Metadata Fix Match](docs/screenshots/metadata.png)

### ⚡ Zero-Copy NTFS Hardlink Physical Organizer

![Organizer Showcase](docs/screenshots/organizer.png)

### 💬 Subtitle Synchronization & Download Center

![Subtitles Showcase](docs/screenshots/subtitles.png)

### 🧲 Smart Downloader & Torrent Multi-File Selection

![Smart Downloader Showcase](docs/screenshots/downloads.png)

### 📊 Storage Capacity & Streaming Concurrency Analytics

![Analytics Showcase](docs/screenshots/analytics.png)

### ⚙️ Engine Settings & Stream Cache Manager

![Settings Showcase](docs/screenshots/settings.png)

### 📖 Interactive Documentation Center

![Documentation Showcase](docs/screenshots/docs.png)

</div>

---

## ✨ Key Features & Capabilities

### 1. 🛡️ Subtitle Checker, Embedded Demuxer & Health Normalizer

- **Lexical Dialogue Language Detector**: Analyzes spoken dialogue directly (ignoring timecodes and tags) using Unicode script blocks (`\p{Arabic}` with stop-word validation, Cyrillic, CJK, Greek, Hebrew) and Latin dialogue stop-word frequency matrices (`ar`, `en`, `fr`, `es`, `de`, `it`, `pt`, `tr`, `nl`).
- **Encoding Normalizer**: Automatically decodes Windows-1256 (Arabic CP1256), ISO-8859-6, Windows-1252, ISO-8859-1, UTF-16, and UTF-8 BOM into clean UTF-8.
- **Embedded Subtitle Stream Demuxer & Self-Healing Resilience**:
    - Dynamically extracts embedded container tracks (SRT, WebVTT, ASS/SSA, tx3g, PGS) from MKV/MP4 files on demand via FFmpeg into pristine WebVTT.
    - **Dynamic Parent Fallback**: When an embedded subtitle references an obsolete or moved video path (e.g. after franchise collection reorganization), `StreamController` automatically falls back to the parent `MediaItem` or `Episode` path on disk.
    - **Database Self-Healing**: Automatically repairs the stored database path on the fly upon the first stream request with zero latency.
    - **Auto-Realignment in Subtitle Controller**: `SubtitleController::forMedia()` auto-syncs stale embedded subtitle paths to match current media file locations.
    - **Batch Path Repair CLI**: `php artisan subtitles:repair-embedded {--dry-run}` scans the entire database, verifies embedded track paths against physical files, and batch-repairs all broken paths in seconds.
- **Strict Integrity Purger**: Detects 0-byte corrupt files, HTML 404/503 Cloudflare pages, and dummy stubs (< 5 cues or < 300 bytes), deleting them from disk and database.
- **Standardized Extension Renamer**: Renames adjacent subtitle files to standard convention: `{mediaBase}.{lang}.srt` (e.g. `Gladiator (2000).ar.srt`, `Gladiator (2000).en.srt`).
- **CLI & Web Studio**: Available via `php artisan subtitles:check {--fix} {--dry-run} {--path=}`, `php artisan subtitles:repair-embedded {--dry-run}`, and interactive Subtitle Studio UI.

### 2. 💬 100% Real Subtitle Cloud Engine & In-Player Search

- **Zero Fake Subtitles**: Removed all mock generator placeholders. Real online search via SubDL and OpenSubtitles v3.
- **Cinemeta Dynamic IMDb Discovery**: Automatically discovers IMDb IDs (`ttXXXXXXX`) on the fly without user input.
- **In-Player Subtitle Modal**: Search, preview ratings/downloads, and 1-click download directly inside `CinemaPlayer.vue`.
- **Gzip & Zip Decompressor**: Automatically unpacks compressed subtitle archives and attaches them to the playing track instantly.

### 3. 🎯 Fix Match & Direct ID Resolution Studio

- **Direct ID Lookup**: Instantly fetch and apply full bilingual metadata by exact TMDb numeric ID (e.g. `27205`), IMDb ID (`tt1375666`), or direct TMDb/IMDb URLs.
- **Automatic Fallback Waterfall**: Queries TMDb `/find` external source with automatic fallback to OMDb.
- **Bilingual Arabization & Artwork Caching**: Automatically saves English and Arabic titles and synopses, and caches high-res artwork locally.
- **1-Click Movie ↔ Series Converter & Scene Re-Parser**: Instantly convert accidental classifications and re-evaluate filenames.
- **Collection Studio Tab (`FixMatchModal.vue`)**: Dedicated franchise management tab with instant search across existing collections, 1-click assignment, custom collection creation, TMDb collection ID linkage, and automated physical folder realignment.

### 4. 🧲 Smart Downloader with Torrent Multi-File Selection

- **Multi-File Torrent Checklist**: Inspects torrents and magnet links, allowing users to select individual video files with quick buttons (`Select All`, `Videos Only`, `Clear`).
- **Direct vs Torrent Modes**: Dedicated modes for direct HTTP downloads and P2P torrent streaming ingestion.
- **Default vs Custom Folder Routing**: Automatically routes movies and series to default library folders or custom user-selected paths.

### 5. 🍿 Movie Boxsets & Franchise Sagas (Strict `owned >= 2`)

- **Strict Franchise Verification**: Eliminates solitary 1-movie false positives from `/collections` by enforcing a strict `owned >= 2` rule.
- **Real-Time Dynamic Collection Cache Invalidation**: Automatic event-driven cache invalidation (`CollectionController::clearCache()`) triggered on every media acquisition and library scan. When a sequel is added (e.g., advancing from 1 film to 2+), the franchise is immediately promoted and synchronized across `/collections` and Franchise Management with zero stale cache delay.
- **Real-Time Saga Completion & Media Scout Integration**: Displays true completion percentages, release spans, and "In Progress" badges calculated against complete TMDb franchise parts.
- **Missing Film Identification**: Pinpoints missing franchise installments with 1-click search and acquisition triggers.
- **CLI Collection Auditor**: Built-in `php artisan library:audit-collections {--fix} {--align-physical}` command to detect unlinked franchise movies, fix database collection associations, and physically align folder structures.

### 6. 🌍 Regional Cinema Origin Filtering

- 1-Click regional filtering:
    - **Arabic Cinema (عربي)**: Egypt, Saudi Arabia, UAE, Syria, Lebanon, Jordan, Maghreb.
    - **Bollywood (بوليوود)**: Hindi, Tamil, Telugu cinema.
    - **Asian Cinema (آسيوي)**: Japan (Anime), South Korea, Hong Kong, China, Thailand.
    - **Turkish Cinema (تركي)**: Turkish dramas and feature films.
    - **Hollywood & Western**: US, UK, Australia, Canada.
    - **European Cinema**: France, Germany, Italy, Spain, Scandinavia.

### 7. 🕒 Watch History Hub & Scoped Progress Bars (سجل المشاهدة)

- **Dedicated Watch History Hub (`/watch-history`)**:
    - **Categorized Views**: Filterable sections for **All**, **Movies (الأفلام)**, **Series (المسلسلات)**, and **Collections (السلاسل)** with live counter badges.
    - **Smart Series Aggregation**: Groups TV episodes to display the latest watched episode per series with next-episode context and show banner.
    - **Instant Playback Resume**: One-click resumption directly into the Cinema Player at the exact saved second with progress bar indicators.
    - **Live Search**: Instant client-side search filtering across titles, episode names, and franchise collections.
    - **Individual Removal & Clean Slate**: Hover "Remove" button per card with instant toast notification, plus a "Clear All" modal dialog with destructive confirmation.
- **Context-Segregated Progress Bars (`WatchHistoryBar`)**:
    - **Movies Page**: In-progress feature films with individual remove buttons and a "View All" link to the Hub.
    - **Series Page**: Latest in-progress TV show episodes.
    - **Collections Page**: Latest in-progress franchise movies.
    - **Dashboard**: Focused spotlight tray with direct navigation to the full history.
- **Robust Persistence & API**:
    - Deduplicated `watch_histories` records backed by unique `[watchable_type, watchable_id]` database constraints.
    - Full RESTful endpoints (`GET /api/watch-history`, `DELETE /api/watch-history/{id}`, `DELETE /api/watch-history`, `POST /api/watch-history/progress`).

### 8. 🧠 Intelligent Scene Name Parser (Arabic & Multilingual Engine)

- Normalizes Eastern Arabic numerals (`١, ٢, ٣ → 1, 2, 3`).
- Folder ancestor context inheritance: resolves episode numbers from nested structures (`Breaking Bad/Season 01/01.mp4`).
- Distinguishes movie franchise sequence numbers from TV episodes inside movie folders (`1.Ip.Man.2008.mp4` → Movie Part 1).

### 9. ⚡ Hybrid Video Streaming & Intelligent Remuxing

- **Intelligent Direct Stream Engine**: Automatically defaults to zero-CPU native byte-range streaming (`HTTP 206 Partial Content`) for all web-compatible formats (`.mp4`, `.mkv`, `H.264/AVC`, `VP9`, `AV1`, `AAC`, `Dolby Digital AC3/E-AC3`), eliminating unnecessary server load.
- **Timestamp Synchronization (Zero Lag)**: Direct stream circumvents timestamp drifting entirely, while background remuxing uses continuous PTS alignment without desync.
- **Self-Healing Fallback**: Automatically switches to Ultra-Fast Remux within 100ms if native browser hardware decoders report an unsupported profile.
- **User Preference Memory**: Manual stream toggles ("Direct Stream" vs "Ultra-Fast Remux") are remembered per title and persisted in `localStorage`.

### 10. 🔗 Zero-Copy NTFS Hardlink Organizer

- Restructures chaotic folders into pristine paths (`Movies/Title (Year)/Title (Year) [1080p].ext`) using NTFS hardlinks (`mklink /H`).
- **0 bytes** duplicated on disk and continuous torrent seeding remains 100% active.
- Includes side-by-side Dry-Run simulation before execution.

### 11. ✍️ Arabic & English Subtitle Typography Studio

- **Curated Arabic Typography**: Native integration with Google Fonts (**Cairo**, **Plus Jakarta Sans**, **IBM Plex Sans Arabic**, **Almarai**, and **Alexandria**).
- **In-Player Subtitle Font Selector**: Users can switch between **Cairo**, **Jakarta**, and **System** fonts on the fly.
- **Cinema-Grade Contrast**: Multi-layered text shadow (`0 2px 4px rgba(0,0,0,0.95), 0 0 3px #000, 1px 1px 2px #000...`) ensures crystal-clear legibility across bright or dark scenes.

### 12. 🌐 Bilingual Interface & Player Usability

- **Bilingual Interface (Arabic / English)**: Instant switching between Arabic and English across all catalog pages, regional filters, metadata studio, and subtitle managers.
- **Cinema Player Layout Ergonomics**: While catalog pages adopt natural RTL flow when Arabic is active, `CinemaPlayer.vue` maintains a stable LTR component direction (`dir="ltr"`) for its timeline scrubber, volume slider, playhead, and buffer tracks—preventing reversed slider math while rendering complete Arabic dialogue, track names, settings, and WebVTT typography.

### 13. 🧹 Media Streams & Transcode Cache Manager

- **Disk Usage Inspection**: Real-time stats card in Settings showing current cache size (e.g., `140.75 MB`, `1.4 GB`) and cached file count in `storage/app/cache/media_streams/`.
- **1-Click Cache Cleaner**: Safely purges accumulated remux and transcode files with instant toast feedback showing freed space.

### 14. 🪐 Holographic Cinema Orbit Loaders & Transit Island

- **Cinema Multi-Orbit Loader (`CinemaLoader.vue`)**: Replaces standard spinning rings with a multi-tiered glowing celestial orbit, reverse-spinning violet comet, and ambient pulsing core.
- **Live Glassmorphic Buffering Status**: Floating status card with animated multi-bar equalizer waveforms and real-time stream resolution metadata.
- **Top-Center Transit Island (`PageTransitionLoader.vue`)**: Dynamic island docked top-center that indicates smooth page transitions without colliding with header navigation.
- **Bidirectional Progress Laser**: Mirrored laser progress bar (`[dir="rtl"] scaleX(-1)`) that physically advances Right-to-Left in Arabic and Left-to-Right in English.

### 15. 🏛️ Consolidated Master Schema & Zero-Demo Seeders

- **Consolidated 2-Migration Architecture**: All legacy migration fragments merged into two canonical definitions:
    - `0001_01_01_000000_create_system_tables.php` (sessions, cache, queue jobs).
    - `2026_09_01_000000_create_media_hub_tables.php` (clean consolidated master schema for media items, series, seasons, episodes, genres, credits, subtitles, watch history, download items with workflow states & diagnostics telemetry, and app settings).
- **Single-Pass Master Migration Guarantee**: Consolidates all lifecycle workflow columns (`workflow_stage`, `organize_status`, `organized_path`, `indexed_id`, `error_details`) and network performance metrics (`num_seeders`, `connections`, `upload_speed_bytes_sec`) into the authoritative master migration, eliminating migration drift and fragmentation.
- **Local-First Multi-Profile Cinema**: Supports seamless home theatre profile switching with optional PIN protection and per-profile parental controls without external cloud auth dependencies.
- **Production-Only Clean Seeder**: `MediaLibrarySeeder` seeds pure essential system defaults (15 official TMDb genres with Arabic/English names and core application settings) with zero mock movies, fake series, or dummy subtitle records.

### 16. ⚡ Unified Universal Activity Center (`UnifiedJobCenterModal.vue`)

- **Global Ambient Island**: Floating activity pill docked across `Navbar.vue`, `Sidebar.vue`, and `AppLayout.vue` with dynamic status counters and pulsing progress halos.
- **Unified Batch & Background Task Orchestration**: Real-time control across all active jobs from a single modal:
    - 📁 **Disk Organizer & Hardlink Engine**: Interactive plan inspection with Pause, Resume, and Cancel execution.
    - 🔍 **Virtual Library Scanner**: Live path discovery, item counters, and non-blocking Pause/Resume/Cancel.
    - 💬 **Subtitle Health Auditor**: Spoken dialogue scanner, encoding fixer, and cancellable execution.
    - 👁️ **Persistent Downloads Watcher**: Background filesystem monitoring daemon with toggleable active state.
- **Zero-Page-Reload Reactive Progress**: Elapsed timers, live active file indicators, and instant notification toasts.

### 17. 🛡️ Database Backup, Disaster Recovery & Selective Restore

- **1-Click Live JSON Export**: Direct stream download of your entire library database (`/api/database/backup/export` & `/api/library/backup`).
- **Server Snapshots**: Instant snapshot creation (`.json` and `.sqlite` binary copies) stored securely in `storage/app/backups`.
- **Granular Selective Restore**: Choose precisely which library sections to restore without touching the rest of your library:
    - 🎬 **Movies & Collections** (`movies`): Restores movie titles, file paths, artwork links, and associated genres/cast.
    - 📺 **TV Series, Seasons & Episodes** (`series`): Restores TV shows, seasons structure, and episode data.
    - 💬 **Subtitles** (`subtitles`): Restores subtitle records, tracks, and language tags.
    - ⚙️ **System Settings & API Keys** (`settings`): Restores API keys, provider priorities, and library configs.
    - ⏱️ **Watch History & Progress** (`watch_history`): Restores playback positions, timestamps, and completed flags.
- **Zero Data Loss Guarantee**: In Clean Overwrite mode, unselected sections remain 100% untouched and safe.
- **Pre-Restore Rollback Snapshot**: An automatic safety snapshot is taken immediately before any restoration begins.
- **Multi-Format Ingestion**: Supports `.json`, `.sqlite`, and `.db` backups with PDO table extraction for selective restoration.

### 18. 👁️ Autonomous Downloads Watcher & Background Reorganizer

- **Stateful Filesystem Daemon**: `OrganizerWatcherService` monitors incoming download directories for newly completed movies and TV episodes.
- **Reboot-Resistant Persistence**: Active status and watched folder paths are persisted in `app_settings`.
- **CLI & Scheduled Execution**: Available via `php artisan organizer:watch {--daemon}` and Laravel schedule worker.

### 19. 🌐 Multi-Provider Metadata Waterfall & Live Health Verification

- **Zero-Key Free Metadata Chain**: TVMaze Free API, AniList GraphQL, and Wikipedia/Wikidata API operate alongside TMDb and OMDb.
- **Live Connectivity Testing**: Re-order provider priority and test API connectivity in real time directly from Settings.
- **Fix Match Studio Enhancements**: Direct ID resolution (TMDb, IMDb, TVMaze), automatic Arabic title/synopsis fetch, multi-format poster detection (`.jpg`, `.png`, `.webp`), and season/episode artwork synchronization.

### 20. 📡 Media Scout, Global Media Discovery & High-Fidelity Torrent Radar

- **Comprehensive Library Gap Auditing (`LibraryGapService`)**:
    - Automatically analyzes multi-film movie sagas against official TMDb collections to detect missing sequels and prequels.
    - Inspects all TV series in the library to identify missing seasons and missing individual episodes.
    - Calculates real completion percentages, release spans, and gap severity ratings with instant 1-click acquisition triggers.
- **Global Discover & Search New Media (`MediaScoutController`)**:
    - **Universal TMDb Search**: Search any movie or TV series globally across TMDb, or explore the hottest weekly trending media directly from the Discover tab.
    - **Live Library Ownership Matching**: Seamlessly correlates TMDb items against local database records with strict year discrimination (`abs(release_year - year) <= 1`).
    - **Strict Animated vs Live-Action Discrimination**:
        - Leverages TMDb genre ID 16 ("Animation") and keywords to classify media as `🎨 Animated` vs `🎭 Live-Action`.
        - Completely eliminates false ownership matches between original animated works and live-action adaptations (e.g. _One Piece_ 1999 Anime vs 2023 Netflix Live-Action, or _The Lion King_ 1994 vs 2019).
        - Prevents movies from mixing with TV series across all discovery, inspector, and torrent queries.
    - **Interactive Style & Type Filters**: Instant toggles between `All Media`, `🎬 Movies`, `📺 TV Shows` and `All Styles`, `🎨 Animated`, `🎭 Live-Action` with distinct visual badges and explicit release years on every card.
    - **Series Seasons Inspector**: Deep inspect any discovered TV show to review all seasons, episode counts, air dates, and local library ownership status before downloading.
- **Concurrent High-Speed P2P Discovery Engine (`Http::pool()`)**:
    - `TorrentDiscoveryService` queries verified P2P indexers concurrently with tight 4s timeouts, dropping multi-indexer search latencies from ~35s down to under 2s:
        - **Active Mirrors**: Connects to active endpoints including `https://torrentio.strem.fun`, `https://yts.pw/api/v2/list_movies.json` (with `https://movies-api.accel.li/api/v2/` backup), `https://eztvx.to/api/get-torrents`, and `https://apibay.org/q.php`.
        - **Intelligent Query & Title Sanitization**: Automatically normalizes localized/Arabic titles with English `original_title` / `original_name` fallbacks to ensure compatibility with English P2P indexers.
    - Strict category isolation (`cat=201,207` for Movies; `cat=205,208` for TV Shows) and parsing of technical specifications matching top torrent sites:
        - **Resolution**: `2160p 4K`, `1080p FHD`, `720p HD`.
        - **Source Type**: `REMUX`, `BluRay`, `WEB-DL`, `WEBRip`, `HDTV`.
        - **Video Codec**: `HEVC / x265 (10-bit)`, `AVC / x264`, `AV1 (10-bit)`.
        - **Audio Codec & Channels**: `Dolby Atmos (7.1)`, `TrueHD (7.1)`, `DTS-HD MA (5.1)`, `Dolby Digital Plus (5.1)`, `AAC (2.0)`, `FLAC Lossless`.
        - **HDR Dynamic Range**: `Dolby Vision + HDR10`, `Dolby Vision`, `HDR10+`, `HDR10`, `SDR`.
        - **Dubs & Languages**: `Dual-Audio`, `Multi-Audio`, `Arabic`, `Hindi`, `Japanese`, `Tamil`, `Telugu`.
        - **Subtitles**: `Multi-Subs`, `Arabic Subs`, `English Subs`.
        - **Release Group**: `PSA`, `QxR`, `YTS`, `GalaxyRG`, `FLUX`, `Framestor`, etc.
        - **Seed Health & Speed Tier**: `excellent` (15+ seeds), `good` (5-14 seeds), `fair` (2-4 seeds), with 0-seed stall warnings.
    - **Universal Skeletons & Manual Query Bar**:
        - Animated 5-item release skeleton cards in `TorrentSuggestionsModal` while indexers are scanned, with guaranteed immediate on-mount lifecycle queries and zero blank states.
        - Interactive search override bar in the modal header allowing users to view, customize, and re-query release keywords on the fly.
        - 6-poster skeleton grid in Discover search and season row skeletons in Series Inspector.
- **1-Click Auto-Organization & Physical Routing**:
    - Target Drive: `H:\Entertainment` with automatic folder and file structuring:
        - Movies: `H:\Entertainment\Movies\{Title} ({Year})\{Title} ({Year}) [{Quality}].ext`
        - TV Shows: `H:\Entertainment\TV Shows\{Show Title}\Season {SS}\{Show Title} - S{SS}E{EE} - {Ep Title} [{Quality}].ext`
- **Deep Companion Subtitle Extraction & Lexical Content Classification**:
    - Traverses incoming torrent directory trees including subfolders (`Subs/`, `Subtitles/`, `Sub/`).
    - Leverages `SubtitleLanguageDetectorService` to analyze actual dialogue text via Unicode Arabic script blocks (`\p{Arabic}`) vs Latin stop-words, reliably classifying generic subtitle filenames (e.g. `track1.srt`, `Movie.srt`) into `.ar.srt` or `.en.srt` without blind guessing or overwrites.
    - Converts ASS/SSA format subtitles into clean SRT, eliminates collision clutter (`(1).srt`), preserves multi-language tracks, and removes empty leftover subtitle folders.
- **Post-Download Processing Pipeline**: Recursively flattens downloaded archives, standardizes video files to canonical naming conventions (`Show - S01E01 - Title [1080p].ext`), relocates companion subtitles, triggers automatic collection cache invalidation, and cleans up empty download folders.

### 21. 🎞️ Multi-Episode Scene Parsing & Database Multiplication

- **Canonical Multi-Episode Scene Formats**: Fully parses combined episode naming schemes (`S01E01-E02`, `S01E01E02`, `S01E01-02`, `S01E01.E02`) without misidentifying resolution tags (such as `.1080p`) as episode numbers.
- **Database Entity Multiplication**: The Virtual Library Scanner automatically creates and populates individual `Episode` database records for every episode covered in the multi-part file, fetching distinct TMDb titles and synopses.
- **Shared Media File & Subtitle Linkage**: Links each individual episode record to the same shared physical video file and replicates subtitle track attachments so each episode streams seamlessly.
- **Physical Organizer Token Integration**: The `{Episode:02}` token automatically formats multi-episodes as `01-E02` on disk, and `updateDatabasePath()` synchronizes all sibling episode records in one atomic pass.

### 22. 🔄 Rescan & Relocation Deduplication Engine

- **Alphanumeric Title Normalization**: Compares sanitized alphanumeric strings to accurately correlate existing library items when folder names vary slightly (e.g. _Sense8_ vs _Sense 8_).
- **In-Place Path Relocation**: Updates the existing series and episode records in the database rather than creating duplicate series or detached episodes when folders are moved.

### 23. 🌐 Cinema-Standard Arabic Subtitle Translation & In-Player Generation

- **Intelligent SRT Translation (`SubtitleTranslatorService`)**: Automatically synthesizes Modern Standard Arabic `.srt` files directly from English subtitle tracks when Arabic subtitles are missing or unavailable.
- **Timestamp & Formatting Fidelity**: Uses indexed bracket markers `[[[idx]]]` and paragraph break tokens `¶` to batch translate dialogue lines while preserving 100% of millisecond timecodes (`00:01:23,456 --> 00:01:26,789`), dialogue line breaks, and sound cue brackets (e.g. `[music]` → `[موسيقى]`).
- **In-Player 1-Click Translation Action (`CinemaPlayer.vue`)**:
    - Direct 1-click **"ترجمة فورية إلى العربية (من EN) / Translate to Arabic (from EN)"** trigger inside the player's Subtitles dropdown drawer with real-time loading feedback.
    - Contextual `<Sparkles>` translation shortcut button beside every English track in the available subtitle list.
    - Instant Arabic Translation card and 1-click fallback trigger inside the In-Player Subtitle Search & Download Modal.
    - Automatic activation and seamless live WebVTT cue overlay rendering without interrupting or restarting video playback.
- **Dedicated Subtitle Studio & Picker Integration**: Also available as 1-click actions in `Subtitles/Index.vue` and `SubtitlePickerModal.vue`.

### 24. 🎴 Watch History Multi-Tier Card Ergonomics (`WatchHistoryCard.vue`)

- **Non-Truncating Multi-Tier Card Layout**: Eliminates single-line truncated titles across the Watch History Bar and all 4 Hub grids (`All`, `Movies`, `Series`, `Collections`) with structured tiers:
    - **Tier 1**: Clean, bold primary media title.
    - **Tier 2**: Contextual badges (`S1 · E22` pill + localized episode title or franchise collection name).
    - **Tier 3**: Playback duration timestamp (`18m / 44m`) alongside high-visibility completion percentage pills.

### 25. 🎨 Dynamic Cinema Accent Lighting & Animated Marquee Brand System

- **8 Curated Cinema-Grade Lighting Themes (`useThemeAccent.ts`)**:
    - 🌌 **Electric Cyan** (`#06B6D4` / `#3B82F6`): Sci-Fi futurism and high-tech cinematic clarity.
    - 🍷 **Crimson Ruby** (`#E11D48` / `#9333EA`): Hollywood red carpet and lavish theatre ambiance.
    - 👑 **Amber Gold** (`#F59E0B` / `#D97706`): Classic celluloid film, IMAX prestige, and warm awards gala tone.
    - ⚡ **Emerald Matrix** (`#10B981` / `#059669`): Cyberpunk neon green and phosphor terminal glow.
    - 🔮 **Cosmic Violet** (`#8B5CF6` / `#6366F1`): Deep space nebula, cosmic noir, and fantasy wonder.
    - 🌸 **Cyberpunk Rose** (`#F43F5E` / `#EC4899`): Neo-Tokyo synthwave and radiant midnight magenta.
    - 🌅 **Sunset Orange** (`#F97316` / `#EA580C`): Golden hour anamorphic lens flares and action-packed warmth.
    - 🌊 **Cobalt Blue** (`#2563EB` / `#1D4ED8`): Deep oceanic drama, midnight thriller, and cool sapphire sheen.
- **Zero-Flash Startup Architecture**: Synchronously initializes `--accent-primary`, `--accent-secondary`, and `--accent-glow` in `app.blade.php` before client-side Vue mounting, preserving user preferences across sessions via `localStorage`.
- **✨ Animated CMH Cinema Marquee Vector Mark (`AppLogo.vue`)**:
    - Integrated clapperboard / film strip perforations, pulsing play heartbeat core inside the 'M', signal beacon radar inside the 'H', and an animated streaming scrubber timeline.
    - Dynamically binds its ambient breathing aura and vector highlights to the user's active cinema accent color.
- **Bi-Directional RTL/LTR Native Alignment (`AccentColorPicker.vue`)**:
    - Built with native directional flow (`text-start`, `start-0`, `end-0`) and fixed-width checkmark slots, guaranteeing uniform item rows and consistent right-to-left layout in Arabic mode.
- **Synchronized Icon Asset Suite**:
    - Crisp vector brand assets (`public/favicon.svg`, `public/logo.svg`), high-resolution mobile app icons (`public/apple-touch-icon.png`, 512×512), and multi-resolution Windows desktop icons (`public/favicon.ico`, 16px to 256px).

### 26. 🔍 Universal Instant Live Search & Command Center (`LiveSearchDropdown.vue`, `SearchController.php`)

- **Global Instant Discovery**: Docked directly in the main navigation bar (`Navbar.vue`) for rapid, keyboard-friendly search across the entire personal cinema server without leaving the current view.
- **Unified Cross-Domain Aggregation**: Searches and categorizes results across **Movies**, **TV Series**, **Episodes**, **Collections**, and **Cast** simultaneously.
- **Bilingual Arabization & Transliteration**: Full dual-language matching supporting English titles, Arabic localized names, and transliterated search queries.
- **Keyboard Navigation & Quick Access**: Complete arrow key navigation (`↑`, `↓`), `Enter` to jump, `Escape` to dismiss, with live poster thumbnails, release years, and rating badges.

### 27. 🚩 Vector Flag Badges & Regional Cinema Hubs (`SvgFlag.vue`, `FilterBar.vue`)

- **Crisp Custom Vector Flags**: Lightweight, scalable SVG flags designed specifically for dark cinema aesthetics without external asset dependencies.
- **Comprehensive Territory Coverage**: Dedicated badges for **Egypt** (`eg`), **Saudi Arabia** (`sa`), **UAE** (`ae`), **Lebanon** (`lb`), **Syria** (`sy`), **Jordan** (`jo`), **Palestine** (`ps`), **Morocco** (`ma`), **Hollywood/USA** (`us`), **Bollywood/India** (`in`), **UK** (`gb`), **Japan** (`jp`), **Korea** (`kr`), **France** (`fr`), **Germany** (`de`), **Italy** (`it`), **Spain** (`es`), and **Turkey** (`tr`).
- **Interactive Regional Segmented Filters**: Quick filter pill bar in Movies and Series catalogs with active territory highlighting and live count badges.

### 28. 🎬 Collection Management Studio & Franchise Sync

- **Interactive Management Studio (`CollectionManagementModal.vue`, `CollectionManagementController.php`)**: Dedicated modal for reviewing, searching, creating, and reassigning movies across franchise collections with real-time UI updates.
- **Automated Metadata Waterfall Linkage (`MediaCollectionResolverService.php`)**: Automatically synchronizes movie collections with TMDb franchise parts and Wikipedia fallback indexing (`php artisan sync:movie-collections`, `php artisan backfill:movie-collections`).
- **Synchronous Cache Invalidation Across Operations**: Any collection mutation—whether via manual studio reassignment, automated acquisition, or library scanner indexing—instantly flushes cached views (`CollectionController::clearCache()`), ensuring that the `/collections` catalog and Franchise Management stay 100% in sync without waiting for cache TTL expiration.
- **Normalized Multilingual Genre Navigation**: Standardized genre extraction and filtering across `Collections/Index.vue` with seamless Arabic/English (`name_en`, `name_ar`, `slug`) fallbacks.

### 29. ✨ CreativeFlow UI/UX Design System

- **Pure Cinema Dark Mode (`hsl(222 47% 7%)`)**: Unified cinema-first dark surface palette with ambient top radial sheen (`AppAmbientBackground.vue`), `.cf-glass` / `.cf-glass-elevated` / `.cf-glass-popover` frosted surfaces, `.cf-field` inputs, `.cf-table-wrapper` tables, and `tabular-nums` alignment across telemetry and durations.
- **8 Dynamic Cinema Accents**: Instant theme switching (`cyan`, `red`, `amber`, `emerald`, `violet`, `rose`, `orange`, `blue`) wired directly into `--primary`, `--ring`, and `--sidebar-primary` CSS custom properties with zero-flash persistence.
- **Floating Glass Shell & Navigation**: Collapsible floating glass sidebar (`Sidebar.vue`) with icon-rail mode and pinned profile card, floating sticky header (`Navbar.vue`) with global `Ctrl+K` / `⌘K` live search (`LiveSearchDropdown.vue`), `MobileBottomNav.vue`, and RTL-aware `MobileMenuDrawer.vue`.
- **Accessible Primitives & Motion**: Built on `reka-ui` (`Dialog`, `Tooltip`), `vue-sonner` stacked HUD toasts (`GlobalToaster.vue`), GPU-composited RTL-aware `.cf-shimmer` skeletons (`CinemaSkeleton.vue`), `PageBanner`, `FilterPills`, `ConfirmModal`, and `MotionPage` / `MotionList` transitions.

### 30. 🔐 Multi-Profile PIN Authentication & Parental Controls

- **Theatrical Profile Selector & PIN Pad (`Auth/Login.vue`, `PinPad.vue`)**: Netflix/Plex-style household profile picker with keyboard and touch-friendly PIN entry, quick profile switching, and session token persistence (`AuthController`).
- **Admin User Management (`Users/Index.vue`, `UserManagementController`)**: Protected by `EnsureAdmin` middleware for creating and editing household profiles, customizing avatars, resetting PINs, and enforcing self-delete / last-admin safeguards.
- **Parental Controls & Kids Mode (`ParentalControlService`)**: Per-profile Kids mode toggle, MPAA age rating caps (`G`, `PG`, `PG-13`, `R`, `NC-17`), and blocked genre enforcement across catalog queries and playback.

---

## 🚀 Quick Start & Installation

### 1. Prerequisites

- **PHP 8.2+** with extensions: `pdo_sqlite`, `fileinfo`, `curl`, `mbstring`, `openssl`.
- **Node.js 20+** and **npm 10+**.
- **Composer 2.x**.
- **FFmpeg & FFprobe 6.x / 7.x** (detected from PATH or Herd).

### 2. Setup Commands

```bash
# 1. Clone repository
git clone https://github.com/mr-creative-hmh/creative-media-hub.git
cd creative-media-hub

# 2. Install PHP and JS dependencies
composer install
npm install

# 3. Environment & Key Generation
cp .env.example .env
php artisan key:generate

# 4. Database Initialization & Schema Migration
touch database/database.sqlite
php artisan migrate

# 5. Build Assets & Start Server
npm run build
php artisan serve
```

---

## 🧪 Testing & Verification

Creative Media Hub comes with a test suite covering parsers, streaming responses, and metadata cascades.

```bash
# Run all automated tests
php artisan test

# Verify frontend assets compilation
npm run build
```

---

## 🚀 1-Click Launching & LAN Streaming Server (`Start-CreativeMediaHub.bat`)

Launch Creative Media Hub with one click for zero-overhead local and home network cinema streaming:

```bat
:: Double-click to start
Start-CreativeMediaHub.bat
```

- **Zero-Bloat Native Architecture**: Runs directly on PHP 8.2+ and Vite without heavy Electron browser bundling, eliminating high RAM and CPU usage.
- **Automatic Browser Launch**: Automatically opens `http://127.0.0.1:8088` in your default web browser or standalone PWA window.
- **Home Network LAN Accessibility**: Access your complete cinema library from any device on your local network (smartphones, tablets, Smart TVs, laptops) using your machine's local IP (e.g., `http://192.168.1.xxx:8088`).

---

## 👨‍💻 Author & Lead Architect

**Eng. Hasan Mohammad Hasan**

- GitHub: [@mr-creative-hmh](https://github.com/mr-creative-hmh)
- Project: [Creative Media Hub](https://github.com/mr-creative-hmh/creative-media-hub)

---

## 📜 License

Creative Media Hub is open-source software licensed under the **[MIT License](LICENSE)**.
