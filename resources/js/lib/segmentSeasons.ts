export type SegmentSeasonState = 'done' | 'running' | 'waiting';

export interface SegmentSeason {
    id: number;
    season_number: number;
    episodes: number;
    intros: number;
    credits: number;
    checked_at: string | null;
    state: SegmentSeasonState;
}

export interface SegmentSeries {
    id: number;
    title: string | null;
    title_ar: string | null;
    poster_path: string | null;
    seasons: SegmentSeason[];
}

export type SegmentFilter = 'all' | SegmentSeasonState;

export const seriesName = (series: SegmentSeries, isRTL: boolean): string =>
    (isRTL ? series.title_ar : series.title) ?? series.title ?? '';

/** How many seasons are in each state, for the filter pills. */
export const countSeasonsByState = (
    series: SegmentSeries[],
): Record<SegmentFilter, number> => {
    const counts: Record<SegmentFilter, number> = {
        all: 0,
        done: 0,
        running: 0,
        waiting: 0,
    };
    for (const item of series) {
        for (const season of item.seasons) {
            counts.all++;
            counts[season.state]++;
        }
    }

    return counts;
};

/**
 * Series with only the seasons that match the filter and whose name matches the search
 * (either language); the series being checked comes first, the rest keep their order.
 */
export const filterSegmentSeries = (
    series: SegmentSeries[],
    filter: SegmentFilter,
    query: string,
): SegmentSeries[] => {
    const needle = query.trim().toLocaleLowerCase();

    return series
        .filter(
            (item) =>
                needle === '' ||
                [item.title, item.title_ar].some((name) =>
                    name?.toLocaleLowerCase().includes(needle),
                ),
        )
        .map((item) => ({
            ...item,
            seasons:
                filter === 'all'
                    ? item.seasons
                    : item.seasons.filter((season) => season.state === filter),
        }))
        .filter((item) => item.seasons.length > 0)
        .sort(
            (a, b) =>
                Number(b.seasons.some((s) => s.state === 'running')) -
                Number(a.seasons.some((s) => s.state === 'running')),
        );
};
