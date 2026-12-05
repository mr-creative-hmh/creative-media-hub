import { describe, expect, it } from 'vitest';
import { seasonLabel } from './seasonLabel';

describe('seasonLabel', () => {
    it('translates generic season names', () => {
        expect(
            seasonLabel(
                { title: 'Season 2', season_number: 2 },
                true,
                'الموسم',
            ),
        ).toBe('الموسم 2');
    });

    it('keeps real names and prefers the Arabic one in Arabic', () => {
        expect(
            seasonLabel(
                { title: 'Specials', season_number: 0 },
                true,
                'الموسم',
            ),
        ).toBe('Specials');
        expect(
            seasonLabel(
                { title: 'Specials', title_ar: 'حلقات خاصة', season_number: 0 },
                true,
                'الموسم',
            ),
        ).toBe('حلقات خاصة');
        expect(
            seasonLabel(
                { title: 'Specials', title_ar: 'حلقات خاصة' },
                false,
                'Season',
            ),
        ).toBe('Specials');
    });
});
