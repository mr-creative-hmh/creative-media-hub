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

];
