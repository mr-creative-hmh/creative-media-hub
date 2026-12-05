import { describe, expect, it } from 'vitest';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import IntroDetectionCard from './IntroDetectionCard.vue';
import type {
    IntroDetection,
    IntroDetectionRun,
} from '@/composables/useSegmentDetectionJob';

const idleRun: IntroDetectionRun = {
    state: 'idle',
    season_id: null,
    series: null,
    series_ar: null,
    season_number: null,
    episode: 0,
    episodes: 0,
    seasons_done: 0,
    seasons_to_check: 0,
    intros_found: 0,
    credits_found: 0,
    started_at: null,
    last_run: null,
    logs: [],
};

const render = (
    run: Partial<IntroDetectionRun>,
    checked = 96,
    total = 384,
): Promise<string> => {
    const detection: IntroDetection = {
        checked_seasons: checked,
        total_seasons: total,
        running: run.state === 'running',
        status: 'ok',
        run: { ...idleRun, ...run },
    };

    return renderToString(
        createSSRApp({ render: () => h(IntroDetectionCard, { detection }) }),
    );
};

describe('IntroDetectionCard', () => {
    it('links to the Intro & Credits page with the seasons checked', async () => {
        const html = await render({});

        expect(html).toContain('href="/intro-credits"');
        expect(html).toContain('96 / 384');
        expect(html).toContain('Not started');
    });

    it('shows how far a running detection is', async () => {
        const html = await render({ state: 'running' });

        expect(html).toContain('Running · 25%');
    });

    it('says when a run was paused, stalled or everything is checked', async () => {
        expect(
            await render({
                last_run: { outcome: 'paused', finished_at: '' },
            }),
        ).toContain('Paused');
        expect(await render({ state: 'stalled' })).toContain(
            'Stopped responding',
        );
        expect(await render({}, 384, 384)).toContain('All checked');
    });
});
