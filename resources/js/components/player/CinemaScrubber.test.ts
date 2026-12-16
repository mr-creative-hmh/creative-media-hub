import { describe, expect, it, vi } from 'vitest';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';

vi.mock('@/i18n/useI18n', () => ({
    useI18n: () => ({ t: (key: string) => key }),
}));

import CinemaScrubber from './CinemaScrubber.vue';
import {
    computeSpriteTileStyle,
    type SeekSpriteManifest,
} from '@/lib/player/seekSprite';

const sampleManifest: SeekSpriteManifest = {
    ready: true,
    interval: 10,
    width: 160,
    height: 90,
    columns: 5,
    rows: 3,
    count: 13,
    sprite_width: 800,
    sprite_height: 270,
    image_url: '/stream/preview/movie/42/sprite',
};

describe('CinemaScrubber & seekSprite', () => {
    it('computes exact CSS sprite tile offsets across rows and columns', () => {
        // 0s -> index 0 (col 0, row 0) => 0% 0%
        expect(computeSpriteTileStyle(sampleManifest, 0)).toEqual({
            backgroundImage: 'url("/stream/preview/movie/42/sprite")',
            backgroundRepeat: 'no-repeat',
            backgroundSize: '500% 300%',
            backgroundPosition: '0% 0%',
        });

        // 72s -> index 7 (col 2, row 1) => 50% 50%
        expect(computeSpriteTileStyle(sampleManifest, 72)).toMatchObject({
            backgroundSize: '500% 300%',
            backgroundPosition: '50% 50%',
        });

        // Beyond duration clamps to last populated tile (index 12 -> col 2, row 2 => 50% 100%)
        expect(computeSpriteTileStyle(sampleManifest, 9999)).toMatchObject({
            backgroundPosition: '50% 100%',
        });
    });

    it('returns null when sprite manifest is null or not ready', () => {
        expect(computeSpriteTileStyle(null, 20)).toBeNull();
        expect(
            computeSpriteTileStyle({ ...sampleManifest, ready: false }, 20),
        ).toBeNull();
    });

    it('renders hidden sprite preloader when manifest is ready and skips it otherwise', async () => {
        const formatTime = (s: number) => `${Math.floor(s)}s`;

        const htmlReady = await renderToString(
            createSSRApp({
                render: () =>
                    h(CinemaScrubber, {
                        currentTime: 30,
                        duration: 120,
                        bufferedPercent: 50,
                        progressPercent: 25,
                        formatTime,
                        spriteManifest: sampleManifest,
                    }),
            }),
        );

        expect(htmlReady).toContain('role="slider"');
        expect(htmlReady).toContain('/stream/preview/movie/42/sprite');

        const htmlFallback = await renderToString(
            createSSRApp({
                render: () =>
                    h(CinemaScrubber, {
                        currentTime: 30,
                        duration: 120,
                        bufferedPercent: 50,
                        progressPercent: 25,
                        formatTime,
                        spriteManifest: null,
                    }),
            }),
        );

        expect(htmlFallback).toContain('role="slider"');
        expect(htmlFallback).not.toContain('/stream/preview/movie/42/sprite');
    });
});
