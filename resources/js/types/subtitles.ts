export interface SubtitleLanguageCount {
    code: string;
    name_en: string;
    flag: string;
    count: number;
}

export interface SubtitleStats {
    total_subtitles: number;
    external_count: number;
    embedded_count: number;
    movies_total: number;
    movies_with_arabic: number;
    movies_with_english: number;
    movies_missing_arabic: number;
    episodes_total: number;
    episodes_with_arabic: number;
    episodes_with_english: number;
    episodes_missing_arabic: number;
    health_issues: {
        undetermined_count: number;
        missing_on_disk_count: number;
        unnormalized_count: number;
        total: number;
    };
    top_languages: SubtitleLanguageCount[];
}

export interface SubtitleTrackRow {
    id: number;
    subtitlable_type: string;
    subtitlable_id: number;
    language: string;
    language_name: string;
    flag: string;
    format: string;
    file_path: string | null;
    file_name: string;
    is_embedded: boolean;
    is_default: boolean;
    exists_on_disk: boolean;
    has_issue: boolean;
}

export interface LibraryMediaRow {
    kind: 'movie' | 'series';
    id: number;
    title: string;
    title_ar?: string | null;
    year?: number | null;
    poster_path?: string | null;
    file_path?: string | null;
    has_arabic: boolean;
    has_english: boolean;
    track_count: number;
    issue_count: number;
    seasons_count?: number;
    episodes_count: number | null;
    ar_covered: number;
    en_covered: number;
    languages?: string[];
    subtitles: SubtitleTrackRow[];
}

export interface EpisodeSubtitleRow {
    id: number;
    kind: 'episode';
    series_title: string;
    season_number: number;
    episode_number: number;
    title: string;
    file_path?: string | null;
    has_arabic: boolean;
    has_english: boolean;
    issue_count: number;
    subtitles: SubtitleTrackRow[];
}

export interface SeriesSeasonDetail {
    id: number;
    season_number: number;
    title?: string | null;
    episodes_count: number;
    ar_covered: number;
    en_covered: number;
    episodes: EpisodeSubtitleRow[];
}

export interface SeriesDetailsResponse {
    series: {
        id: number;
        title: string;
        title_ar?: string | null;
        year?: number | null;
        poster_path?: string | null;
    };
    seasons: SeriesSeasonDetail[];
}

export interface SubtitleInspectorTarget {
    kind: 'movie' | 'episode';
    id: number;
    title: string;
    subtitle?: string;
    subtitles: SubtitleTrackRow[];
}

export interface SubtitlePreviewCue {
    index: number;
    start: string;
    end: string;
    text: string;
}

export interface SubtitlePreviewPayload {
    subtitle: SubtitleTrackRow;
    format: string;
    validation: {
        is_valid: boolean;
        cue_count: number;
        file_size: number;
        issues: string[];
    };
    cues: SubtitlePreviewCue[];
    raw_excerpt: string;
}

export interface MissingSubtitleItem {
    id: number;
    type: 'movie' | 'episode';
    title: string;
    title_ar?: string | null;
    year?: number | null;
    release_year?: number | null;
    series_id?: number | null;
    series_title?: string | null;
    season_info?: string;
    season_number?: number;
    episode_number?: number;
    file_path: string | null;
    missing_ar: boolean;
    missing_en: boolean;
    imdb_id?: string | null;
}

export interface CloudSubtitleResult {
    id?: string | number;
    file_id?: string | number;
    file_name?: string;
    release?: string;
    provider?: string;
    language?: string;
    language_name?: string;
    download_url?: string;
    url?: string;
    rating?: number | string;
    downloads?: number;
    [key: string]: unknown;
}

export interface BatchAcquireLog {
    time: string;
    level: 'info' | 'success' | 'error';
    message: string;
}

export interface BatchAcquireStatus {
    status: 'idle' | 'running' | 'completed' | 'cancelled';
    mode: 'download' | 'translate' | 'auto';
    target_lang: string;
    total_items: number;
    processed_count: number;
    succeeded_count: number;
    failed_count: number;
    skipped_count: number;
    progress_percent: number;
    current_item: string | null;
    current_action: string | null;
    logs: BatchAcquireLog[];
    results: Array<{
        type: string;
        id: number;
        title: string;
        status: string;
        method: string;
        message: string;
        subtitle_id?: number | null;
    }>;
    started_at: string | null;
    updated_at: string | null;
}
