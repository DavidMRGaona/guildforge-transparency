import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import DocumentUnavailable from '../../resources/js/pages/Transparency/DocumentUnavailable.vue';
import { nextTick } from 'vue';
import * as inertia from '@inertiajs/vue3';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import MembersOnly from '../../resources/js/pages/Transparency/MembersOnly.vue';
import type { TextLines } from '../../resources/js/types/transparency';

describe('Transparency/Index', () => {
    it('draws the introduction as paragraphs of text and links, never as HTML', () => {
        const introduction: TextLines = [
            [{ text: '<b>Cuentas</b> claras.', href: null }],
            [{ text: 'Segunda línea.', href: null }],
            [],
            [
                { text: 'Más en ', href: null },
                { text: 'https://example.org/estatutos', href: 'https://example.org/estatutos' },
            ],
        ];
        const wrapper = mount(Index, { props: { introduction, documents: [] } });

        const section = wrapper.get('[data-testid="transparency-introduction"]');
        const paragraphs = section.findAll('p');
        expect(paragraphs).toHaveLength(2);
        expect(paragraphs[0]?.text()).toContain('<b>Cuentas</b> claras.');
        expect(paragraphs[0]?.find('b').exists()).toBe(false);
        expect(paragraphs[0]?.findAll('br')).toHaveLength(1);

        const link = section.get('a');
        expect(link.attributes('href')).toBe('https://example.org/estatutos');
        expect(link.attributes('rel')).toBe('nofollow ugc noopener');
    });

    it('opens a path of the site as its own link, and nothing that only looks like one', () => {
        const wrapper = mount(Index, {
            props: {
                introduction: [
                    [
                        { text: 'las preguntas', href: '/ayuda/preguntas' },
                        { text: 'uno', href: '//evil.example' },
                        { text: 'dos', href: '/\\evil.example' },
                        { text: 'tres', href: 'ayuda' },
                        // The browser drops these, and is left with `//evil.example`
                        { text: 'cuatro', href: '/\t/evil.example' },
                        { text: 'cinco', href: '/\n/evil.example' },
                        { text: 'seis', href: '/\r\\evil.example' },
                    ],
                ],
                documents: [],
            },
        });

        const links = wrapper.get('[data-testid="transparency-introduction"]').findAll('a');
        expect(links).toHaveLength(1);
        expect(links[0]?.text()).toBe('las preguntas');
        expect(links[0]?.attributes('href')).toBe('/ayuda/preguntas');
        expect(links[0]?.attributes('rel')).toBeUndefined();
        expect(links[0]?.attributes('target')).toBeUndefined();
    });

    it('never links an address that is not http or https', () => {
        const wrapper = mount(Index, {
            props: {
                introduction: [[{ text: 'pulsa', href: 'javascript:alert(1)' }]],
                documents: [],
            },
        });

        expect(wrapper.find('a').exists()).toBe(false);
        expect(wrapper.text()).toContain('pulsa');
    });

    it('shows no introduction when none was written', () => {
        const wrapper = mount(Index, { props: { introduction: [], documents: [] } });

        expect(wrapper.find('h1').text()).toBe('Transparencia');
        expect(wrapper.find('[data-testid="transparency-introduction"]').exists()).toBe(false);
    });
});

describe('Transparency/MembersOnly', () => {
    it('says the section is for members only and leads back to the home page', () => {
        const wrapper = mount(MembersOnly);

        expect(wrapper.find('h1').text()).toBe('Esta sección es solo para socios');
        const home = wrapper.get('a');
        expect(home.attributes('href')).toBe('/');
        expect(home.text()).toBe('Volver a la portada');
    });
});

describe('Transparency/DocumentUnavailable', () => {
    it('says the document is not available now and leads back to the portal', () => {
        const wrapper = mount(DocumentUnavailable);

        expect(wrapper.find('h1').text()).toBe('El documento no está disponible ahora');
        expect(wrapper.text()).toContain('Inténtalo más tarde.');
        const back = wrapper.get('a');
        expect(back.attributes('href')).toBe('/transparencia');
        expect(back.text()).toBe('Volver al portal de transparencia');
    });
});

describe('Transparency/Index requests to the board', () => {
    const limits = { document: 200, purpose: 1000 };
    const URL = '/transparencia/solicitudes';

    it('offers the button at the end and shows the own requests with their state and answer, as text', async () => {
        const wrapper = mount(Index, {
            props: {
                introduction: [],
                documents: [],
                requestLimits: limits,
                requestUrl: URL,
                documentRequests: {
                    page: 1,
                    pages: 1,
                    items: [
                        {
                            id: 'a',
                            document: '<b>Acta de 2024</b>',
                            purpose: 'Leerla',
                            status: 'granted',
                            response: 'Publicada en <i>documentos</i>.',
                            createdAt: '2026-12-01T10:00:00+00:00',
                            createdOn: '01/12/2026',
                            closedAt: '2026-12-02T10:00:00+00:00',
                        },
                        {
                            id: 'b',
                            document: 'Cuentas',
                            purpose: 'Revisarlas',
                            status: 'pending',
                            response: null,
                            createdAt: '2026-12-03T10:00:00+00:00',
                            createdOn: '03/12/2026',
                            closedAt: null,
                        },
                    ],
                },
            },
        });

        expect(wrapper.find('[data-testid="transparency-request-open"]').exists()).toBe(true);
        const items = wrapper.findAll('[data-testid="transparency-request"]');
        expect(items).toHaveLength(2);
        expect(items[0]?.text()).toContain('<b>Acta de 2024</b>');
        expect(items[0]?.find('b').exists()).toBe(false);
        expect(items[0]?.get('[data-testid="transparency-request-status"]').text()).toBe(
            'Atendida'
        );
        expect(items[0]?.get('[data-testid="transparency-request-response"]').text()).toContain(
            '<i>documentos</i>'
        );
        expect(items[1]?.get('[data-testid="transparency-request-status"]').text()).toBe(
            'Pendiente'
        );
        expect(items[1]?.find('[data-testid="transparency-request-response"]').exists()).toBe(
            false
        );
    });

    it('opens the form with its limits', async () => {
        const wrapper = mount(Index, {
            props: {
                introduction: [],
                documents: [],
                requestLimits: limits,
                requestUrl: URL,
                documentRequests: { items: [], page: 1, pages: 1 },
            },
        });

        expect(wrapper.find('form').exists()).toBe(false);

        await wrapper.get('[data-testid="transparency-request-open"]').trigger('click');

        expect(wrapper.text()).toContain('Te quedan 1000 caracteres');
    });

    it('asks what is needed with an example of each kind, and the details only if wanted', async () => {
        const wrapper = mount(Index, {
            props: {
                documents: [],
                requestLimits: limits,
                requestUrl: URL,
                documentRequests: { items: [], page: 1, pages: 1 },
            },
        });

        const block = wrapper.get('[data-testid="transparency-requests"]');
        expect(block.get('h2').text()).toBe('Preguntar a la junta');
        expect(block.text()).toContain('la información que necesites sobre la asociación');
        const button = wrapper.get('[data-testid="transparency-request-open"]');
        expect(button.text()).toBe('Hacer una solicitud');
        // Read before the button, whatever side it is on
        const html = block.html();
        expect(html.indexOf('la información que necesites')).toBeLessThan(
            html.indexOf('transparency-request-open')
        );
        await button.trigger('click');

        expect(wrapper.get('label[for="request-document"]').text()).toBe('Qué necesitas');
        expect(wrapper.get('#request-document-hint').text()).toBe(
            'Por ejemplo: el acta de la asamblea de marzo de 2024, o cuánto se gastó en el local el año pasado.'
        );
        expect(wrapper.get('input[name="document"]').attributes('required')).toBeDefined();

        const details = wrapper.get('textarea[name="purpose"]');
        expect(wrapper.get('label[for="request-purpose"]').text()).toBe('Más detalles (opcional)');
        expect(wrapper.get('#request-purpose-hint').text()).toBe(
            'Si pides datos de otras personas, explica para qué los necesitas.'
        );
        expect(details.attributes('required')).toBeUndefined();
        expect(details.attributes('aria-describedby')).toBe(
            'request-purpose-hint request-purpose-count'
        );
    });

    it('leaves no empty line in a request without details', () => {
        const wrapper = mount(Index, {
            props: {
                documents: [],
                documentRequests: {
                    page: 1,
                    pages: 1,
                    items: [
                        {
                            id: 'a',
                            document: 'Cuánto se gastó en el local',
                            purpose: null,
                            status: 'pending',
                            response: null,
                            createdAt: '2026-12-01T10:00:00+00:00',
                            createdOn: '01/12/2026',
                            closedAt: null,
                        },
                    ],
                },
            },
        });

        const row = wrapper.get('[data-testid="transparency-request"]');
        expect(row.find('[data-testid="transparency-request-text"]').exists()).toBe(false);
        expect(row.text().replace(/\s+/g, ' ')).toBe(
            'Cuánto se gastó en el local 01/12/2026 Pendiente'
        );
    });
});

describe('Transparency/Index sending a request', () => {
    const limits = { document: 200, purpose: 1000 };
    const URL = '/transparencia/solicitudes';
    // What the Inertia stand-in records (tests/js/setup.ts)
    const recorded = inertia as unknown as {
        __posts: { url: string; options: { onSuccess?: (page: { props: object }) => void } }[];
        __forms: { errors: Record<string, string>; document: string; purpose: string }[];
    };

    async function openForm(): Promise<ReturnType<typeof mount>> {
        recorded.__posts.length = 0;
        recorded.__forms.length = 0;
        const wrapper = mount(Index, {
            props: {
                introduction: [],
                documents: [],
                requestLimits: limits,
                requestUrl: URL,
                documentRequests: { items: [], page: 1, pages: 1 },
            },
        });
        await wrapper.get('[data-testid="transparency-request-open"]').trigger('click');

        return wrapper;
    }

    it('posts what was written to the named route and closes the form when it was saved', async () => {
        const wrapper = await openForm();
        await wrapper.get('input[name="document"]').setValue('Acta de 2024');
        await wrapper.get('textarea[name="purpose"]').setValue('Leerla');

        await wrapper.get('form').trigger('submit');

        expect(recorded.__posts).toHaveLength(1);
        expect(recorded.__posts[0]?.url).toBe(URL);
        recorded.__posts[0]?.options.onSuccess?.({ props: {} });
        await nextTick();
        expect(wrapper.find('form').exists()).toBe(false);
        expect(recorded.__forms[0]?.document).toBe('');
    });

    it('shows the server errors next to their fields and keeps the counter described', async () => {
        const wrapper = await openForm();
        const form = recorded.__forms[0];
        form!.errors.document = 'Hay demasiadas solicitudes seguidas.';
        await nextTick();

        expect(wrapper.get('#request-document-error').text()).toContain('demasiadas');
        expect(wrapper.get('input[name="document"]').attributes('aria-describedby')).toBe(
            'request-document-hint request-document-count request-document-error'
        );
    });

    it('shows the error of the details next to them, with their help still described', async () => {
        const wrapper = await openForm();
        const form = recorded.__forms[0];
        form!.errors.purpose = 'El campo más detalles es demasiado largo.';
        await nextTick();

        expect(wrapper.get('#request-purpose-error').text()).toContain('demasiado largo');
        const details = wrapper.get('textarea[name="purpose"]');
        expect(details.attributes('aria-invalid')).toBe('true');
        expect(details.attributes('aria-describedby')).toBe(
            'request-purpose-hint request-purpose-count request-purpose-error'
        );
        expect(wrapper.get('input[name="document"]').attributes('aria-invalid')).toBe('false');
    });

    it('counts in code points, says when a text is too long and does not send it', async () => {
        const wrapper = await openForm();
        await wrapper.get('input[name="document"]').setValue('😀'.repeat(201));
        await wrapper.get('textarea[name="purpose"]').setValue('x'.repeat(999));

        expect(wrapper.text()).toContain('Te sobra 1 carácter');
        expect(wrapper.text()).toContain('Te queda 1 carácter');

        await wrapper.get('form').trigger('submit');
        expect(recorded.__posts).toHaveLength(0);
    });
});
