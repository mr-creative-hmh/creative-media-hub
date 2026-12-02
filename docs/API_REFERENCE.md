# 📡 Creative Media Hub — REST & Streaming API Reference

> **Author**: Eng. Hasan Mohammad Hasan  
> **Repository**: [creative-media-hub](https://github.com/mr-creative-hmh/creative-media-hub)

---

## 1. Streaming & Playback Endpoints

### 1.1. Direct Stream (HTTP 206 Partial Content)

- **`GET /stream/movie/{id}`**  
  Streams a movie file directly using byte-range headers (`Range: bytes=0-`).
- **`GET /stream/episode/{id}`**  
  Streams a TV series episode file directly using byte-range headers.

### 1.2. On-The-Fly FFmpeg Remuxer

- **`GET /stream/remux/movie/{id}`**  
  Remuxes an unsupported container/codec (e.g. AVI, MKV, DTS) into fragmented MP4 on the fly and streams it immediately to the browser.
- **`GET /stream/remux/episode/{id}`**  
  Remuxes an episode on the fly into fragmented MP4.

### 1.3. Stream Management & Transcode Cache Status

- **`GET /api/stream/cache-status?file_path={path}`**  
  Checks if a background transcode cache file exists and returns its size and status.
- **`POST /api/stream/stop`**  
  Gracefully terminates any running FFmpeg sub-processes for a given client stream.

### 1.4. Subtitle WebVTT Stream & Container Demuxer

- **`GET /stream/subtitles/{id}?start={seconds}`**  
  Streams WebVTT cues for an external subtitle file (`.srt`/`.vtt`) or dynamically extracts embedded tracks (`embedded:{stream_index}:{video_path}`) from MKV/MP4 containers via FFmpeg.
    - **Parent Fallback**: If the stored video path has moved, automatically falls back to parent `subtitlable` file on disk.
    - **Self-Healing**: Automatically repairs stale database path records on stream.
    - **Timestamp Offset**: Shifts cue timings by `start` seconds when seeking during remux playback.
    - **Response**: `text/vtt; charset=utf-8` clean UTF-8 cues.

---

## 2. Metadata & Fix Match Studio Endpoints

### 2.1. Live Metadata Search

- **`GET /api/media/search-metadata?query={title}&year={year}`**  
  Searches online providers (TMDb, OMDb, etc.) for movie metadata candidates.
- **`GET /api/series/search-metadata?query={title}&year={year}`**  
  Searches online providers for TV series metadata candidates.

### 2.2. Fix Match & Manual Update

- **`POST /api/media/{id}/fix-match`**  
  Applies selected metadata candidate (title, Arabic title, TMDb ID, poster, backdrop, rating, overview) to the movie record.
- **`POST /api/series/{id}/fix-match`**  
  Applies selected metadata candidate to the TV series record.
- **`POST /api/media/{id}/update-metadata`**  
  Saves manual metadata edits made by the user.

### 2.3. Direct ID Lookup & 1-Click Utilities

- **`POST /api/metadata/lookup-id`**  
  Fetches full metadata by exact TMDb numeric ID (`27205`), IMDb ID (`tt1375666`), or direct TMDb/IMDb URLs, updates the local database model, caches high-res artwork, and syncs genres and seasons.
    ```json
    {
        "id": 1,
        "type": "movie",
        "external_id": "27205"
    }
    ```
    **Response:**
    ```json
    {
      "success": true,
      "message": "Metadata updated successfully from TMDb",
      "media": { "id": 1, "title": "Inception", "title_ar": "استهلال", ... },
      "details": { ... }
    }
    ```
- **`POST /api/metadata/{type}/{id}/reparse`**  
  Re-parses the file/folder name using the latest `SceneNameParserService` rules and re-enriches metadata.
- **`POST /api/metadata/{type}/{id}/convert-type`**  
  1-Click conversion: converts an accidental Series to Movie or Movie to Series.

### 2.4. FixMatch Collection Studio

- **`GET /api/fix-match/collections`**  
  Retrieves all unique movie and franchise collections across the library with item counts, external TMDb collection IDs, and sources.
  **Response:**
    ```json
    {
        "success": true,
        "collections": [
            {
                "name": "Bad Boys Collection",
                "id": "9443",
                "source": "tmdb",
                "count": 4
            }
        ]
    }
    ```
- **`POST /api/fix-match/collection`**  
  Assigns, modifies, or detaches a collection from a media item (`movie` or `series`). Supports creating new collections, linking TMDb IDs, and optional automated physical disk directory relocation.
    ```json
    {
        "media_id": 12,
        "media_type": "movie",
        "collection_mode": "existing",
        "existing_collection_name": "Bad Boys Collection",
        "collection_external_id": "9443",
        "collection_source": "tmdb",
        "reorganize_folder": true
    }
    ```

---

## 3. Subtitles API Endpoints

### 3.1. Subtitle Search & Ingestion

- **`GET /api/subtitles/search?media_id={id}&type={movie|series}&lang={ar|en}`**  
  Searches real online providers (SubDL and OpenSubtitles v3 via Cinemeta IMDb lookup) for subtitles matching the title or IMDb ID.
- **`POST /api/subtitles/download`**  
  Downloads, decompresses (.gz / .zip), normalizes encoding (CP1256 / UTF-8), saves adjacent to the video file, and registers the subtitle track in the database.
- **`GET /stream/subtitles/{id}`**  
  Serves WebVTT subtitle track with proper `Content-Type: text/vtt`.

### 3.2. Subtitle Health Checker & Normalizer

- **`POST /api/subtitles/check`**  
  Scans directories for subtitles, detects dialogue languages, removes corrupt stubs, and standardizes file extensions.
    ```json
    {
        "fix": true,
        "dry_run": false,
        "delete_invalid": true,
        "path": "C:/Media"
    }
    ```
    **Response:**
    ```json
    {
      "success": true,
      "total_scanned": 142,
      "valid_count": 138,
      "invalid_count": 4,
      "renamed_count": 89,
      "deleted_count": 4,
      "languages": { "ar": 65, "en": 70, "fr": 3 },
      "results": [ ... ]
    }
    ```

---

## 4. Watch History & Playback Progress Endpoints

- **`GET /api/watch-history?category={all|movies|series|collections}`**  
  Returns categorized watch history items along with category breakdown counts `{ all, movies, series, collections }`.
    - Automatically deduplicates and scopes items.
    - For TV shows, aggregates episodes to the most recently watched episode per series with show poster/backdrop context.
- **`GET /api/continue-watching?type={movie|series|collection}`**  
  Scoped watch history tray endpoint returning in-progress items for quick horizontal shelves.
- **`POST /api/watch-history` or `POST /api/watch-history/progress`**  
  Records current playback position, duration, and progress percentage. Automatically marks items completed when progress exceeds 92%. Backed by a unique `[watchable_type, watchable_id]` database constraint to guarantee zero duplicate records.
- **`DELETE /api/watch-history/{id}`**  
  Deletes a specific watch history record by ID.
- **`DELETE /api/watch-history`**  
  Clears the entire watch history or clears records within an optional `category` parameter.

---

## 5. Downloader & Torrent Inspection Endpoints

- **`POST /api/downloads/inspect`**  
  Inspects a direct HTTP URL, torrent file, or magnet link. Returns detected media title, inferred type (`movie` or `series`), total size, and a multi-file selection tree with video badges.
    ```json
    {
        "source": "magnet:?xt=urn:btih:...",
        "type": "torrent"
    }
    ```
- **`POST /api/downloads/add`**  
  Enqueues an inspected download with user-selected file indices, mode (`direct` vs `torrent`), and destination folder (`default` vs `custom`).
- **`GET /api/downloads/settings`** & **`POST /api/downloads/settings`**  
  Retrieves and persists user preferences for default staging paths, movies path, TV shows path, max concurrent downloads, and rate limits.

---

## 6. Physical NTFS Hardlink Organizer Endpoints

- **`POST /api/organizer/preview`**  
  Generates a dry-run preview of original paths vs new organized paths according to selected naming template.
- **`POST /api/organizer/execute`**  
  Executes NTFS hardlink creation (`mklink /H`) and updates database paths without moving original files.

---

## 7. Settings & Storage Maintenance Endpoints

### 7.1. Media Cache Statistics

- **`GET /api/settings/media-cache-stats`**  
  Calculates the current disk footprint and file count of generated video stream chunks and transcode cache in `storage/app/cache/media_streams/`.
  **Response:**
    ```json
    {
        "success": true,
        "stats": {
            "size_bytes": 147582048,
            "size_formatted": "140.75 MB",
            "file_count": 3
        }
    }
    ```

### 7.2. Clean Media Streams Cache

- **`POST /api/settings/clear-media-cache`**  
  Safely wipes all cached remux/transcode MP4 and chunk files from disk and returns the total freed space.
  **Response:**
    ```json
    {
        "success": true,
        "message": "Media transcode cache cleared successfully.",
        "freed_bytes": 147582048,
        "freed_formatted": "140.75 MB",
        "stats": {
            "size_bytes": 0,
            "size_formatted": "0 B",
            "file_count": 0
        }
    }
    ```

---

## 7. Database Disaster Recovery & Backup Endpoints

### 7.1. List Backups

- **`GET /api/database/backups`**  
  Returns an array of all local backup files in `storage/app/backups` with file sizes, timestamps, and item count summaries.

### 7.2. Create Local Snapshot

- **`POST /api/database/backups/create`**  
  Creates a timestamped or named local snapshot (`.json` and/or `.sqlite`).
    ```json
    {
        "name": "pre_upgrade_snapshot",
        "format": "both"
    }
    ```

### 7.3. Stream Download JSON Backup

- **`GET /api/database/backup/export`** (and alias **`GET /api/library/backup`**)  
  Directly stream downloads the active database catalog as a structured JSON file.

### 7.4. Download / Delete Local Backup File

- **`GET /api/database/backups/download/{filename}`**  
  Downloads a specific local backup file.
- **`DELETE /api/database/backups/{filename}`**  
  Deletes a specific local backup file.

### 7.5. Selective Restore from Uploaded File

- **`POST /api/database/restore/upload`**  
  Restores database records from an uploaded `.json`, `.sqlite`, or `.db` file.
    - Payload (`multipart/form-data`):
        - `backup_file`: File
        - `mode`: `"overwrite"` or `"merge"`
        - `sections[]`: Array of sections (e.g. `["movies", "series"]`)

### 7.6. Selective Restore from Local Snapshot

- **`POST /api/database/restore/local`**  
  Restores database records from a local snapshot file.
    ```json
    {
        "filename": "snapshot_2026-09-08_020000.json",
        "mode": "overwrite",
        "sections": ["movies", "subtitles"]
    }
    ```

---

## 8. Downloads Watcher & Auto-Organizer Endpoints

### 8.1. Watcher Status

- **`GET /api/organizer/watch/status`**  
  Returns active monitoring status, watched folder paths, and scheduled scan stats.

### 8.2. Toggle Active State

- **`POST /api/organizer/watch/toggle`**  
  Toggles the watcher daemon on/off and persists the state in `app_settings`.
    ```json
    {
        "active": true
    }
    ```

### 8.3. Update Watched Folders

- **`POST /api/organizer/watch/folders`**  
  Updates the array of watched directory paths on disk.
    ```json
    {
        "folders": ["H:/Torrents/Complete", "C:/Users/hasan/Downloads"]
    }
    ```

---

## 9. Media Scout & Smart Library Acquisition Endpoints

### 9.1. Gap Detection

- **`GET /api/scout/gaps`**  
  Scans all movie franchises and TV shows in the library, returning detected missing movies and missing episodes alongside completion percentages and severity ratings.
- **`POST /api/scout/refresh`**  
  Forces a fresh audit across TMDb and local catalog tables, clearing out-of-date cache entries.

### 9.2. Discover & Search New Media

- **`GET /api/scout/discover/search?query={title}&type={all|movie|tv}`**  
  Performs live global search against TMDb (or retrieves weekly trending media when query is empty) enriched with real-time library ownership matching (`in_library: true/false`), release years, and animated vs live-action style classification (`is_animated`).
- **`GET /api/scout/discover/series-details?tmdb_id={tmdb_id}`**  
  Fetches full season breakdown for any discovered TV series with episode counts, air dates, and local library ownership status for each season.

### 9.3. Automated Torrent Search & Technical Specs Breakdown

- **`GET /api/scout/torrents?query={title}&type={movie|series|season|episode}&season={num}&episode={num}&year={year}&is_animated={bool}&tmdb_id={id}`**  
  Searches verified P2P torrent sources (Apibay/TPB, YTS, TorrentGalaxy) with strict category isolation (`cat=201,207` for movies; `cat=205,208` for TV shows) and strict release year matching (`abs(year - release_year) <= 1`). Returns rich technical specs:
    - `resolution`: `2160p 4K`, `1080p FHD`, `720p HD`.
    - `source_type`: `REMUX`, `BluRay`, `WEB-DL`, `WEBRip`, `HDTV`.
    - `video_codec`: `HEVC / x265 (10-bit)`, `AVC / x264`, `AV1 (10-bit)`.
    - `audio_codec` & `audio_channels`: `Dolby Atmos (7.1)`, `TrueHD (7.1)`, `DTS-HD MA (5.1)`, `Dolby Digital Plus (5.1)`, `AAC (2.0)`.
    - `hdr`: `Dolby Vision + HDR10`, `Dolby Vision`, `HDR10+`, `HDR10`, `SDR`.
    - `audio_languages`: `Dual-Audio`, `Multi-Audio`, `Arabic`, `Hindi`, `Japanese`, `Tamil`, `Telugu`.
    - `subtitles`: `Multi-Subs`, `Arabic Subs`, `English Subs`.
    - `release_group`: `PSA`, `QxR`, `YTS`, `GalaxyRG`, `FLUX`, `Framestor`, etc.
    - `seed_health`: `excellent` (15+ seeds), `good` (5-14 seeds), `fair` (2-4 seeds), `poor` (0-1 seeds).
- **`POST /api/scout/download`**  
  Queues a missing franchise movie, discovered media, or season pack into the download manager with automatic destination routing into `H:\Entertainment\Movies\...` or `H:\Entertainment\TV Shows\...`.
- **`POST /api/scout/organize-and-scan`**  
  Initiates the post-download automation pipeline: flattens nested torrent subfolders, renames video files to canonical naming patterns, moves companion subtitle files, and rescans the library.

---

## 10. Boxsets & Franchise Sagas Endpoints

- **`GET /collections`**  
  Returns all verified multi-movie franchises meeting the strict `owned >= 2` threshold, populated with release date spans, total running times, and Media Scout completion percentages.
- **`GET /collections/{slug}`**  
  Returns detailed franchise view including chronological movies timeline, missing installment warnings, and 1-click Media Scout acquisition triggers.

---

## 11. Subtitles & Real-Time Translation Endpoints

### 11.1. Subtitles For Media

- **`GET /api/subtitles/for-media?type={movie|episode}&id={id}`**  
  Retrieves all attached subtitle tracks for a movie or series episode with language tags and embedded flags.

### 11.2. Real Subtitle Search

- **`GET /api/subtitles/search?query={title}&language={lang}&media_id={id}&media_type={movie|episode}`**  
  Searches live online subtitle databases (SubDL, OpenSubtitles v3, YTS) with auto-resolved IMDb IDs.

### 11.3. Subtitle Download & Attachment

- **`POST /api/subtitles/download`**  
  Downloads and attaches an online subtitle archive (.zip/.gz/.srt) directly to the target media item.

### 11.4. Instant Arabic Subtitle Translation

- **`POST /api/subtitles/generate-arabic`**  
  Translates an existing English `.srt` subtitle (or downloads one on the fly if missing) into cinema-standard Modern Standard Arabic while preserving 100% of millisecond timestamps and dialogue formatting.
    ```json
    {
        "media_id": 42,
        "media_type": "movie",
        "subtitle_id": 105
    }
    ```
    **Response:**
    ```json
    {
        "status": "success",
        "message": "Arabic subtitle successfully translated from English and attached.",
        "subtitle": {
            "id": 182,
            "language": "ar",
            "language_name": "Arabic",
            "format": "srt",
            "file_path": "/storage/app/subtitles/media_42.ar.srt",
            "is_default": true
        }
    }
    ```
