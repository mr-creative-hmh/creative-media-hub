/**
 * A Media Scout row (series/collection gap, missing episode/movie, upgrade candidate or
 * TMDB discover result). The backend assembles these from TMDB and library data with many
 * optional, shape-varying fields, so only the commonly relied-on ones are declared.
 */
export interface ScoutItem {
    id?: string | number;
    type?: string;
    title?: string;
    tmdb_id?: string | number;
    is_animated?: boolean;
    is_downloading?: boolean;
    [key: string]: any;
}

export interface LowResData {
    movies?: ScoutItem[];
    episodes?: ScoutItem[];
    total_count?: number;
}

export interface PoorQualityData {
    items?: ScoutItem[];
    total_count?: number;
    by_category?: Record<string, number>;
}

/** A torrent search result returned by `/api/scout/torrents`. */
export interface TorrentResult {
    title?: string;
    magnet_url?: string;
    info_hash?: string;
    resolution?: string;
    seeds?: number;
    seeders?: number;
    peers?: number;
    leechers?: number;
    source?: string;
    source_indexer?: string;
    [key: string]: any;
}

export interface DownloadStartedPayload {
    gapItem?: ScoutItem | null;
    [key: string]: unknown;
}

/** The Media Scout page tabs. */
export type ScoutTab =
    | 'all'
    | 'discover'
    | 'series'
    | 'collections'
    | 'episodes'
    | 'movies'
    | 'all_upgrades'
    | 'low_resolution'
    | 'poor_quality';

/** The primary navigation segment, derived from the active tab. */
export type ScoutNavMode = 'gaps' | 'upgrades' | 'discover';

export type ScoutMediaTypeFilter = 'all' | 'movie' | 'episode';

export type DiscoverMediaType = 'all' | 'movie' | 'tv';

export type DiscoverStyle = 'all' | 'animated' | 'live_action';

export type UpgradeCategory = 'low_resolution' | 'poor_quality';

export interface MetricData {
    missing_episodes_count?: number;
    missing_seasons_count?: number;
    missing_movies_count?: number;
    incomplete_franchises_count?: number;
    incomplete_series_count?: number;
    total_gaps_count?: number;
    series_completion_rate?: number;
    collections_completion_rate?: number;
    total_library_series?: number;
    total_library_movies?: number;
}

export interface UpgradeMetrics {
    total_low_res?: number;
    low_res_movies?: number;
    low_res_episodes?: number;
    total_poor_quality?: number;
    cam_recorded?: number;
    hardcoded_subs?: number;
    watermarked_or_low_audio?: number;
    audited_movies_count?: number;
    audited_episodes_count?: number;
}

export interface GapsResponse {
    metrics?: MetricData;
    series_gaps?: ScoutItem[];
    collection_gaps?: ScoutItem[];
    episodes?: ScoutItem[];
    seasons?: ScoutItem[];
    collections?: ScoutItem[];
}

export interface UpgradesResponse {
    upgrade_metrics?: UpgradeMetrics;
    metrics?: UpgradeMetrics;
    low_resolution?: LowResData;
    low_res?: LowResData;
    poor_quality?: PoorQualityData;
}

/** Low-resolution episodes grouped by their series. */
export interface LowResSeriesGroup extends ScoutItem {
    id: string;
    episodes_count: number;
    resolutions: string[];
    total_size_bytes: number;
    episodes: ScoutItem[];
    total_size_human?: string;
}
