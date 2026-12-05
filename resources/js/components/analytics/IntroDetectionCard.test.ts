import { describe, expect, it } from 'vitest';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import IntroDetectionCard from './IntroDetectionCard.vue';
import type {
    IntroDetection,
    IntroDetectionRun,
} from './IntroDetectionCard.vue';

const idleRun: IntroDetectionRun = {
    state: 'idle',
    series: null,
    series_ar: null,
    season_number: null,
    episode: 0,
    episodes: 0,
    seasons_done: 0,
    seasons_to_check: 0,
};

const render = (run: Partial<IntroDetectionRun>): Promise<string> => {
    const detection: IntroDetection = {
        checked_seasons: 22,
        total_seasons: 384,
        running: run.state === 'running' || run.state === 'stopping',
        status: 'ok',
        run: { ...idleRun, ...run },
    };

    return renderToString(
        createSSRApp({ render: () => h(IntroDetectionCard, { detection }) }),
    );
};

describe('IntroDetectionCard', () => {
    it('shows the season and episode a running detection is on, with a Stop button', async () => {
        const html = await render({
            state: 'running',
            series: 'Al Zind',
            season_number: 1,
            episode: 21,
            episodes: 30,
        });

        expect(html).toContain('Al Zind · S1 · 21/30');
        expect(html).toContain('Stop');
        expect(html).not.toContain('Run now');
    });

    it('says it is stopping instead of offering Stop again', async () => {
        const html = await render({ state: 'stopping', season_number: 1 });

        expect(html).toContain('Stopping after this episode');
        expect(html).not.toContain('>Stop<');
    });

    it('lets a stalled run be started again', async () => {
        const html = await render({ state: 'stalled' });

        expect(html).toContain('Stopped responding');
        expect(html).toContain('Run now');
    });
});
