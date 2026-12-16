export interface MediaCacheStats {
    size_bytes: number;
    formatted_size: string;
    file_count: number;
}

export interface StorageHealthSummary {
    database_bytes: number;
    database_formatted: string;
    database_freelist_pages: number;
    cache_db_bytes: number;
    cache_db_formatted: string;
    cache_expired_rows: number;
    seek_sprites_bytes: number;
    seek_sprites_formatted: string;
    seek_sprites_count: number;
    legacy_previews_folders: number;
    legacy_previews_estimated_bytes: number;
    legacy_previews_formatted: string;
    subtitles_cache_bytes: number;
    subtitles_cache_formatted: string;
    subtitles_cache_count: number;
    media_streams_bytes: number;
    media_streams_formatted: string;
    media_streams_count: number;
    logs_bytes: number;
    logs_formatted: string;
    logs_count: number;
}

export interface BackupSnapshot {
    filename: string;
    extension: string;
    size_formatted: string;
    created_at: string;
    summary?: Record<string, number> | null;
}

export interface DatabaseStats {
    media_items: number;
    series: number;
    episodes: number;
    subtitles: number;
    genres: number;
}

export type RestoreMode = 'overwrite' | 'merge';

export interface ProviderTestResult {
    success: boolean;
    message: string;
    latency_ms?: number;
}

/** A selectable database section in the selective restore panel. */
export interface BackupSectionOption {
    id: string;
    labelEn: string;
    labelAr: string;
    descEn: string;
    descAr: string;
    icon: string;
    countKey: string | null;
}
