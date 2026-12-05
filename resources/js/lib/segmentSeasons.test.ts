import { describe, expect, it } from 'vitest';
import {
    countSeasonsByState,
    filterSegmentSeries,
    type SegmentSeason,
    type SegmentSeries,
} from './segmentSeasons';

const season = (id: number, state: SegmentSeason['state']): SegmentSeason => ({
    id,
    season_number: id,
    episodes: 10,
    intros: 0,
    credits: 0,
    checked_at: null,
    state,
});

const library: SegmentSeries[] = [
    {
        id: 1,
        title: 'Dark',
        title_ar: 'دارك',
        poster_path: null,
        seasons: [season(1, 'done'), season(2, 'waiting')],
    },
    {
        id: 2,
        title: 'Dexter',
        title_ar: 'دكستر',
        poster_path: null,
        seasons: [season(3, 'done'), season(4, 'running')],
    },
];

describe('segmentSeasons', () => {
    it('counts seasons in each state', () => {
        expect(countSeasonsByState(library)).toEqual({
            all: 4,
            done: 2,
            running: 1,
            waiting: 1,
        });
    });

    it('keeps only matching seasons and drops series with none', () => {
        const waiting = filterSegmentSeries(library, 'waiting', '');

        expect(waiting.map((item) => item.id)).toEqual([1]);
        expect(waiting[0].seasons.map((s) => s.id)).toEqual([2]);
    });

    it('puts the series being checked first', () => {
        expect(
            filterSegmentSeries(library, 'all', '').map((item) => item.id),
        ).toEqual([2, 1]);
    });

    it('searches the English and Arabic names', () => {
        expect(
            filterSegmentSeries(library, 'all', 'دكس').map((item) => item.id),
        ).toEqual([2]);
        expect(
            filterSegmentSeries(library, 'all', 'dar').map((item) => item.id),
        ).toEqual([1]);
    });
});
