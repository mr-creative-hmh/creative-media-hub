export interface MediaCacheStats {
    size_bytes: number;
    formatted_size: string;
    file_count: number;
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
