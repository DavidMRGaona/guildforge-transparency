import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import * as inertia from '@inertiajs/vue3';
import { FormSelect } from '@/components/form';
import DocumentsBlock from '../../resources/js/components/DocumentsBlock.vue';
import Documents from '../../resources/js/pages/Transparency/Documents.vue';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import { documentsAddress } from '../../resources/js/utils/documentsAddress';
import { openPage } from '../../resources/js/utils/openPage';
import type {
    DocumentPage,
    DocumentTypeCount,
    PortalDocument,
} from '../../resources/js/types/transparency';

vi.mock('../../resources/js/utils/openPage', () => ({ openPage: vi.fn() }));

// What the Inertia stand-in records (tests/js/setup.ts)
interface Visit {
    url: string;
    only: string[];
    preserveState: boolean;
    preserveScroll: boolean;
    replace?: boolean;
    onSuccess: () => void;
    onHttpException: (response: { status: number }) => boolean;
    onNetworkError: () => boolean;
    onFinish: (visit: { cancelled: boolean; interrupted: boolean }) => void;
}
const { __visits: visits } = inertia as unknown as { __visits: Visit[] };

const URL = '/transparencia/documentos';
const ended = { cancelled: false, interrupted: false };

function document_(id: number, title = `Documento ${id}`): PortalDocument {
    return {
        id: `d${id}`,
        title,
        date: '2026-03-15',
        fiscalYear: null,
        description: null,
        kind: 'PDF',
        bytes: 2048,
        url: `${URL}/d${id}`,
        approval: null,
        type: 'Acta de reunión',
    };
}

function types(howMany: number): DocumentTypeCount[] {
    return Array.from({ length: howMany }, (_, index) => ({
        type: `t${index + 1}`,
        label: `Tipo <i>${index + 1}</i>`,
        count: index + 1,
    }));
}

describe('The documents of the portal when they are many', () => {
    function block(howMany: number): VueWrapper {
        return mount(DocumentsBlock, {
            props: {
                summary: { total: 27, latest: [document_(1), document_(2)], types: types(howMany) },
                url: URL,
            },
            attachTo: document.body,
        });
    }
    const links = (wrapper: VueWrapper): ReturnType<VueWrapper['findAll']> =>
        wrapper.findAll('[data-testid="transparency-documents-type"]');

    it('gives each document the id the search of the site links to', () => {
        const items = block(1).findAll('[data-testid="transparency-document"]');

        expect(items.map((item) => item.attributes('id'))).toEqual([
            'transparency-document-d1',
            'transparency-document-d2',
        ]);
    });

    it('shows the latest ones, each with its type, and the way to them all', () => {
        const wrapper = block(3);

        expect(wrapper.findAll('h3').map((heading) => heading.text())).toEqual([
            'Los más recientes',
            'Por tipo',
        ]);
        expect(wrapper.findAll('[data-testid="transparency-document"]')).toHaveLength(2);
        expect(wrapper.get('[data-testid="transparency-document-type"]').text()).toContain(
            'Acta de reunión'
        );
        const all = wrapper.get('[data-testid="transparency-documents-all"]');
        expect(all.text()).toBe('Ver los 27 documentos');
        expect(all.attributes('href')).toBe(URL);
        expect(wrapper.find('[data-testid="transparency-documents-empty"]').exists()).toBe(false);
    });

    it('counts each type, as text and never as HTML, and leads to its documents', () => {
        const [first, second] = links(block(3));

        expect(first?.attributes('href')).toBe(`${URL}?tipo=t1`);
        expect(first?.text()).toContain('Tipo <i>1</i>');
        expect(first?.get('.sr-only').text()).toBe('1 documento');
        expect(second?.get('.sr-only').text()).toBe('2 documentos');
    });

    it('shows eight types and the rest when asked for', async () => {
        const some = block(8);
        expect(links(some)).toHaveLength(8);
        expect(some.find('[data-testid="transparency-documents-more-types"]').exists()).toBe(false);

        const wrapper = block(9);
        const more = wrapper.get('[data-testid="transparency-documents-more-types"]');
        (more.element as HTMLElement).focus();
        expect(links(wrapper)).toHaveLength(8);
        expect(more.text()).toBe('Ver 1 tipo más');
        expect(more.attributes('aria-expanded')).toBe('false');

        await more.trigger('click');
        expect(links(wrapper)).toHaveLength(9);
        expect(more.text()).toBe('Ver menos tipos');
        expect(more.attributes('aria-expanded')).toBe('true');
        expect(document.activeElement).toBe(more.element);
    });

    it('is part of the portal page', () => {
        const wrapper = mount(Index, {
            props: {
                documentsSummary: { total: 11, latest: [document_(1)], types: types(1) },
                documentsUrl: URL,
            },
        });

        expect(wrapper.find('[data-testid="transparency-documents-summary"]').exists()).toBe(true);
    });
});

describe('The address of the documents', () => {
    it('says only what is asked for', () => {
        expect(documentsAddress(URL)).toBe(URL);
        expect(documentsAddress(URL, { text: '', type: null, year: null, page: 1 })).toBe(URL);
        expect(
            documentsAddress(URL, { text: 'peña & ñu', type: 'own_1', year: 2026, page: 3 })
        ).toBe(`${URL}?buscar=pe%C3%B1a+%26+%C3%B1u&tipo=own_1&anio=2026&pagina=3`);
    });
});

describe('The page of the documents', () => {
    function page(changes: Partial<DocumentPage> = {}, chosen = {}): DocumentPage {
        return {
            total: 27,
            page: 1,
            pages: 2,
            years: [
                { year: 2027, documents: [document_(1)] },
                { year: 2026, documents: [document_(2), document_(3)] },
            ],
            filters: {
                text: '',
                type: null,
                year: null,
                types: types(2),
                years: [2027, 2026],
                ...chosen,
            },
            ...changes,
        };
    }

    function shown(documents = page()): VueWrapper {
        return mount(Documents, {
            props: { documents, pageUrl: URL, portalUrl: '/transparencia' },
            attachTo: document.body,
        });
    }

    const found = '[data-testid="transparency-documents-found"]';
    const failed = '[data-testid="transparency-documents-failed"]';
    const clear = '[data-testid="transparency-documents-clear"]';

    async function answer(wrapper: VueWrapper, documents: DocumentPage): Promise<void> {
        await wrapper.setProps({ documents });
        visits.at(-1)?.onSuccess();
        visits.at(-1)?.onFinish(ended);
        await nextTick();
    }

    beforeEach(() => {
        visits.length = 0;
        vi.mocked(openPage).mockClear();
        Element.prototype.scrollIntoView = vi.fn();
    });

    it('lists them under a heading per year and says how many there are', () => {
        const wrapper = shown();

        expect(wrapper.get('h1').text()).toBe('Documentos');
        expect(wrapper.findAll('h2').map((heading) => heading.text())).toEqual(['2027', '2026']);
        expect(wrapper.findAll('[data-testid="transparency-document"]')).toHaveLength(3);
        expect(wrapper.get(found).text()).toBe('27 documentos. Página 1 de 2');
        expect(wrapper.find(clear).exists()).toBe(false);
        expect(wrapper.get('a').attributes('href')).toBe('/transparencia');
    });

    it('searches when it is sent, keeping the filters and starting at the first page', async () => {
        const wrapper = shown(page({ page: 2 }, { type: 't1', year: 2026 }));

        await wrapper.get('input[type="search"]').setValue('  junta ');
        expect(visits).toHaveLength(0);
        await wrapper.get('form').trigger('submit');

        expect(visits[0]?.url).toBe(`${URL}?buscar=junta&tipo=t1&anio=2026`);
        expect(visits[0]?.only).toEqual(['documents']);
        expect(visits[0]?.preserveState).toBe(true);
        expect(visits[0]?.preserveScroll).toBe(true);
        // Each search is a step back in the browser
        expect(visits[0]?.replace).toBeUndefined();
    });

    it('filters as soon as something is chosen, with the text on show', async () => {
        const wrapper = shown();
        const [type, year] = wrapper.findAllComponents(FormSelect);
        expect(type?.props('options')).toEqual([
            { value: 't1', label: 'Tipo <i>1</i> (1)' },
            { value: 't2', label: 'Tipo <i>2</i> (2)' },
        ]);

        await wrapper.get('input[type="search"]').setValue('acta');
        type?.vm.$emit('update:modelValue', 't2');
        expect(visits.at(-1)?.url).toBe(`${URL}?buscar=acta&tipo=t2`);

        await answer(wrapper, page({}, { text: 'acta', type: 't2' }));
        year?.vm.$emit('update:modelValue', 2026);
        expect(visits.at(-1)?.url).toBe(`${URL}?buscar=acta&tipo=t2&anio=2026`);

        await answer(wrapper, page({}, { text: 'acta', type: 't2', year: 2026 }));
        type?.vm.$emit('update:modelValue', '');
        expect(visits.at(-1)?.url).toBe(`${URL}?buscar=acta&anio=2026`);
    });

    it('announces what was found in the same place and leaves the focus where it was', async () => {
        const wrapper = shown();
        const status = wrapper.get(found);
        const input = wrapper.get('input[type="search"]');
        (input.element as HTMLElement).focus();

        await input.setValue('acta');
        await wrapper.get('form').trigger('submit');
        await answer(wrapper, page({ total: 1, pages: 1 }, { text: 'acta' }));

        expect(wrapper.get(found).element).toBe(status.element);
        expect(status.text()).toBe('1 documento');
        expect(document.activeElement).toBe(input.element);
        expect(wrapper.find('nav').exists()).toBe(false);
    });

    it('announces every answer, also one that reads as the one before', async () => {
        const wrapper = shown(page({ total: 1, pages: 1 }));
        const region = wrapper.get('[role="status"]');
        // Nothing has been asked for yet
        expect(region.text()).toBe('');

        for (const [index, type] of ['t1', 't2'].entries()) {
            wrapper.findAllComponents(FormSelect)[0]?.vm.$emit('update:modelValue', type);
            await nextTick();
            // Emptied meanwhile: the same words written over themselves are not said again
            expect(region.text(), String(index)).toBe('');
            await answer(wrapper, page({ total: 1, pages: 1 }, { type }));
            expect(region.text(), String(index)).toBe('1 documento');
        }

        expect(wrapper.get('[role="status"]').element).toBe(region.element);
    });

    it('keeps what it says out of what is being loaded', async () => {
        const wrapper = shown();
        await wrapper.get('form').trigger('submit');

        const busy = wrapper.get('[aria-busy="true"]');
        expect(busy.find('[data-testid="transparency-document"]').exists()).toBe(true);
        expect(busy.find('[role="status"]').exists()).toBe(false);
        expect(busy.find('[role="alert"]').exists()).toBe(false);
    });

    it('adds up the filters chosen before the first answer comes', async () => {
        const wrapper = shown();
        const [type, year] = wrapper.findAllComponents(FormSelect);

        type?.vm.$emit('update:modelValue', 't2');
        await nextTick();
        expect(type?.props('modelValue')).toBe('t2');
        year?.vm.$emit('update:modelValue', 2026);
        await nextTick();
        expect(visits.at(-1)?.url).toBe(`${URL}?tipo=t2&anio=2026`);
        expect(year?.props('modelValue')).toBe(2026);

        await wrapper.get('input[type="search"]').setValue('acta');
        await wrapper.get('form').trigger('submit');
        expect(visits.at(-1)?.url).toBe(`${URL}?buscar=acta&tipo=t2&anio=2026`);
    });

    it('takes every filter away while another is on its way', async () => {
        const wrapper = shown(page({}, { text: 'acta', type: 't1' }));
        const [type, year] = wrapper.findAllComponents(FormSelect);
        year?.vm.$emit('update:modelValue', 2026);
        await wrapper.get(clear).trigger('click');

        expect(visits.at(-1)?.url).toBe(URL);
        expect(type?.props('modelValue')).toBeNull();
        expect(year?.props('modelValue')).toBeNull();

        // And the next one starts from there
        type?.vm.$emit('update:modelValue', 't2');
        expect(visits.at(-1)?.url).toBe(`${URL}?tipo=t2`);
    });

    it('goes back to the filters of the list on show when the new one fails', async () => {
        const wrapper = shown(page({}, { text: 'acta', type: 't1' }));
        const [type, year] = wrapper.findAllComponents(FormSelect);
        const input = wrapper.get('input[type="search"]').element as HTMLInputElement;
        await wrapper.get(clear).trigger('click');
        expect(input.value).toBe('');
        visits.at(-1)?.onHttpException({ status: 500 });
        visits.at(-1)?.onFinish(ended);
        await nextTick();

        expect(type?.props('modelValue')).toBe('t1');
        expect(year?.props('modelValue')).toBeNull();
        expect(input.value).toBe('acta');
    });

    it('keeps what is written while the answer is on its way', async () => {
        const wrapper = shown();
        const input = wrapper.get('input[type="search"]');
        await input.setValue('acta');
        await wrapper.get('form').trigger('submit');
        await input.setValue('acta de junio');
        await answer(wrapper, page({}, { text: 'acta' }));
        expect((input.element as HTMLInputElement).value).toBe('acta de junio');

        // Untouched since it was sent, it reads as the server cleaned it
        await input.setValue('  convenio ');
        await wrapper.get('form').trigger('submit');
        await answer(wrapper, page({}, { text: 'convenio' }));
        expect((input.element as HTMLInputElement).value).toBe('convenio');
    });

    it('goes to the start of the new page, focus included', async () => {
        const wrapper = shown();
        await wrapper.get('input[type="search"]').setValue('sin enviar');
        await wrapper.get('[data-testid="transparency-documents-next"]').trigger('click');
        // What is being written has not been searched for
        expect(visits[0]?.url).toBe(`${URL}?pagina=2`);

        await answer(wrapper, page({ page: 2 }));
        const results = wrapper.get('[aria-label="Documentos encontrados"]').element;
        expect(document.activeElement).toBe(results);
        expect(results.scrollIntoView).toHaveBeenCalled();
        expect(wrapper.get(found).text()).toBe('27 documentos. Página 2 de 2');

        await wrapper.get('[data-testid="transparency-documents-next"]').trigger('click');
        expect(visits).toHaveLength(1);
    });

    it('says when there is nothing and takes the filters away without losing the focus', async () => {
        const wrapper = shown(
            page({ total: 0, pages: 1, years: [] }, { text: 'nada', type: 't1', year: 2026 })
        );

        expect(wrapper.get(found).text()).toBe('No hay ningún documento con lo que has elegido.');
        await wrapper.get(clear).trigger('click');
        expect(visits[0]?.url).toBe(URL);
        await answer(wrapper, page());

        expect(wrapper.find(clear).exists()).toBe(false);
        expect(document.activeElement).toBe(wrapper.get('input[type="search"]').element);
        expect((document.activeElement as HTMLInputElement).value).toBe('');
    });

    it('has nothing to look for with none published', () => {
        const wrapper = shown(page({ total: 0, pages: 1, years: [] }, { types: [], years: [] }));

        expect(wrapper.text()).toContain('Todavía no hay documentos publicados.');
        expect(wrapper.find('form').exists()).toBe(false);
    });

    it('goes back to an earlier search with its text', async () => {
        const wrapper = shown(page({}, { text: 'acta' }));

        await wrapper.setProps({ documents: page({}, { text: 'convenio' }) });

        const input = wrapper.get('input[type="search"]').element as HTMLInputElement;
        expect(input.value).toBe('convenio');
    });

    it('says that it can be tried again and keeps the list on show', async () => {
        const wrapper = shown();
        await wrapper.get('form').trigger('submit');
        expect(visits[0]?.onHttpException({ status: 500 })).toBe(false);
        visits[0]?.onFinish(ended);
        await nextTick();

        expect(wrapper.get(failed).text()).toBe('No se ha podido cargar. Vuelve a intentarlo.');
        // Whoever pressed a button below the list would not see it otherwise
        expect(wrapper.get(failed).element.scrollIntoView).toHaveBeenCalledWith({
            block: 'nearest',
            behavior: 'instant',
        });
        expect(wrapper.findAll('[data-testid="transparency-document"]')).toHaveLength(3);

        await wrapper.get('form').trigger('submit');
        expect(wrapper.get(failed).text()).toBe('');
    });

    it.each([
        ['the site has changed', (): void => undefined],
        [
            'the member is no longer one',
            (visit: Visit): void => void visit.onHttpException({ status: 403 }),
        ],
    ])('loads the whole page at the same address when %s', async (_, end) => {
        const wrapper = shown();
        wrapper.findAllComponents(FormSelect)[0]?.vm.$emit('update:modelValue', 't2');
        end(visits[0]!);
        visits[0]?.onFinish(ended);

        expect(openPage).toHaveBeenCalledExactlyOnceWith(`${URL}?tipo=t2`);
        await nextTick();
        expect(wrapper.get(failed).text()).toBe('');
    });

    it('goes by the last thing chosen when an earlier one is still on its way', async () => {
        const wrapper = shown();
        const [type] = wrapper.findAllComponents(FormSelect);
        type?.vm.$emit('update:modelValue', 't1');
        type?.vm.$emit('update:modelValue', 't2');
        visits[0]?.onFinish({ cancelled: false, interrupted: true });
        await nextTick();

        expect(openPage).not.toHaveBeenCalled();
        expect(wrapper.find('[aria-busy="true"]').exists()).toBe(true);
        visits[1]?.onSuccess();
        visits[1]?.onFinish(ended);
        await nextTick();
        expect(wrapper.find('[aria-busy="true"]').exists()).toBe(false);
    });
});
