import { describe, expect, it } from 'vitest';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import ClientPagination from './ClientPagination.vue';

type Props = { currentPage: number; totalItems: number; perPage: number };

const render = (props: Props): Promise<string> =>
    renderToString(createSSRApp({ render: () => h(ClientPagination, props) }));

describe('ClientPagination', () => {
    it('marks the current page, disables previous on page 1 and names both arrows', async () => {
        const html = await render({
            currentPage: 1,
            totalItems: 95,
            perPage: 10,
        });

        expect(html).toMatch(
            /<button[^>]*aria-current="page"[^>]*>\s*1\s*<\/button>/,
        );
        expect(html).toMatch(/<button[^>]*disabled[^>]*aria-label="[^"]+"/);
        expect(html.match(/aria-label="/g)?.length).toBeGreaterThanOrEqual(3);
        expect(html).toContain('>...</span>');
    });

    it('renders nothing when everything fits on one page', async () => {
        const html = await render({
            currentPage: 1,
            totalItems: 5,
            perPage: 10,
        });

        expect(html).not.toContain('<nav');
    });
});
