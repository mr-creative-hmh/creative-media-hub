import { X } from '@lucide/vue';
import { describe, expect, it } from 'vitest';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import ActionButton from './ActionButton.vue';

const render = (props: Record<string, unknown>): Promise<string> =>
    renderToString(createSSRApp({ render: () => h(ActionButton, props) }));

describe('ActionButton', () => {
    it('names an icon-only button with its label instead of showing the text', async () => {
        const html = await render({ size: 'icon', icon: X, label: 'Close' });

        expect(html).toContain('aria-label="Close"');
        expect(html).toContain('title="Close"');
        expect(html).not.toContain('>Close</span>');
    });

    it('hides the label below the collapse breakpoint but keeps it as the name', async () => {
        const html = await render({ icon: X, label: 'Resync', collapse: 'md' });

        expect(html).toContain('aria-label="Resync"');
        expect(html).toMatch(/class="hidden md:inline"[^>]*>Resync<\/span>/);
    });

    it('shows a plain label as text with no extra aria-label', async () => {
        const html = await render({ label: 'Save' });

        expect(html).toContain('>Save</span>');
        expect(html.match(/^<button[^>]*>/)?.[0]).not.toContain('aria-label=');
    });

    it('keeps the label of a plain action while loading', async () => {
        const html = await render({ label: 'Run check', loading: true });

        expect(html).toContain('aria-busy="true"');
        expect(html).not.toMatch(/Processing/i);
        expect(html.match(/Run check/g)?.length).toBeGreaterThanOrEqual(2);
    });
});
