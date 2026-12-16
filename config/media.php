<?php

/*
|--------------------------------------------------------------------------
| Media library locations
|--------------------------------------------------------------------------
|
| Where the library and downloads live on disk. Read through App\Support\LibraryPaths, which
| lets the in-app settings (e.g. the organizer's target root) override these defaults, so moving
| a drive or adding a disk only needs a setting or .env change — never a code change.
|
*/

return [

    'library_root' => env('MEDIA_LIBRARY_ROOT', 'H:/Entertainment'),

    'movies_folder' => env('MEDIA_MOVIES_FOLDER', 'Movies'),

    'series_folder' => env('MEDIA_SERIES_FOLDER', 'TV Shows'),

    'downloads_dir' => env('MEDIA_DOWNLOADS_DIR', 'D:/Downloads'),

    /*
     * Used when the library drive is not connected (e.g. download destinations).
     */
    'fallback_movies_dir' => env('MEDIA_FALLBACK_MOVIES_DIR', 'D:/Media/Movies'),

    'fallback_series_dir' => env('MEDIA_FALLBACK_SERIES_DIR', 'D:/Media/Series'),

    /*
     * TMDB collection ids of shorts anthologies (e.g. Tom and Jerry, 1758656) that are shown as
     * collections even with fewer than two owned titles and never treated as "missing parts".
     */
    'shorts_anthology_collection_ids' => [1758656],

    /*
    |--------------------------------------------------------------------------
    | Direct stream offload
    |--------------------------------------------------------------------------
    |
    | Herd (Valet) serves each site through nginx with an internal location that streams any
    | file on disk. With offload on, a direct stream only checks access in PHP and then hands
    | the file to nginx (X-Accel-Redirect), so a playing video no longer holds one of Herd's few
    | PHP workers. "auto" offloads whenever the request came through Herd's nginx; "off" always
    | streams through PHP. The prefix is Herd's internal location (set only to override it).
    |
    */

    'stream_offload' => env('MEDIA_STREAM_OFFLOAD', 'auto'),

    'stream_offload_prefix' => env('MEDIA_STREAM_OFFLOAD_PREFIX'),

    /*
    |--------------------------------------------------------------------------
    | Background jobs worker
    |--------------------------------------------------------------------------
    |
    | Library scans, organizer runs and subtitle checks are driven by a detached
    | `php artisan jobs:work` process the app starts by itself, so they keep going with
    | no browser tab open; it also runs the scheduler (organizer watcher). Turn it off to
    | go back to browser-driven jobs only.
    |
    */

    'background_worker' => (bool) env('MEDIA_BACKGROUND_WORKER', true),

    /*
    |--------------------------------------------------------------------------
    | Post-scan heavy media pre-generation (opt-in)
    |--------------------------------------------------------------------------
    |
    | Pre-generating seek previews or running silence/intro detection across thousands of files
    | right after a library scan creates heavy background FFmpeg I/O on Windows. Seek sprites are
    | built on demand for the item being watched unless bulk pre-generation is explicitly enabled.
    |
    */

    'auto_generate_seek_previews' => (bool) env('MEDIA_AUTO_GENERATE_SEEK_PREVIEWS', false),

    'auto_detect_segments' => (bool) env('MEDIA_AUTO_DETECT_SEGMENTS', false),

    'seek_sprites_max_mb' => (int) env('MEDIA_SEEK_SPRITES_MAX_MB', 500),

];
