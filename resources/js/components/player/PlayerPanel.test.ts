import { describe, expect, it } from 'vitest';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import PlayerPanel from './PlayerPanel.vue';

const render = (open: boolean): Promise<string> =>
    renderToString(
        createSSRApp({
            render: () =>
                h(PlayerPanel, { open, label: 'Subtitles' }, () => 'Body'),
        }),
    );

describe('PlayerPanel', () => {
    it('renders a named modal dialog inside the player when open', async () => {
        const html = await render(true);

        expect(html).toMatch(
            /<div[^>]*role="dialog"[^>]*aria-modal="true"[^>]*aria-label="Subtitles"/,
        );
        expect(html).toContain('Body');
        expect(html).toContain('absolute inset-0');
    });

    it('renders nothing when closed', async () => {
        expect(await render(false)).not.toContain('role="dialog"');
    });
});
