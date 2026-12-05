import { describe, expect, it } from 'vitest';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import PlayerIconButton from './PlayerIconButton.vue';

const render = (props: {
    label: string;
    pressed?: boolean;
    variant?: 'ghost' | 'glass' | 'primary';
    class?: string;
}): Promise<string> =>
    renderToString(
        createSSRApp({
            render: () => h(PlayerIconButton, props, () => 'icon'),
        }),
    );

describe('PlayerIconButton', () => {
    it('is a 44px button named and titled by its label', async () => {
        const html = await render({ label: 'Subtitles' });

        expect(html).toMatch(/^<button[^>]*type="button"/);
        expect(html).toContain('aria-label="Subtitles"');
        expect(html).toContain('title="Subtitles"');
        expect(html).toContain('h-11');
        expect(html).toContain('min-w-11');
        expect(html).toContain('focus-visible:ring-2');
    });

    it('renders aria-pressed only for toggles', async () => {
        expect(await render({ label: 'Mute' })).not.toContain('aria-pressed');
        expect(await render({ label: 'Mute', pressed: true })).toContain(
            'aria-pressed="true"',
        );
        expect(await render({ label: 'Mute', pressed: false })).toContain(
            'aria-pressed="false"',
        );
    });

    it('lets a passed class override the variant colours', async () => {
        const html = await render({
            label: 'Close',
            variant: 'glass',
            class: 'bg-danger-500/20',
        });

        expect(html).toContain('bg-danger-500/20');
        expect(html).not.toMatch(/class="[^"]*\bbg-white\/10\b/);
    });
});
