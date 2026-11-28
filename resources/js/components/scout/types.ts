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
