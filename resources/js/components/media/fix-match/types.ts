/** The movie or series being corrected (shape shared by the pages that open the Fix Match modal). */
export interface FixMatchItem {
    id: number;
    type?: string;
    title?: string | null;
    title_ar?: string | null;
    release_year?: number | string | null;
    tmdb_id?: number | string | null;
    imdb_id?: string | null;
    rating?: number | string | null;
    overview?: string | null;
    overview_ar?: string | null;
    poster_path?: string | null;
    backdrop_path?: string | null;
    file_path?: string | null;
    folder_path?: string | null;
    collection_name?: string | null;
    collection_id?: number | string | null;
    collection_id_source?: string | null;
    seasons?: unknown[];
    seasons_count?: number;
}

/** The tabs of the Fix Match modal. */
export type FixMatchTab =
    | 'search'
    | 'direct_id'
    | 'collection'
    | 'manual'
    | 'episodes';

export interface MetadataSearchResult {
    id?: number | string;
    tmdb_id?: number | string;
    title: string;
    name?: string;
    title_ar?: string | null;
    provider?: string;
    first_air_year?: number | string | null;
    release_year?: number | string | null;
    year?: number | string | null;
    overview?: string | null;
    overview_ar?: string | null;
    poster_path?: string | null;
    backdrop_path?: string | null;
    rating?: number | null;
    runtime_minutes?: number | null;
}

/** The editable fields of the manual edit tab. */
export interface ManualMetadataForm {
    title: string;
    title_ar: string;
    release_year: string;
    rating: string;
    collection_name: string;
    overview: string;
    overview_ar: string;
    poster_path: string;
    backdrop_path: string;
}

export interface CollectionListEntry {
    name: string;
    id: number | string | null;
    source: string;
    count: number;
}

export type CollectionSource = 'tmdb' | 'imdb' | 'anilist' | 'tvdb' | 'custom';

export interface UpdatedMedia {
    file_path?: string | null;
    folder_path?: string | null;
    collection_name?: string | null;
    collection_id?: number | string | null;
    collection_id_source?: string | null;
}

export interface MediaActionResponse {
    success?: boolean;
    message?: string;
    media?: UpdatedMedia;
    series?: UpdatedMedia;
}

export interface CollectionUpdateResponse {
    success: boolean;
    message?: string;
    movie?: UpdatedMedia;
}

export interface VerifyFileResponse {
    success: boolean;
    exists: boolean;
    current_path?: string;
    size_formatted?: string;
    candidate_path?: string | null;
    total_episodes?: number;
    existing_episodes?: number;
}

export interface RelocateFileResponse {
    success: boolean;
    message?: string;
    item?: {
        file_path: string | null;
        folder_path: string | null;
        size?: number;
    };
    series?: { folder_path: string | null };
}
