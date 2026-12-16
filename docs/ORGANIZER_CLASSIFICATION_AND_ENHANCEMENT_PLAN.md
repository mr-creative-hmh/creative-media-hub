# Disk Organizer — Genre Classification Overhaul, Compact Offline Catalog & Feature Enhancement Plan

> **Status**: Finalized draft (v3) awaiting user approval (no implementation started)  
> **Skills Applied**: `laravel-best-practices`, `inertia-vue-development`, `tailwindcss-development`, `wayfinder-development`, `testing-best-practices`, `architect-review`, `ux-audit`, `ux-review`, `writing-plans`, `planning-with-files`

---

## 1. Forensic Root-Cause Analysis (Why Movies Land in `Action` & Series Folders Duplicate)

Auditing `PhysicalOrganizerService.php`, `ZeroKeyGenreClassifierService.php`, `MediaCollectionResolverService.php`, `DiskOrganizerController.php`, `LibraryMasterIndexService.php`, `VirtualLibraryScannerService.php`, the Organizer Vue components, and the live library (`748` indexed movies; `102` currently in `Movies/Action/`; `72` series using year-range folders) uncovered **7 root causes**:

1. **Unindexed / newly downloaded movies NEVER fetch online genres, language, or country during Dry-Run planning (`PhysicalOrganizerService::generatePlanItem`, lines 563–623)**
    - When organizing a folder (e.g. `D:/Downloads`) containing films not yet in `media_items`, `$dbMovie` is `null` and `$file['genres']` is `[]`.
    - Even though `MediaCollectionResolverService::resolveCollection()` queries `LibraryMasterIndexService` and TMDb/OMDb/Wikipedia for collections, it **discards** the movie's `genres`, `original_language`, `origin_country`, `release_year`, and `tmdb_id`.
    - `ZeroKeyGenreClassifierService::resolveDominantGenre()` receives empty genres (`[]`) and no language/country metadata, fails to match its hardcoded title list or literal title-word regexes, and hits **line 578: `return 'Action';`** — dumping almost every new movie into `Movies/Action/`.

2. **Existing offline Master Index is tiny, missing genres, and stored as heavy JSON**
    - `storage/app/metadata-index/movies_master_index.json` (`4.1 MB`) only contains `707` already-owned movies and **does not even store `genres`, `original_language`, or `origin_country`**.
    - `popular_cache.json` (`1.6 MB`) only holds `300` movies and `200` series, while `series_master_index.json` is `14.8 MB` of JSON parsed into PHP memory.

3. **`normalizeToCanonical()` also silently defaults unknown genres to `'Action'` (`ZeroKeyGenreClassifierService.php`, line 677)**
    - Any unmapped genre (`TV Movie`, `Sport`, `Film-Noir`, `Short`, `News`, etc.) silently becomes `'Action'`.
    - Compound genres like `Sci-Fi & Fantasy` hit `fantas` before `sci`, and `Action & Adventure` hits `adventur` before `action`.

4. **Database metadata is dropped between DB lookup and classifier — plus loose title matching & missing virtual-mode fields**
    - Even when `$dbMovie` exists in `media_items`, `PhysicalOrganizerService::generatePlanItem()` does not forward `original_language`, `origin_country`, or `original_title` into `$parsed`, so `isArabic()` and `isIndian()` cannot use authoritative DB metadata.
    - `PhysicalOrganizerService::resolveCachedMovie()` (lines 209–212) uses a loose `LIKE "%{$cleanTitle}%"` without exact-title or release-year priority, risking false cross-matches on short titles (e.g. _Up_, _It_, _Her_, _Us_, _Prey_).
    - `PhysicalOrganizerService::startPlanJob()` virtual mode (lines 827–863) and `DiskOrganizerController::loadFromVirtualLibrary()` omit `genres`, `original_language`, `origin_country`, `original_title`, `tmdb_id`, and `imdb_id`.

5. **False-positive substring/keyword matches & unweighted genre ranking inside `ZeroKeyGenreClassifierService`**
    - Hardcoded English keywords misclassify unrelated Western titles: `'holiday'` (_The Holiday_ → `Indian`), `'zero'` (_Zero Dark Thirty_ → `Indian`), `'fan'` (_Fanboys_ → `Indian`), `'kick'` (_Kick-Ass_ → `Indian`), `'goodnight'` (_Goodnight Mommy_ → `Arabic`), `'kill'` (_Kill Bill_ → `Horror`), `'dead'` (_Dead Poets Society_ → `Horror`), `'heart'` (_Braveheart_ → `Romance`).
    - Prefix matching (`str_starts_with`) misclassifies titles like _Smiley Face_ (`smile` → `Horror`) and _Nobody Wants This_ (`nobody` → `Action`).
    - When `existingGenres` is present (lines 555–562), the classifier blindly skips `Drama` and `Action` and picks the first remaining genre in arbitrary database `genres.id` order instead of TMDb/IMDb billing order or a specificity matrix.
    - Live evidence in `Movies/Action/`: **18 of 102 movies (17.6%)** do not even have `Action` in their TMDb genres in the database (including _A Simple Favor_ `[Thriller, Comedy, Mystery]`, _Verity_ `[Mystery, Thriller]`, _UNABOMBER_ `[Drama, Crime, Thriller]`, _Heart of the Beast_ `[Adventure, Thriller]`, _Transformers One_ `[Animation, Sci-Fi, Adventure, Family]`, plus unindexed 2026 titles with `db_genres: []`).

6. **Additional Organizer bugs discovered during audit**
    - **Zero classification transparency**: Dry-Run rows expose no `classification_source`, `confidence`, `needs_review`, or `genre_candidates`.
    - **Broken Dry-Run status filters (`OrganizerDryRunStep.vue`, lines 51–62)**: Backend emits `'ready'`, `'identical'`, `'collision_exists'`, while frontend filters check `'conflict'`, `'warning'`, `'skipped'` — causing filter pills to show 0 rows.
    - **Missing regional/fallback genres in modals**: `OrganizerItemCorrectionModal.vue` and `OrganizerBatchCorrectionModal.vue` omit `'Arabic'`, `'Indian'`, and `'Uncategorized'` from `commonGenres`.
    - **Unwired Conflict Strategy (`PhysicalOrganizerService::moveOrCopyFile`, lines 1582–1592)**: `OrganizerConfigStep.vue` offers `skip` / `overwrite` / `rename` / `keep_higher_quality`, yet execution ignores the setting and always appends ` (1)`.

7. **Series Year-Range Folder Duplication & Stranded Old Seasons (`PhysicalOrganizerService.php` lines 142–163, 532–538, 2022–2033; `VirtualLibraryScannerService.php` lines 857–871)**
    - `PhysicalOrganizerService::resolveSeriesYearString()` (lines 142–163) switches from `"2024"` to `"2024 - 2026"` as soon as a series gains `end_year` or a later episode `air_date` (currently **`72` series** in the live library already use year-range folders).
    - `PhysicalOrganizerService::generatePlanItem()` (lines 532–538) then calculates the destination under a **brand-new folder** `TV Shows/Show Name (2024 - 2026)/Season 02/...` without detecting that `TV Shows/Show Name (2024)` already exists on disk!
    - Executing the plan creates `Show Name (2024 - 2026)/Season 02/` alongside the old `Show Name (2024)/Season 01/`, while `updateDatabasePath()` (lines 2022–2033) updates `series.folder_path` to `(2024 - 2026)` — leaving Season 01 files physically stranded in `(2024)` and old `episodes.file_path` / `subtitles.file_path` still pointing to `(2024)`.
    - Meanwhile, `VirtualLibraryScannerService::syncSeriesEpisode()` (lines 857–871) checks `if (empty($series->end_year) && $endYear)` (line 866) — so if a 3rd season advances `2024 - 2025` → `2024 - 2026`, `end_year` is never updated, and it never auto-relinks old episode/subtitle paths when a main series folder is renamed.

---

## 2. Compact Indexed Offline Catalog (`offline_catalog.sqlite`) + API Key Power + Manual-Match Preservation

To make the Organizer fast and accurate **even completely offline**—while getting full value from your already-configured **TMDb (`tmdb_api_key`) and OMDb/IMDb (`omdb_api_key`) API keys** (`has_tmdb_key: true`, `has_omdb_key: true` verified in `AppSetting`)—we introduce a dedicated, lean SQLite reference database at `storage/app/metadata-index/offline_catalog.sqlite` (kept separate from `database/database.sqlite` so app backups remain small and the catalog can be updated independently).

### Schema, Aliasing & Performance Profile

- **`catalog_titles` table** (lean indexed rows; no plot synopses, cast lists, or poster URLs):
    - `id` (INTEGER PK), `media_type` (`'m'` | `'s'`), `imdb_id` (TEXT, UNIQUE/indexed), `tmdb_id` (INTEGER, UNIQUE/indexed)
    - `title` (TEXT), `original_title` (TEXT, nullable)
    - `slug` (TEXT — normalized lowercase ASCII key), `original_slug` (TEXT, nullable)
    - `release_year` (INTEGER, nullable), `end_year` (INTEGER, nullable — supports offline Series year-range checks like `2020 - 2025`)
    - `original_language` (TEXT, 2-char ISO, nullable), `origin_country` (TEXT, nullable)
    - `genres` (TEXT — compact ordered CSV e.g. `"Comedy,Romance"` or `"Animation,Family,Adventure"`)
    - `collection_id` (INTEGER, nullable — FK to tiny `catalog_collections` table), `rating` (REAL, nullable), `popularity` (REAL / vote weight)
    - `is_pinned` (INTEGER DEFAULT 0 — **protects user manual matches & Organizer overrides from ever being overwritten**)
    - `source` (`'local_manual'` | `'local'` | `'tmdb'` | `'omdb'` | `'imdb'`), `updated_at` (INTEGER epoch)
- **`catalog_aliases` table** (`id`, `catalog_title_id`, `media_type`, `alias_slug` — indexed on `(media_type, alias_slug)`):
    - Stores `original_title`, `title_ar`, custom titles, and **sanitized filename stems** from manually matched library files (even when a file's disk name differs from its official TMDb/IMDb title).
- **Indexes**:
    - `idx_type_slug_year (media_type, slug, release_year)`
    - `idx_type_orig_slug_year (media_type, original_slug, release_year)`
    - `idx_tmdb_id (media_type, tmdb_id)`, `idx_imdb_id (imdb_id)`, `idx_alias (media_type, alias_slug)`
- **Size & Speed**:
    - **~80,000–120,000 movies & TV series** ≈ **12–18 MB** on disk (**~4–6 MB** compressed) — smaller than the existing `series_master_index.json` (`14.8 MB`)!
    - Indexed B-Tree lookup = **< 0.2 ms per item** with **< 1 MB RAM** (zero giant JSON parsing).

### 3 Synergistic Data Sources & Non-Destructive Manual-Match Preservation

1. **IMDb Official Public Non-Commercial Datasets (`datasets.imdbws.com/title.basics.tsv.gz` + `title.ratings.tsv.gz`)**:
    - Zero-API-key baseline imported via streaming gzip reader (chunked `5,000`-row transactions in ~15–25s, filtered by configurable `--min-votes=200`).
    - Seeds ~80,000–120,000 movies & series with `imdb_id`, primary/original titles, `release_year`, `end_year`, official ordered genres, `rating`, and `numVotes`.
2. **Active TMDb & OMDb/IMDb API Keys (`tmdb_api_key` + `omdb_api_key` — Both Configured)**:
    - **TMDb API Pack**: Pooled batch sync fetches Popular, Top-Rated, Recent (2020–2026), **Arabic (`ar`)**, **Indian (`hi`/`ta`/`te`/`ml`/`kn`)**, **Animation (`16`)**, franchise collections (`belongs_to_collection`), `original_language`, `origin_country`, `title_ar`, and TV `first_air_date` / `last_air_date` / `status`.
    - **OMDb / IMDb API Tier**: Used as an authoritative online second tier (right after TMDb) during live planning, "Identify via TMDb/OMDb", and targeted catalog backfill whenever TMDb misses a title or lacks `genres`/`imdb_id`/`year_range`—bringing in IMDb's ordered genres, `Language`, `Country`, `imdbRating`, and series run years (`YYYY–YYYY`).
    - **Write-Through Self-Learning Cache**: Every online TMDb/OMDb lookup during planning or scanning automatically upserts into `offline_catalog.sqlite` so the offline catalog continuously improves on real-world downloads.
3. **Manual-Match Preservation, Pinning & Owned Library Enrichment (`--source=local`)**:
    - Many items in your library were matched manually and do not match TMDb 1:1. Syncing `media_items` + `series` into `offline_catalog.sqlite`:
        - Marks manual overrides / items without exact TMDb parity as **`source = 'local_manual'`, `is_pinned = 1`**, AND indexes their **filename stems + `original_title` + `title_ar`** inside `catalog_aliases`.
        - **Strict Non-Destructive Merge Rule**: IMDb, TMDb, and OMDb sync passes **NEVER overwrite or delete rows with `is_pinned = 1`**, and Tier 2 lookups prefer `is_pinned = 1` rows first.
        - **Missing-Genre Auto-Improvement**: Non-pinned owned library items that have empty DB genres (like the `19` zero-genre indexed movies) are automatically matched against `offline_catalog.sqlite` / TMDb / OMDb to supply genres both during Organizer planning and via optional `--backfill-db` enrichment.
        - Whenever you manually override a genre or pick a match in the Organizer UI, it immediately upserts & pins (`is_pinned = 1`) that title + filename alias in `offline_catalog.sqlite` for future runs.

### Hybrid 5-Tier Resolution Waterfall

1. **Tier 1 — Owned Library DB (`media_items` / `series`)** (`< 0.2 ms`, offline; exact/normalized title + year priority)
2. **Tier 2 — Indexed Offline Catalog (`offline_catalog.sqlite`)** (`< 0.2 ms`, offline; `is_pinned` & `catalog_aliases` first, then `imdb_id`/`tmdb_id`, `(type, slug, year ±1)`, `(type, original_slug, year ±1)`, or highest-popularity `(type, slug)`)
3. **Tier 3 — Online Waterfall (`TMDb API Key` → `OMDb/IMDb API Key` → `Wikipedia`)** (single shared cached call reused for genres, language, country, collection, and TV end-year; writes result straight into `offline_catalog.sqlite`)
4. **Tier 4 — Existing Parent Folder Canonical Genre Hint & Cleaned Exact Franchise Map** (`< 0.1 ms`, offline)
5. **Tier 5 — Honest Configurable Fallback** (`Uncategorized` by default — never silently `Action`), flagged `confidence: 'low'` & `needs_review: true`

---

## 3. Multi-Genre Resolution (Films & Series) & Truly Unmatched Fallback

Movies and TV series usually carry 2–5 genres (e.g., `["Drama", "Crime", "Thriller"]` or `["Animation", "Science Fiction", "Adventure", "Family"]`). Instead of dropping into `Action` or blindly picking the first alphabetically sorted DB tag, the new classifier runs a transparent, deterministic **3-Step Pipeline** for both **Movies** and **TV Series**:

### Step 1 — Regional & Format Dominance Gate (User-Configurable)

Checked first (with toggleable preferences on Step 1):

1. **Arabic**: Authoritative `original_language === 'ar'`, Arab `origin_country` (`EG, SA, LB, SY, AE, KW, MA, TN, DZ, JO, IQ`), or Unicode Arabic script → **`Arabic`** (Movies) / **`TV Shows/Arabic Series`** (Series).
2. **Indian**: Authoritative `original_language` in `hi, ta, te, ml, kn, bn, mr, gu, pa` or `origin_country === 'IN'` → **`Indian`**.
3. **Animation**: Authoritative `Animation` genre from DB / Offline Catalog / TMDb / OMDb — evaluated **before** franchise overrides so animated entries in live-action franchises (like _Transformers One_) stay in **`Animation`**.

### Step 2 — Weighted Multi-Genre Primary Scoring (Most Acceptable / Authoritative Genre)

When a film or series is not routed by Step 1 and has multiple genres, every candidate genre is normalized (including Series compound tags such as `Sci-Fi & Fantasy` → `Science Fiction` / `Fantasy`, `Action & Adventure` → `Action` / `Adventure`, `War & Politics` → `War` / `Drama`) and scored:

$$\text{Score}(g_i) = \text{PositionWeight}(i) + \text{SpecificityBonus}(g_i)$$

- **Position Weight (Respects TMDb / IMDb Official #1 Billing Order)**:
    - Genre `#1`: **`+100`** | Genre `#2`: **`+70`** | Genre `#3`: **`+45`** | Genre `#4+`: **`+20`**
- **Specificity Bonus (Prevents Overly Broad Umbrella Tags from Hiding a Film's Core Identity)**:
    - **`+35` (High Identity)**: `Horror`, `Science Fiction`, `Fantasy`, `Documentary`, `Western`, `War`, `History`, `Music`, `Crime`, `Mystery`, `Comedy`, `Romance`, `Family`
    - **`+15` (Focused Action/Tension)**: `Thriller`, `Adventure`, `Action`
    - **`+0` (Umbrella Tag)**: `Drama` (still wins cleanly whenever `Drama` is `#1` vs `#2 Thriller/Action`, or when `Drama` is the sole/dominant identity!)

**Worked Examples (Both Films & Series)**:

| Title                | Ordered Input Genres                    | Top Scores                                          | Winning Primary Genre                  | 1-Click Alternate Chips in Dry-Run |
| -------------------- | --------------------------------------- | --------------------------------------------------- | -------------------------------------- | ---------------------------------- |
| _Transformers One_   | Animation, Sci-Fi, Adventure, Family    | Step 1 Animation Gate                               | **Animation**                          | Sci-Fi, Adventure, Family          |
| _John Wick_          | Action, Thriller, Crime                 | Action `115`, Crime `80`, Thriller `85`             | **Action**                             | Thriller, Crime                    |
| _A Simple Favor_     | Thriller, Comedy, Mystery               | Thriller `115`, Comedy `105` (if Comedy #1 → `135`) | **Thriller / Comedy** (never `Action`) | Comedy, Mystery                    |
| _Verity_             | Mystery, Thriller                       | Mystery `135`, Thriller `85`                        | **Mystery**                            | Thriller                           |
| _UNABOMBER_          | Drama, Crime, Thriller                  | Crime `105`, Drama `100`, Thriller `60`             | **Crime**                              | Drama, Thriller                    |
| _Dead Poets Society_ | Drama                                   | Drama `100`                                         | **Drama**                              | —                                  |
| _Heart of the Beast_ | Adventure, Thriller                     | Adventure `115`, Thriller `85`                      | **Adventure**                          | Thriller                           |
| _The Holiday_        | Comedy, Romance                         | Comedy `135`, Romance `105`                         | **Comedy**                             | Romance                            |
| _Dark_ (Series)      | Mystery, Sci-Fi & Fantasy, Drama, Crime | Mystery `135`, Sci-Fi `105`                         | **Mystery**                            | Science Fiction, Crime, Drama      |

Additionally, the classifier returns **`genre_candidates[]`** (ordered by score) so in Dry-Run you can override any multi-genre movie to its `#2` genre (e.g. `Crime` → `Drama`) with a single click, and optionally pin that choice into `offline_catalog.sqlite`.

### Step 3 — Truly Unmatched Fallback (`Uncategorized` + Review Surface)

- Only runs if Owned DB, Offline SQLite Catalog, TMDb, OMDb/IMDb, Wikipedia, Parent Folder Hint, and Exact Title Map all return zero genres.
- Routes to the configurable `organizer_default_fallback_genre` setting (default: **`Uncategorized`**, optionally settable to `Drama` or any canonical genre).
- Tagged `confidence: 'low'` and `needs_review: true` so every uncategorized file surfaces under a dedicated **"Needs Review (N)"** filter pill in Dry-Run where you can either select its genre manually (as you do today) OR click **"Identify via TMDb/OMDb"**.

---

## 4. Smart Series Year-Range Folder Evolution & Scanner Self-Healing

When a tracked series previously had 1 season in `TV Shows/Show Name (2024)/Season 01/...` and later gains a Season 2 from a new year (e.g. `2026`), the Organizer must **evolve the existing main folder** instead of creating a duplicate `Show Name (2024 - 2026)` folder alongside the old one:

1. **Effective Series Year-Range Calculation (`PhysicalOrganizerService`)**:
    - Computes `$minYear = $dbSeries->release_year` and `$maxYear = max($dbSeries->end_year, max episode air_date year, TMDb/OMDb last_air_date year, incoming episode/season year)`.
    - Produces `Show Name (2024)` when single-year, or `Show Name (2024 - 2026)` when `$maxYear > $minYear`.
2. **Existing Main Series Folder Detection at Plan Time (`SeriesFolderEvolutionService`)**:
    - Inspects `$dbSeries->folder_path` AND scans sibling folders in the same series root (`TV Shows/` or `TV Shows/Arabic Series/`) matching the same normalized series title with an older year suffix (`^Show Name\s*\((\d{4})(?:\s*-\s*\d{4})?\)$`).
    - When `existingFolder` (`Show Name (2024)`) differs from `targetSeriesFolder` (`Show Name (2024 - 2026)`), instead of silently planning a brand-new folder, it attaches a **`series_folder_migration`** plan directive:
        - `old_folder`, `new_folder`, `series_id`, `affected_seasons_count`, `affected_episodes_count`, `affected_subtitles_count`.
    - Surfaced in the Dry-Run UI as a clear **"Folder Year-Range Evolution: `(2024)` → `(2024 - 2026)` (moving N existing episodes & subtitles)"** badge/banner.
3. **Atomic Main Folder Rename/Merge + Full Old-Season DB Rewrite on Execution**:
    - Executes **once per series before moving any new Season 02 episodes**:
        1. If `$newFolder` does not yet exist on disk, atomically renames `$oldFolder` → `$newFolder` (`@rename` instant on same NTFS drive, keeping all existing `Season 01` files, artwork, and subtitles intact inside).
        2. If both `$oldFolder` and `$newFolder` already exist (partial split), safely merges all existing `Season XX` folders and companion files from `$oldFolder` into `$newFolder` without overwriting existing files, then cleans up empty `$oldFolder`.
        3. Inside a single DB transaction: updates `series.folder_path` and `series.end_year`, and rewrites **all** existing `episodes.file_path`, external `subtitles.file_path`, and `embedded:<idx>:<path>` paths from `$oldFolder/...` → `$newFolder/...` (with `Season` paths remaining intact under the renamed main folder).
        4. Records the main-folder rename inside `OrganizerRunHistoryService` so 1-click Undo reverses both the new episodes and the main folder rename safely.
    - New Season 02 episodes then move cleanly straight into `Show Name (2024 - 2026)/Season 02/...`.
4. **Scanner Self-Healing Fallback (`VirtualLibraryScannerService::syncSeriesEpisode()`)**:
    - Fixes line 866 (`if (empty($series->end_year) && $endYear)`) so `$endYear > (int) $series->end_year` also advances `end_year` when Season 3/4 extends a multi-year run (`2024 - 2025` → `2024 - 2026`).
    - When the scanner detects that an incoming episode's resolved `$seriesFolderNorm` changed from a matched `$series->folder_path` whose old folder no longer exists on disk (`! is_dir($oldFolder)`), it runs the shared relinking helper to rewrite all old `episodes.file_path` and external/`embedded:` `subtitles.file_path` from `$oldFolder/` → `$seriesFolderNorm/` so old seasons are **always** pointed to the new folder automatically — zero stale paths or duplicate `Series` rows.
5. **Duplicate / Split Series Folder Audit & 1-Click Merger**:
    - Included inside the unified Library Audit (`php artisan organizer:audit-library` + UI audit panel): detects any already-split sibling folders on disk (e.g. `Show (2024)` + `Show (2024 - 2026)` co-existing) and plans/executes a clean merge + DB relink.

---

## 5. Phased Implementation Plan

### Phase 1 — Compact Offline SQLite Catalog (`offline_catalog.sqlite`) & Non-Destructive Sync Pipeline

- [x] **1.1** Create `app/Services/Metadata/OfflineCatalogService.php`:
    - Manages dedicated SQLite connection (`storage/app/metadata-index/offline_catalog.sqlite`, WAL mode, B-Tree indexed schema `catalog_titles` + `catalog_aliases` + `catalog_collections` + `catalog_meta`).
    - Ultra-fast lookup API: `lookupMovie(string $title, ?int $year = null, ?int $tmdbId = null, ?string $imdbId = null, ?string $filenameStem = null): ?array` and `lookupSeries(...)` prioritizing `is_pinned = 1` & `catalog_aliases`, then ID match, `(type, slug, year ±1)`, `(type, original_slug, year ±1)`, and highest-popularity `(type, slug)`.
    - Non-destructive `upsertTitle(array $data, bool $respectPinned = true): void` + `pinManualMatch(...)` + `getStats(): array` (movies, series, pinned manual count, collections, file size bytes, last sync timestamps).
- [x] **1.2** Create `app/Console/Commands/SyncOfflineCatalogCommand.php` (`php artisan organizer:sync-offline-catalog`):
    - `--source=all|imdb|tmdb|omdb|local` (default `all`), `--min-votes=200`, `--tmdb-pages=20`, `--backfill-db` (optional DB enrichment for zero-genre library items).
    - Streaming IMDb gzip TSV reader (constant low memory, `5,000`-row chunked transactions).
    - Pooled TMDb API Pack (using `tmdb_api_key`) + OMDb/IMDb enrichment (using `omdb_api_key`) for missing regional/genre/series-year-range entries.
    - Local Library Pinning Sync: imports owned `media_items` + `series`, preserves & pins manual matches (`is_pinned = 1` + filename-stem `catalog_aliases`), and guarantees bulk online syncs never overwrite pinned entries.
- [x] **1.3** Add API endpoints `GET /api/organizer/offline-catalog/status` and `POST /api/organizer/offline-catalog/sync`.
- [x] **1.4** Add PHPUnit tests (`tests/Unit/OfflineCatalogServiceTest.php`, `tests/Feature/OfflineCatalogApiTest.php`) covering schema creation, streaming TSV import, alias & slug/year/original-title lookups, `is_pinned` protection during IMDb/TMDb overwrite attempts, write-through upsert, and stats.
- [x] **1.5** Run Pint, PHPStan, `npm run check`, `npm run types:check`, full `php artisan test --compact`, `npm run build`, commit & push Phase 1.

---

### Phase 2 — Metadata-Backed Multi-Genre Classification Engine Overhaul

- [x] **2.1** Create `app/Services/Organizer/OrganizerMetadataResolverService.php`:
    - Orchestrates the 5-tier Hybrid Waterfall (Owned DB → `OfflineCatalogService` → single shared cached `TMDb` → `OMDb/IMDb` → `Wikipedia` lookup with write-through to `offline_catalog.sqlite` → parent folder canonical genre hint).
    - Reuses resolved `belongs_to_collection` data with `MediaCollectionResolverService` so zero duplicate online API calls happen per movie.
- [x] **2.2** Overhaul `app/Services/Organizer/ZeroKeyGenreClassifierService.php`:
    - Add `classify(string $title, ?string $collection = null, array $existingGenres = [], array $parsed = []): array` returning:
      `['primary' => string, 'all' => string[], 'genre_candidates' => array, 'source' => string, 'confidence' => 'high'|'medium'|'low', 'needs_review' => bool, 'reason' => string]` (keeping `resolveDominantGenre()` backwards-compatible).
    - **Fix Regional & Animation Priority**: Rely on authoritative `original_language` / `origin_country` / Unicode Arabic script first; remove dangerous generic English words (`holiday`, `zero`, `fan`, `kick`, `goodnight`, `the suit`, `maryam`, `mariam`) from keyword lists, replace `str_starts_with` with exact normalized title equality, and evaluate `Animation` before franchise overrides.
    - **Implement Weighted Multi-Genre Scoring**: Exact `PositionWeight(i) + SpecificityBonus(g)` formula for both films and TV series (properly handling `Sci-Fi & Fantasy`, `Action & Adventure`, `War & Politics`, `TV Movie`, `Sport`), returning ranked `genre_candidates`.
    - **Eliminate Silent `'Action'` Fallback**: Route truly unmatched files to `organizer_default_fallback_genre` (`Uncategorized` by default), tagged `confidence: 'low'` & `needs_review: true`.
- [x] **2.3** Wire `OrganizerMetadataResolverService` into `PhysicalOrganizerService::generatePlanItem()`, fix `resolveCachedMovie()` loose `LIKE` matching (exact normalized title + release year priority before partial match), enrich `startPlanJob()` virtual mode & `DiskOrganizerController::loadFromVirtualLibrary()` with `genres`, `original_language`, `origin_country`, `original_title`, `tmdb_id`, and `imdb_id`.
- [x] **2.4** Add comprehensive tests (`tests/Unit/ZeroKeyGenreClassifierTest.php`, `tests/Feature/OrganizerClassificationTest.php`) covering offline SQLite classification, pinned manual-match precedence, TMDb + OMDb write-through, multi-genre weighted scoring for films & series, false-positive regressions (_The Holiday_, _Zero Dark Thirty_, _Kill Bill_, _Transformers One_, _A Simple Favor_, _Verity_, _UNABOMBER_, _Dead Poets Society_, _Heart of the Beast_), and honest `Uncategorized` fallback.
- [x] **2.5** Run full CI suite, commit & push Phase 2.

---

### Phase 3 — Series Year-Range Evolution, Conflict Resolution, Undo Journal & Unified Library Audit

- [x] **3.1** Create `app/Services/Organizer/SeriesFolderEvolutionService.php` and wire into Dry-Run & Execution + Scanner:
    - Detect existing series folder on disk (`Show (2024)` or `Show (2024 - 2025)`) vs new target year-range (`Show (2024 - 2026)`), emit `series_folder_migration` metadata in Dry-Run, atomically rename/merge main series folder before moving new episodes, and rewrite `series.folder_path`, `series.end_year`, all `episodes.file_path`, and all external & `embedded:` `subtitles.file_path` in one DB transaction.
    - Fix `VirtualLibraryScannerService::syncSeriesEpisode()` (in `indexSeriesEpisode`) so `end_year` advances whenever `$endYear > (int) $series->end_year` and automatically relinks old episode/subtitle paths if a series folder was renamed externally.
- [x] **3.2** Wire `conflict_strategy` (`skip`, `rename`, `overwrite`, `keep_higher_quality`) end-to-end from `DiskOrganizerController::initExecution()` / `execute()` → `PhysicalOrganizerService::initExecution()` → `runNextExecutionBatch()` → `transferWithConflictStrategy()`.
- [x] **3.3** Add **Execution Undo / Rollback Journal** (`OrganizerRunHistoryService` storing last 10 run manifests in `storage/app/organizer-runs/`, recording both moved media/subtitle paths AND series main-folder renames):
    - Expose `GET /api/organizer/history` and `POST /api/organizer/runs/{runId}/undo` to safely reverse moves & folder renames and restore DB paths.
- [x] **3.4** Add **Unified Existing Library Audit** (`php artisan organizer:audit-library` + `GET /api/organizer/audit-library` + `POST /api/organizer/audit-library/merge-series`):
    - **Misclassified Movie Genre Audit**: Flags indexed movies whose disk genre folder disagrees with their authoritative multi-genre classification (e.g. non-Action films inside `Movies/Action/`) and builds a 1-click Dry-Run Plan to reorganize them.
    - **Already-Split Series Folder Audit**: Detects duplicate sibling series folders (`Show (2024)` + `Show (2024 - 2026)`) on disk and generates/executes a safe folder merge + DB relink plan.
- [x] **3.5** Add tests (`tests/Feature/SeriesFolderEvolutionTest.php`, `tests/Feature/OrganizerConflictAndUndoTest.php`), run full CI suite, commit & push Phase 3.

---

### Phase 4 — Organizer Studio UX Enhancements (Offline Catalog Card, Dry-Run Transparency, Inline Multi-Genre Picker & TMDb/OMDb Identify)

- [x] **4.1** Fix existing UI bugs:
    - Align `OrganizerDryRunStep.vue` status filter tabs with real backend statuses (`ready`, `collision_exists`, `identical`, `needs_review`).
    - Add `'Arabic'`, `'Indian'`, and `'Uncategorized'` to `commonGenres` in `OrganizerItemCorrectionModal.vue` and `OrganizerBatchCorrectionModal.vue`.
- [x] **4.2** Upgrade `OrganizerDryRunStep.vue`:
    - Add **Genre Distribution Summary Bar** (clickable genre pills + highlighted **"Needs Review (N)"** quick filter).
    - Display **Classification Source & Confidence Badges** (`Manual/Pinned`, `Offline Catalog`, `TMDb`, `OMDb/IMDb`, `DB`, `Folder`, `Fallback`) with tooltip showing ordered genres & scores.
    - Add **Inline Multi-Genre Quick-Picker** on each row so switching between candidate genres (or `Uncategorized` → any canonical genre) recalculates the destination path immediately.
    - Add **Series Year-Range Folder Evolution Banner/Pill** showing `(2024) → (2024 - 2026)` and the count of existing old-season episodes/subtitles that will automatically relink.
- [x] **4.3** Add **"Identify via TMDb / OMDb"** live search inside `OrganizerItemCorrectionModal.vue` (backed by `GET /api/organizer/identify`, which automatically writes & pins `is_pinned = 1` + filename alias into `offline_catalog.sqlite`).
- [x] **4.4** Upgrade `OrganizerConfigStep.vue` & `OrganizerExecutionStep.vue`:
    - Add **Offline Reference Catalog Card** (displays movies/series/pinned manual count, SQLite size in MB, API key status badges for TMDb & OMDb, last sync timestamps, and 1-click Sync triggers for IMDb Bulk / TMDb+OMDb Packs / Local Library Pinning).
    - Add **Classification Preferences** (Fallback Genre selector: `Uncategorized` / `Drama` / `Action`, Regional Priority toggles for `Arabic` / `Indian` / `Animation`, and Online Enrichment toggle for pure-offline runs).
    - Add **"Audit Library (Genres & Split Series)"** button on Step 1 and **Recent Runs & 1-Click Undo** card on Step 3.
    - Complete EN & AR (`en.json` / `ar.json`) translations and verify RTL/LTR + accessibility (`IconButtonLabelTest`).
- [x] **4.5** Run full CI suite (`pint`, `phpstan`, `npm run check`, `npm run types:check`, `php artisan test --compact`, `npm run build`), commit & push Phase 4.

---

## 6. Verification Criteria

- `php artisan organizer:sync-offline-catalog --source=all --min-votes=200` builds an indexed `offline_catalog.sqlite` (~12–18 MB) covering 80,000+ titles using IMDb datasets + active TMDb/OMDb keys + pinned local library matches with `< 1 ms` indexed lookup latency.
- Bulk IMDb/TMDb/OMDb syncs never overwrite `is_pinned = 1` manual library matches, and `catalog_aliases` resolves manually matched custom filenames cleanly offline.
- Multi-genre films and TV series deterministically resolve via `PositionWeight + SpecificityBonus` (putting e.g. _Transformers One_ → `Animation`, _A Simple Favor_ → `Thriller`/`Comedy`, _Verity_ → `Mystery`, _UNABOMBER_ → `Crime`, _Dead Poets Society_ → `Drama`, _The Holiday_ → `Comedy`) while routing genuinely unknown files to `Uncategorized` under **Needs Review**.
- Adding Season 2 (`2026`) to an existing `Show (2024)` series atomically renames the existing folder to `Show (2024 - 2026)`, moves Season 2 inside it, rewrites all old Season 1 `episodes.file_path`, `subtitles.file_path`, and `series.folder_path` rows cleanly, and keeps the scanner self-healed with zero duplicate folders.
- `keep_higher_quality`, `skip`, `rename`, and `overwrite` conflict strategies, Unified Library Audit (misclassified genres + split series folders), and 1-click Undo all work deterministically and pass PHPUnit tests.
- All CI checks (`pint`, `phpstan`, `vp check`, `vue-tsc --noEmit`, full `php artisan test --compact`, `npm run build`) pass with zero errors.
