import type { ScoutItem, UpgradeCategory } from '@/components/scout/types';

/** Returns one page of a client-side paginated list. */
export const paginateList = <T>(
    items: T[],
    page: number,
    perPage: number,
): T[] => {
    const start = (page - 1) * perPage;
    return items.slice(start, start + perPage);
};

/** Builds the torrent-search gap payload for a TMDB discover result (or one of its seasons). */
export const buildDiscoverTorrentPayload = (
    item: ScoutItem,
    seasonNum?: number,
): ScoutItem => {
    const isSeries =
        item.media_type === 'series' ||
        item.media_type === 'tv' ||
        Boolean(item.first_air_date) ||
        Boolean(item.name && !item.movie_title);
    const titleVal =
        item.title ||
        item.name ||
        item.original_title ||
        item.original_name ||
        '';
    const yearVal =
        item.release_year ||
        item.year ||
        (item.first_air_date
            ? new Date(item.first_air_date).getFullYear()
            : item.release_date
              ? new Date(item.release_date).getFullYear()
              : undefined);
    return {
        id: `discover_${item.tmdb_id || item.id}_${seasonNum || 1}`,
        type: isSeries ? (seasonNum ? 'season' : 'series') : 'movie',
        title: titleVal,
        name: item.name,
        original_title: item.original_title,
        original_name: item.original_name,
        movie_title: !isSeries ? titleVal : undefined,
        series_title: isSeries ? titleVal : undefined,
        release_year: yearVal,
        year: yearVal,
        air_date: item.first_air_date || item.release_date,
        season_number: seasonNum || 1,
        poster_path: item.poster_path,
        still_path: item.still_path || null,
        backdrop_path: item.backdrop_path,
        tmdb_id: item.tmdb_id || item.id,
        imdb_id: item.imdb_id || null,
        is_animated: Boolean(item.is_animated),
    };
};

/** Builds the clean-replacement torrent-search payload for a low-res or poor-quality file. */
export const buildUpgradeTorrentPayload = (
    item: ScoutItem,
    category: UpgradeCategory,
): ScoutItem => {
    const isEp = item.type === 'episode';
    const sNum = item.season_number ? Number(item.season_number) : 1;
    const epNum = item.episode_number ? Number(item.episode_number) : 1;

    return {
        id:
            item.id ||
            `upgrade_${item.local_id || (item.title ? item.title.replace(/\s+/g, '_') : 'item')}`,
        type: isEp ? 'episode' : 'movie',
        title: item.title,
        movie_title: !isEp ? item.title : undefined,
        series_title: isEp ? item.series_title || item.title : undefined,
        series_title_ar: item.series_title_ar,
        episode_title: isEp ? item.episode_title : undefined,
        season_number: isEp ? sNum : undefined,
        episode_number: isEp ? epNum : undefined,
        release_year: item.release_year || item.year,
        year: item.release_year || item.year,
        poster_path: item.poster_path,
        still_path: item.still_path,
        backdrop_path: item.backdrop_path,
        tmdb_id: item.tmdb_id,
        imdb_id: item.imdb_id || null,
        is_animated: Boolean(item.is_animated),
        current_resolution: item.current_resolution || item.resolution,
        upgrade_mode: true,
        clean_only: true,
        upgrade_category: category,
        badge_en: item.badge_en,
        badge_ar: item.badge_ar,
        evidence: item.evidence,
        file_path: item.file_path,
        video_codec: item.video_codec,
        audio_codec: item.audio_codec,
        file_size_human: item.file_size_human,
    };
};

/** Builds the season-pack upgrade payload for a group of low-res episodes of one series. */
export const buildSeriesUpgradeTorrentPayload = (
    group: ScoutItem,
): ScoutItem => ({
    id: `upgrade_series_${group.series_id || group.id}`,
    type: 'series',
    title: group.series_title,
    series_title: group.series_title,
    series_title_ar: group.series_title_ar,
    release_year: group.release_year,
    year: group.release_year,
    poster_path: group.poster_path,
    tmdb_id: group.tmdb_id,
    imdb_id: group.imdb_id || null,
    season_number: group.episodes?.[0]?.season_number || 1,
    upgrade_mode: true,
    clean_only: true,
    upgrade_category: 'low_resolution',
});
