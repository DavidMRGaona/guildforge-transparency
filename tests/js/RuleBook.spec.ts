import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { createI18n } from 'vue-i18n';
import { useNotifications } from '@/composables/useNotifications';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import RuleBook from '../../resources/js/pages/Transparency/RuleBook.vue';
import moduleLocales from '../../resources/js/locales';
import type {
    RuleBook as RuleBookData,
    RuleBookSummary,
    RuleVersionSummary,
} from '../../resources/js/types/transparency';

const inForce: RuleVersionSummary = {
    id: '0193f1a0-0000-7000-8000-000000000001',
    name: 'Estatutos de 2026',
    status: 'in_force',
    assemblyOn: null,
    approvedOn: '2026-05-01',
    registeredOn: '2026-07-15',
    repealedOn: null,
    copyUrl: '/transparencia/normas/0193f1a0-0000-7000-8000-000000000001/copia',
};

const repealed: RuleVersionSummary = {
    id: '0193f1a0-0000-7000-8000-000000000003',
    name: 'Estatutos de 2010',
    status: 'repealed',
    assemblyOn: null,
    approvedOn: '2010-03-01',
    registeredOn: null,
    repealedOn: '2026-05-01',
    copyUrl: '/transparencia/normas/0193f1a0-0000-7000-8000-000000000003/copia',
};

const proposal: RuleVersionSummary = {
    id: '0193f1a0-0000-7000-8000-000000000002',
    name: 'Reforma de 2027',
    status: 'proposed',
    assemblyOn: '2027-04-20',
    approvedOn: null,
    registeredOn: null,
    repealedOn: null,
    copyUrl: null,
};

function book(overrides: Partial<RuleBookData> = {}): RuleBookData {
    return {
        kind: 'statutes',
        versions: [inForce, proposal],
        current: inForce,
        isDefault: true,
        articles: [
            {
                anchor: 'articulo-1',
                label: 'Artículo 1',
                title: 'Nombre',
                headings: ['Título I. General', 'Capítulo I. Denominación'],
                blocks: [
                    {
                        type: 'paragraph',
                        lines: [[{ text: 'Se llama <b>Ejemplo</b>.', href: null }]],
                    },
                ],
            },
            {
                anchor: 'articulo-2',
                label: 'Artículo 2',
                title: null,
                headings: ['Título I. General', 'Capítulo I. Denominación'],
                blocks: [
                    { type: 'paragraph', lines: [[{ text: 'Son fines:', href: null }]] },
                    {
                        type: 'list',
                        items: [
                            { marker: 'a)', lines: [[{ text: 'Jugar.', href: null }]] },
                            { marker: null, lines: [[{ text: 'Organizar.', href: null }]] },
                        ],
                    },
                ],
            },
            {
                anchor: 'disposicion-final',
                label: 'Disposición final',
                title: null,
                headings: [],
                blocks: [],
            },
        ],
        ...overrides,
    };
}

function mountPage(data: RuleBookData = book()): VueWrapper {
    return mount(RuleBook, {
        props: { book: data, pageUrl: '/transparencia/estatutos', portalUrl: '/transparencia' },
    });
}

describe('Transparency/RuleBook', () => {
    beforeEach(() => {
        useNotifications().clearAll();
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('draws the version shown, its headings and each article with an anchor', () => {
        const wrapper = mountPage();

        expect(wrapper.find('h1').text()).toBe('Estatutos');
        // In force, which is the usual thing: said with a word by the title, with no band
        expect(wrapper.get('[data-testid="transparency-rules-in-force"]').text()).toBe('Vigente');
        expect(wrapper.find('[data-testid="transparency-rules-status"]').exists()).toBe(false);
        expect(
            wrapper.get('[data-testid="transparency-rules-version"]').text().replace(/\s+/g, ' ')
        ).toBe(
            'Estatutos de 2026 · Aprobados en asamblea el 1 de mayo de 2026. ' +
                'Inscritos en el registro el 15 de julio de 2026. Copia diligenciada (PDF)'
        );

        expect(wrapper.get('h2#apartado-0').text()).toBe('Título I. General');
        expect(wrapper.get('h3#apartado-1').text()).toBe('Capítulo I. Denominación');
        expect(wrapper.get('article#articulo-1 h4').text()).toBe('Artículo 1. Nombre');
        expect(wrapper.get('article#articulo-2 h4').text()).toBe('Artículo 2');
        // Outside any title, under the page's title
        expect(wrapper.get('article#disposicion-final h2').text()).toBe('Disposición final');

        // Text, never HTML
        expect(wrapper.get('article#articulo-1').text()).toContain('Se llama <b>Ejemplo</b>.');
        expect(wrapper.find('article#articulo-1 b').exists()).toBe(false);

        const items = wrapper.findAll('article#articulo-2 li');
        expect(items[0]?.text()).toContain('a)');
        expect(items[1]?.text()).toContain('•');
    });

    it('lists the articles in its index, linked to their anchors', () => {
        const links = mountPage().get('[data-testid="transparency-rules-index"]').findAll('a');

        expect(links.map((link) => link.attributes('href'))).toEqual([
            '#apartado-0',
            '#apartado-1',
            '#articulo-1',
            '#articulo-2',
            '#disposicion-final',
        ]);
        expect(links[2]?.text()).toBe('Artículo 1. Nombre');
    });

    it('keeps the versions after the index, which starts folded on narrow screens', () => {
        const media = vi.spyOn(window, 'matchMedia');

        media.mockReturnValue({ matches: true } as MediaQueryList);
        const wide = mountPage();
        const html = wide.html();
        expect(html.indexOf('transparency-rules-index')).toBeLessThan(
            html.indexOf('transparency-rules-versions')
        );
        expect(wide.get('details').attributes('open')).toBeDefined();
        // Never inside what folds
        expect(
            wide.get('details').find('[data-testid="transparency-rules-versions"]').exists()
        ).toBe(false);

        media.mockReturnValue({ matches: false } as MediaQueryList);
        expect(mountPage().get('details').attributes('open')).toBeUndefined();
    });

    it('offers no versions when there is only one', () => {
        const wrapper = mountPage(book({ versions: [inForce] }));

        expect(wrapper.find('[data-testid="transparency-rules-versions"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="transparency-rules-read-in-force"]').exists()).toBe(
            false
        );
    });

    it('offers the other published versions', () => {
        const versions = mountPage()
            .get('[data-testid="transparency-rules-versions"]')
            .findAll('a');

        expect(versions).toHaveLength(2);
        expect(versions[0]?.attributes('href')).toBe(
            `/transparencia/estatutos?version=${inForce.id}`
        );
        expect(versions[0]?.attributes('aria-current')).toBe('page');
        expect(versions[1]?.text()).toContain('Propuesta para la asamblea del 20 de abril de 2027');
        expect(versions[1]?.attributes('aria-current')).toBeUndefined();
    });

    it('links the certified copy of the version shown, when it has one', () => {
        const link = mountPage().get('[data-testid="transparency-rules-copy"]');
        expect(link.attributes('href')).toBe(inForce.copyUrl);
        expect(link.text()).toBe('Copia diligenciada (PDF)');

        const withoutCopy = mountPage(book({ current: proposal, isDefault: false }));
        expect(withoutCopy.find('[data-testid="transparency-rules-copy"]').exists()).toBe(false);
    });

    it('warns with a band that a proposal is not in force yet, with the way to the version that is', () => {
        const wrapper = mountPage(book({ current: proposal, isDefault: false }));

        const band = wrapper.get('[data-testid="transparency-rules-status"]');
        expect(band.text()).toContain('Reforma de 2027 · Propuesta');
        expect(band.text()).toContain(
            'Propuesta para la asamblea del 20 de abril de 2027: todavía no está vigente.'
        );
        expect(band.classes()).toContain('bg-warning-bg');
        expect(wrapper.find('[data-testid="transparency-rules-in-force"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="transparency-rules-version"]').exists()).toBe(false);

        const back = band.get('[data-testid="transparency-rules-read-in-force"]');
        expect(back.attributes('href')).toBe('/transparencia/estatutos');
        expect(back.text()).toBe('Leer la versión vigente');
    });

    it('warns with a band that a version is repealed, with its dates and its copy', () => {
        const wrapper = mountPage(
            book({ versions: [inForce, repealed], current: repealed, isDefault: false })
        );

        const band = wrapper.get('[data-testid="transparency-rules-status"]');
        expect(band.text()).toContain('Estatutos de 2010 · Derogada');
        expect(band.text()).toContain('Derogada el 1 de mayo de 2026.');
        expect(band.text()).toContain('Aprobados en asamblea el 1 de marzo de 2010.');
        expect(band.get('[data-testid="transparency-rules-copy"]').attributes('href')).toBe(
            repealed.copyUrl
        );
        expect(band.find('[data-testid="transparency-rules-read-in-force"]').exists()).toBe(true);
    });

    it('offers the only version when it is repealed and the page shows none', () => {
        const wrapper = mountPage(
            book({ versions: [repealed], current: null, isDefault: false, articles: [] })
        );

        // Not «none published yet»: this one was
        expect(wrapper.get('[data-testid="transparency-rules-empty"]').text()).toBe(
            'No hay una versión vigente publicada.'
        );
        const links = wrapper.get('[data-testid="transparency-rules-versions"]').findAll('a');
        expect(links.map((link) => link.attributes('href'))).toEqual([
            `/transparencia/estatutos?version=${repealed.id}`,
        ]);
        expect(links[0]?.text()).toContain('Estatutos de 2010');
    });

    it('offers no version in force when there is none', () => {
        const wrapper = mountPage(
            book({ versions: [proposal, repealed], current: proposal, isDefault: true })
        );

        expect(wrapper.find('[data-testid="transparency-rules-read-in-force"]').exists()).toBe(
            false
        );
        expect(wrapper.find('[data-testid="transparency-rules-versions"]').exists()).toBe(true);
    });

    it('copies the address of an article, with its version when it is not the default one', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', { clipboard: { writeText } });

        const wrapper = mountPage();
        const button = wrapper.get('[data-testid="copy-articulo-2"]');
        expect(button.attributes('aria-label')).toBe('Copiar enlace a "Artículo 2"');
        await button.trigger('click');
        await flushPromises();

        expect(writeText).toHaveBeenCalledWith(
            `${window.location.origin}/transparencia/estatutos#articulo-2`
        );
        expect(useNotifications().notifications.value.at(-1)?.message).toBe('Enlace copiado');

        const other = mountPage(book({ current: proposal, isDefault: false }));
        await other.get('[data-testid="copy-articulo-1"]').trigger('click');
        await flushPromises();

        expect(writeText).toHaveBeenLastCalledWith(
            `${window.location.origin}/transparencia/estatutos?version=${proposal.id}#articulo-1`
        );
    });

    it('says so when the copy fails', async () => {
        vi.stubGlobal('navigator', {
            clipboard: { writeText: vi.fn().mockRejectedValue(new Error('denied')) },
        });

        await mountPage().get('[data-testid="copy-articulo-1"]').trigger('click');
        await flushPromises();

        expect(useNotifications().notifications.value.at(-1)?.message).toBe(
            'No se ha podido copiar el enlace'
        );
    });

    it('says there are no published rules when nothing is in force or proposed', () => {
        const wrapper = mountPage(
            book({
                kind: 'internal_rules',
                versions: [],
                current: null,
                isDefault: false,
                articles: [],
            })
        );

        expect(wrapper.get('[data-testid="transparency-rules-empty"]').text()).toBe(
            'Todavía no hay normas de régimen interno publicadas.'
        );
        expect(wrapper.find('[data-testid="transparency-rules-index"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="transparency-rules-versions"]').exists()).toBe(false);
    });
});

describe('Transparency/Index rules block', () => {
    const rules: RuleBookSummary[] = [
        {
            kind: 'statutes',
            url: '/transparencia/estatutos',
            inForce: {
                name: 'Estatutos de 2026',
                approvedOn: '2026-05-01',
                registeredOn: null,
                copyUrl: '/transparencia/normas/x/copia',
            },
            proposal: null,
        },
        {
            kind: 'internal_rules',
            url: '/transparencia/normas-de-regimen-interno',
            inForce: null,
            proposal: { assemblyOn: '2027-04-20' },
        },
    ];

    it('comes first after the introduction, with both kinds of rules', () => {
        const wrapper = mount(Index, {
            props: { introduction: [[{ text: 'Hola.', href: null }]], rules, documents: [] },
        });

        const sections = wrapper.findAll('section');
        expect(sections[0]?.attributes('data-testid')).toBe('transparency-introduction');
        expect(sections[1]?.attributes('data-testid')).toBe('transparency-rules');
        expect(sections[1]?.get('h2').text()).toBe('Normas de la asociación');

        const statutes = wrapper.get('[data-testid="transparency-rules-statutes"]');
        expect(statutes.text()).toContain('Aprobados en asamblea el 1 de mayo de 2026.');
        expect(statutes.text()).not.toContain('Inscritos');
        expect(
            statutes.get('[data-testid="transparency-rules-copy-statutes"]').attributes('href')
        ).toBe('/transparencia/normas/x/copia');
        expect(statutes.get('a:last-of-type').attributes('href')).toBe('/transparencia/estatutos');
        expect(statutes.get('a:last-of-type').text()).toBe('Leer los estatutos');

        const internal = wrapper.get('[data-testid="transparency-rules-internal_rules"]');
        expect(internal.text()).toContain('No hay una versión vigente publicada.');
        expect(internal.text()).toContain('Propuesta para la asamblea del 20 de abril de 2027');
        expect(internal.get('a').attributes('href')).toBe(
            '/transparencia/normas-de-regimen-interno'
        );
        expect(wrapper.find('[data-testid="transparency-rules-search"]').exists()).toBe(false);
    });

    it('offers no search when nothing is in force or proposed', () => {
        const wrapper = mount(Index, {
            props: {
                introduction: [],
                rules: rules.map((rule) => ({ ...rule, inForce: null, proposal: null })),
                documents: [],
                rulesSearchUrl: '/transparencia/normas/buscar',
            },
        });

        expect(wrapper.find('[data-testid="transparency-rules-search"]').exists()).toBe(false);
    });

    it('offers the search of the rules in the block', () => {
        const wrapper = mount(Index, {
            props: {
                introduction: [],
                rules,
                documents: [],
                rulesSearchUrl: '/transparencia/normas/buscar',
            },
        });

        const block = wrapper.get('[data-testid="transparency-rules"]');
        expect(block.find('[data-testid="transparency-rules-search"]').exists()).toBe(true);
        expect(block.get('form').attributes('role')).toBe('search');
        expect(block.get('label').text()).toBe('Buscar en las normas');
    });
});

describe('Transparency/RuleBook search', () => {
    it('comes after the title and what is shown, ahead of the index, with its results after the box', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue({
                ok: true,
                status: 200,
                json: () =>
                    Promise.resolve({
                        hits: [
                            {
                                title: 'Estatutos · Artículo 1. Nombre',
                                url: '/transparencia/estatutos#articulo-1',
                                meta: null,
                                snippet: [],
                            },
                        ],
                        more: false,
                        failed: false,
                    }),
            })
        );
        const wrapper = mount(RuleBook, {
            props: {
                book: book(),
                pageUrl: '/transparencia/estatutos',
                portalUrl: '/transparencia',
                searchUrl: '/transparencia/normas/buscar',
            },
        });
        await wrapper.get('input[type="search"]').setValue('nombre');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        vi.unstubAllGlobals();

        // The order of the document is the one of the keyboard, whatever the columns
        const html = wrapper.html();
        const places = [
            '<h1',
            'transparency-rules-version"',
            'type="search"',
            'aria-label="Artículos encontrados"',
            'transparency-rules-index',
        ].map((mark) => html.indexOf(mark));
        expect(places).not.toContain(-1);
        expect(places).toEqual([...places].sort((a, b) => a - b));
    });
});

describe('Transparency/RuleBook highlighting', () => {
    afterEach(async () => {
        const inertia = (await import('@inertiajs/vue3')) as unknown as { __page: { url: string } };
        inertia.__page.url = '/';
    });

    it('marks the words searched for, over the text, until cleared', async () => {
        const inertia = (await import('@inertiajs/vue3')) as unknown as { __page: { url: string } };
        inertia.__page.url = '/transparencia/estatutos?resaltar=ejemplo%20NOMBRE#articulo-1';

        const wrapper = mount(RuleBook, {
            props: {
                book: book(),
                pageUrl: '/transparencia/estatutos',
                portalUrl: '/transparencia',
                searchUrl: '/transparencia/normas/buscar',
            },
        });

        const article = wrapper.get('article#articulo-1');
        expect(article.findAll('mark').map((mark) => mark.text())).toEqual(['Nombre', 'Ejemplo']);
        // Still text: the <b> written in the article is not drawn
        expect(article.find('b').exists()).toBe(false);
        expect(wrapper.get('[data-testid="transparency-rules-highlight"]').text()).toContain(
            'Resaltado: "ejemplo", "NOMBRE"'
        );
        expect(wrapper.find('[data-testid="transparency-rules-search"]').exists()).toBe(true);

        await wrapper.get('[data-testid="transparency-rules-highlight"] button').trigger('click');

        expect(wrapper.findAll('mark')).toHaveLength(0);
        expect(wrapper.find('[data-testid="transparency-rules-highlight"]').exists()).toBe(false);
    });

    it('quotes the words the way of each language', async () => {
        const inertia = (await import('@inertiajs/vue3')) as unknown as { __page: { url: string } };
        inertia.__page.url = '/transparencia/estatutos?resaltar=ejemplo%20NOMBRE';

        const wrapper = mount(RuleBook, {
            props: {
                book: book(),
                pageUrl: '/transparencia/estatutos',
                portalUrl: '/transparencia',
            },
            global: {
                plugins: [
                    createI18n({
                        legacy: false,
                        locale: 'en',
                        messages: { en: moduleLocales.en },
                        missingWarn: false,
                    }),
                ],
            },
        });

        expect(wrapper.get('[data-testid="transparency-rules-highlight"]').text()).toContain(
            'Highlighted: "ejemplo", "NOMBRE"'
        );
    });

    it('draws what the address carries as text, never as HTML', () => {
        return import('@inertiajs/vue3').then((module) => {
            const inertia = module as unknown as { __page: { url: string } };
            inertia.__page.url =
                '/transparencia/estatutos?resaltar=%3Cscript%3Ealert(1)%3C%2Fscript%3E%20%3Cb%3Ellama%3C%2Fb%3E';

            const wrapper = mount(RuleBook, {
                props: {
                    book: book(),
                    pageUrl: '/transparencia/estatutos',
                    portalUrl: '/transparencia',
                },
            });

            const bar = wrapper.get('[data-testid="transparency-rules-highlight"]');
            expect(bar.text()).toContain('Resaltado: "script", "alert", "llama"');
            expect(bar.text()).not.toContain('<');
            expect(wrapper.find('script').exists()).toBe(false);
            expect(
                wrapper
                    .get('article#articulo-1')
                    .findAll('mark')
                    .map((mark) => mark.text())
            ).toEqual(['llama']);
        });
    });

    it('marks nothing without a search', () => {
        expect(mountPage().findAll('mark')).toHaveLength(0);
        expect(mountPage().find('[data-testid="transparency-rules-search"]').exists()).toBe(false);
    });
});
