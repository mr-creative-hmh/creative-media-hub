import { describe, expect, it } from 'vitest';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import FavoriteToggle from './FavoriteToggle.vue';

const render = (active: boolean): Promise<string> =>
    renderToString(
        createSSRApp({ render: () => h(FavoriteToggle, { active }) }),
    );

describe('FavoriteToggle', () => {
    it('reports its state and says what pressing it will do', async () => {
        const off = await render(false);
        const on = await render(true);

        expect(off).toContain('aria-pressed="false"');
        expect(on).toContain('aria-pressed="true"');
        expect(off.match(/aria-label="([^"]+)"/)?.[1]).not.toBe(
            on.match(/aria-label="([^"]+)"/)?.[1],
        );
        expect(on).toContain('fill-danger-500');
    });
});
