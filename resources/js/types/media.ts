/**
 * Domain types mirroring the Laravel models as they are serialised to the frontend
 * (snake_case attributes, ISO date strings). Relations are optional because they are
 * only present when the controller eager-loads them.
 */

export interface Genre {
    id: number;
    name_en: string;
    name_ar: string;
    slug: string;
    name?: string;
    tmdb_genre_id?: number | null;
}

export interface Person {
    id: number;
    name: string;
    profile_path?: string | null;
    pivot?: {
        role?: string;
        character_name?: string | null;
        order?: number | null;
    };
}

export interface Subtitle {
    id: number;
    subtitlable_type: string;
    subtitlable_id: number;
    language: string;
    language_name: string;
    format: string;
    file_path: string | null;
    is_embedded: boolean;
    is_default: boolean;
    created_at?: string | null;
    updated_at?: string | null;
}

export interface WatchHistory {
    id: number;
    user_id: number | null;
    watchable_type: string;
    watchable_id: number;
    progress_seconds: number;
    duration_seconds: number;
    is_completed: boolean;
    last_watched_at: string;
    progress_percentage?: number;
}

/** Technical stream details shared by movies and episodes. */
export interface MediaTechnicalInfo {
    resolution: string | null;
    video_codec: string | null;
    audio_codec: string | null;
    file_path: string | null;
    file_size_bytes: number | null;
    video_profile?: string | null;
    video_bitrate?: number;
    audio_channels?: number;
    audio_channel_layout?: string | null;
    audio_bitrate?: number;
    container_format?: string | null;
    framerate?: string | null;
    hdr_format?: string | null;
    color_space?: string | null;
    color_transfer?: string | null;
    total_bitrate?: number;
    duration_seconds: number | null;
    runtime_minutes: number | null;
}

export interface MediaItem extends MediaTechnicalInfo {
    id: number;
    title: string;
    original_title: string | null;
    title_ar: string | null;
    slug: string | null;
    release_year: number | null;
    tmdb_id: string | null;
    imdb_id: string | null;
    overview: string | null;
    overview_ar: string | null;
    poster_path: string | null;
    backdrop_path: string | null;
    trailer_url: string | null;
    rating: number;
    vote_count: number;
    folder_path: string | null;
    mood_tags: string[] | null;
    is_favorite: boolean;
    collection_name: string | null;
    collection_id: number | null;
    collection_poster?: string | null;
    original_language: string | null;
    origin_country: string | null;
    content_rating: string | null;
    created_at?: string | null;
    updated_at?: string | null;
    genres?: Genre[];
    people?: Person[];
    actors?: Person[];
    directors?: Person[];
    subtitles?: Subtitle[];
    watch_histories?: WatchHistory[];
}

export interface Episode extends MediaTechnicalInfo {
    id: number;
    series_id: number;
    season_id: number;
    episode_number: number;
    season_number?: number;
    title: string;
    title_ar: string | null;
    overview: string | null;
    overview_ar: string | null;
    still_path: string | null;
    air_date: string | null;
    rating: number | null;
    formatted_title?: string;
    formatted_title_ar?: string;
    formatted_season_episode_title?: string;
    created_at?: string | null;
    updated_at?: string | null;
    series?: Series;
    season?: Season;
    subtitles?: Subtitle[];
    watch_histories?: WatchHistory[];
}

export interface Season {
    id: number;
    series_id: number;
    season_number: number;
    title: string | null;
    title_ar: string | null;
    overview: string | null;
    poster_path: string | null;
    air_date: string | null;
    episodes?: Episode[];
}

export interface Series {
    id: number;
    title: string;
    original_title: string | null;
    title_ar: string | null;
    slug: string | null;
    release_year: number | null;
    end_year: number | null;
    tmdb_id: string | null;
    tvmaze_id: string | null;
    imdb_id: string | null;
    overview: string | null;
    overview_ar: string | null;
    poster_path: string | null;
    backdrop_path: string | null;
    trailer_url: string | null;
    rating: number;
    status: string;
    network: string | null;
    folder_path: string | null;
    mood_tags: string[] | null;
    is_favorite: boolean;
    original_language: string | null;
    origin_country: string | null;
    content_rating: string | null;
    /** Resolution most of its episodes have (added by the list queries). */
    resolution?: string | null;
    seasons_count?: number;
    created_at?: string | null;
    updated_at?: string | null;
    seasons?: Season[];
    episodes?: Episode[];
    genres?: Genre[];
    people?: Person[];
    actors?: Person[];
}

export type DownloadStatus =
    | 'queued'
    | 'downloading'
    | 'paused'
    | 'completed'
    | 'failed'
    | 'seeding'
    | (string & {});

export interface DownloadItem {
    id: number;
    title: string;
    media_type: string;
    source_url: string | null;
    destination_path: string | null;
    total_bytes: number;
    downloaded_bytes: number;
    status: DownloadStatus;
    workflow_stage: string | null;
    organize_status: string | null;
    organized_path: string | null;
    indexed_id: number | null;
    speed_bytes_sec: number;
    num_seeders: number;
    connections: number;
    upload_speed_bytes_sec: number;
    error_message: string | null;
    error_details: string | null;
    download_type: string;
    destination_folder: string | null;
    torrent_files: unknown[] | null;
    selected_files: unknown[] | null;
    info_hash: string | null;
    aria2_gid: string | null;
    created_at?: string | null;
    updated_at?: string | null;
}

/** Laravel paginator as serialised by `->paginate()`. */
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}
