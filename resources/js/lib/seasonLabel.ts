export interface SeasonNames {
    title?: string | null;
    title_ar?: string | null;
    season_number?: number | null;
}

/**
 * A season's display name. TMDb's generic "Season 3" names are rebuilt from the
 * translated word for "season", so the Arabic UI does not show English.
 */
export const seasonLabel = (
    season: SeasonNames,
    isRtl: boolean,
    seasonWord: string,
): string => {
    if (isRtl && season.title_ar) {
        return season.title_ar;
    }
    if (season.title && !/^season\s*\d+$/i.test(season.title.trim())) {
        return season.title;
    }

    return `${seasonWord} ${season.season_number}`;
};
