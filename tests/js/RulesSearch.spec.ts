import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import RulesSearch from '../../resources/js/components/RulesSearch.vue';
import type { RuleSearchAnswer } from '../../resources/js/types/transparency';

const URL = '/transparencia/normas/buscar';

function answer(overrides: Partial<RuleSearchAnswer> = {}): RuleSearchAnswer {
    return {
        hits: [
            {
                title: 'Estatutos · Artículo 2. Cuotas',
                url: '/transparencia/estatutos#articulo-2',
                meta: 'Estatutos de 2026',
                snippet: [
                    { text: 'Las ', match: false },
                    { text: '<b>cuotas</b>', match: true },
                    { text: ' <script>alert(1)</script> se pagan.', match: false },
                ],
            },
        ],
        more: false,
        failed: false,
        ...overrides,
    };
}

function respond(status: number, body: unknown = {}): ReturnType<typeof vi.fn> {
    const fetchMock = vi.fn().mockResolvedValue(
        new Response(JSON.stringify(body), {
            status,
            headers: { 'Content-Type': 'application/json' },
        })
    );
    vi.stubGlobal('fetch', fetchMock);

    return fetchMock;
}

async function searchFor(text: string): Promise<VueWrapper> {
    const wrapper = mount(RulesSearch, { props: { url: URL } });
    await wrapper.get('input[type="search"]').setValue(text);
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    return wrapper;
}

function status(wrapper: VueWrapper): string {
    return wrapper.get('[data-testid="transparency-rules-search-status"]').text();
}

describe('RulesSearch', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('lists the articles found, each opening its page with the words marked', async () => {
        const fetchMock = respond(200, answer());

        const wrapper = await searchFor('  cuotas ');

        expect(fetchMock).toHaveBeenCalledWith(
            `${URL}?q=cuotas`,
            expect.objectContaining({
                headers: expect.objectContaining({ Accept: 'application/json' }),
            })
        );
        const link = wrapper.get('li a');
        expect(link.attributes('href')).toBe('/transparencia/estatutos?resaltar=cuotas#articulo-2');
        expect(link.text()).toContain('Estatutos · Artículo 2. Cuotas');
        expect(link.text()).toContain('Estatutos de 2026');
        // The snippet is text, never HTML
        expect(link.get('mark').text()).toBe('<b>cuotas</b>');
        expect(link.find('b').exists()).toBe(false);
        expect(link.find('script').exists()).toBe(false);
        expect(link.text()).toContain('<script>alert(1)</script>');
        expect(wrapper.find('h3').exists()).toBe(false);
        expect(status(wrapper)).toBe('');
    });

    it('says when nothing was found, and when there is more', async () => {
        respond(200, answer({ hits: [] }));
        expect(status(await searchFor('nada'))).toBe('Ningún artículo habla de "nada".');

        respond(200, answer({ more: true }));
        expect((await searchFor('cuotas')).text()).toContain('Hay más artículos');
    });

    it('draws one border in the active field, its own and not the one of the browser too', () => {
        const wrapper = mount(RulesSearch, { props: { url: '/transparencia/normas/buscar' } });

        expect(wrapper.get('input[type="search"]').classes()).toContain('focus:outline-hidden');
    });

    it('asks for two characters at least, without asking the server', async () => {
        const fetchMock = respond(200, answer());

        const wrapper = await searchFor('a');

        expect(fetchMock).not.toHaveBeenCalled();
        expect(status(wrapper)).toBe('Escribe al menos 2 caracteres.');
    });

    it('says when the search failed or was asked too often', async () => {
        respond(200, answer({ hits: [], failed: true }));
        expect(status(await searchFor('cuotas'))).toBe(
            'No se ha podido buscar ahora. Inténtalo dentro de un rato.'
        );

        respond(500);
        expect(status(await searchFor('cuotas'))).toBe(
            'No se ha podido buscar ahora. Inténtalo dentro de un rato.'
        );

        respond(429);
        expect(status(await searchFor('cuotas'))).toBe(
            'Has hecho muchas búsquedas seguidas. Espera un momento.'
        );
    });
});
