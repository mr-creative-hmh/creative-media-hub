import { describe, expect, it } from 'vitest';
import { playerItemTitle } from './mediaTitle';

const nextEpisode = {
    type: 'episode',
    title: 'Al Zind - Season 1 - Episode 2 - The Mayor',
    title_ar: 'عاصي الزند - الموسم 1 - الحلقة 2 - العمدة',
    episode_title: 'The Mayor',
    episode_title_ar: 'العمدة',
    series_title: 'Al Zind',
    series_title_ar: 'عاصي الزند',
    season_number: 1,
    episode_number: 2,
};

describe('playerItemTitle', () => {
    it('names the next episode in Arabic when the app is in Arabic', () => {
        const title = playerItemTitle(nextEpisode, true);

        expect(title).toContain('عاصي الزند');
        expect(title).toContain('العمدة');
        expect(title).not.toContain('Al Zind');
    });

    it('names it in English otherwise', () => {
        expect(playerItemTitle(nextEpisode, false)).toContain('Al Zind');
    });

    it('uses a movie title in the viewer language, falling back to English', () => {
        expect(
            playerItemTitle(
                { type: 'movie', title: 'Dune', title_ar: 'كثيب' },
                true,
            ),
        ).toBe('كثيب');
        expect(
            playerItemTitle(
                { type: 'movie', title: 'Dune', title_ar: null },
                true,
            ),
        ).toBe('Dune');
    });
});
