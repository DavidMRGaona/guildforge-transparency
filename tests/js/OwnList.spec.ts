import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import * as inertia from '@inertiajs/vue3';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import type { AgendaProposal, DocumentRequest } from '../../resources/js/types/transparency';

// What the Inertia stand-in records (tests/js/setup.ts)
interface Reload {
    only: string[];
    data: Record<string, number>;
    replace: boolean;
    preserveUrl?: boolean;
    onCancelToken: (token: { cancel: () => void }) => void;
    onSuccess: () => void;
    onHttpException: (response: { status: number }) => boolean;
    onNetworkError: () => boolean;
    onFinish: (visit: { cancelled: boolean; interrupted: boolean }) => void;
}
const { __reloads: reloads, __forms: forms } = inertia as unknown as {
    __reloads: Reload[];
    __forms: Record<string, unknown>[];
};

/** How Inertia ends a visit */
const ended = { cancelled: false, interrupted: false };
const RETRY = 'No se ha podido cargar. Vuelve a intentarlo.';
const RELOAD =
    'Hay que recargar la página para ver las demás. Si estabas escribiendo algo, cópialo antes.';

/** One of the buttons that turn the page */
type Turn = ReturnType<VueWrapper['get']>;

type Sent = { title: string; text?: string | null; response?: string | null };

function request(id: number, { title, text = null, response = null }: Sent): DocumentRequest {
    return {
        id: `r${id}`,
        document: title,
        purpose: text,
        status: response === null ? 'pending' : 'granted',
        response,
        createdOn: '2027-02-15',
        answeredOn: response === null ? null : '2027-03-01',
    };
}

function proposal(id: number, { title, text = null, response = null }: Sent): AgendaProposal {
    return {
        id: `p${id}`,
        point: title,
        reason: text ?? '',
        status: response === null ? 'pending' : 'accepted',
        response,
        assembly: null,
        forComing: false,
        createdOn: '2027-02-15',
        answeredOn: response === null ? null : '2027-03-01',
    };
}

const lists = [
    {
        what: 'requests',
        prop: 'documentRequests',
        parameter: 'solicitudes',
        row: 'transparency-request',
        section: 'transparency-requests',
        heading: 'Tus solicitudes',
        pagesName: 'Páginas de tus solicitudes',
        taken: { requestLimits: { document: 200, purpose: 1000 }, requestUrl: '/s' },
        make: request,
    },
    {
        what: 'proposals',
        prop: 'agendaProposals',
        parameter: 'propuestas',
        row: 'transparency-proposal',
        section: 'transparency-proposals',
        heading: 'Tus propuestas',
        pagesName: 'Páginas de tus propuestas',
        taken: { proposalLimits: { point: 300, reason: 1000 }, proposalUrl: '/p' },
        make: proposal,
    },
];

describe.each(lists)('The list of own $what', (its) => {
    function props(sent: Sent[], page = 1, pages = 1): Record<string, unknown> {
        return { [its.prop]: { items: sent.map((one, id) => its.make(id, one)), page, pages } };
    }

    function shown(sent: Sent[], page = 1, pages = 1): VueWrapper {
        return mount(Index, {
            props: { ...its.taken, ...props(sent, page, pages) },
            attachTo: document.body,
        });
    }

    const rows = (wrapper: VueWrapper): ReturnType<VueWrapper['findAll']> =>
        wrapper.findAll(`[data-testid="${its.row}"]`);
    const button = (wrapper: VueWrapper, name: 'previous' | 'next'): Turn =>
        wrapper.get(`[data-testid="${its.row}-${name}"]`);

    beforeEach(() => {
        reloads.length = 0;
        forms.length = 0;
    });

    it('takes no room with none sent: only what the block is and its button', () => {
        const wrapper = shown([]);

        const section = wrapper.get(`[data-testid="${its.section}"]`);
        expect(section.find('h3').exists()).toBe(false);
        expect(section.text()).not.toContain('Todavía no has');
        expect(section.find('ul').exists()).toBe(false);
        expect(section.find(`[data-testid="${its.row}-open"]`).exists()).toBe(true);
    });

    it('folds each one behind what was sent, when and how it stands', () => {
        const wrapper = shown([
            { title: 'Pendiente', text: 'Con detalles' },
            { title: 'Respondida', text: 'Más', response: 'Aquí la tienes.' },
        ]);

        const folded = rows(wrapper).map((row) => row.get('details'));
        expect(folded.map((one) => one.attributes('open'))).toEqual([undefined, undefined]);
        // `summary` is the first child: without it there the browser draws one of its own
        expect(folded[0]?.element.firstElementChild?.tagName).toBe('SUMMARY');
        const closed = folded[1]?.get('summary').text().replace(/\s+/g, ' ');
        expect(closed).toContain('Respondida');
        expect(closed).toContain('Enviada el 15 de febrero de 2027');
        expect(closed).not.toContain('Aquí la tienes.');
        expect(folded[1]?.get(`[data-testid="${its.row}-response"]`).text()).toContain(
            'Aquí la tienes.'
        );
    });

    it('says in words the day it was sent and, once answered, the one of the answer', () => {
        const wrapper = shown([{ title: 'Pendiente' }, { title: 'Respondida', response: 'Sí.' }]);
        const day = (row: number, which: 'sent' | 'answered'): string | undefined => {
            const found = rows(wrapper)[row]?.find(`[data-testid="${its.row}-${which}"]`);

            return found?.exists() ? found.text() : undefined;
        };

        // The same words in both lists; how it was answered is what the mark says
        expect(day(0, 'sent')).toBe('Enviada el 15 de febrero de 2027');
        expect(day(0, 'answered')).toBeUndefined();
        expect(day(1, 'sent')).toBe('Enviada el 15 de febrero de 2027');
        expect(day(1, 'answered')).toBe('Respondida el 1 de marzo de 2027');
    });

    it('opens the first one only when it is answered and on the first page', () => {
        const answered = [
            { title: 'Uno', response: 'Sí.' },
            { title: 'Dos', response: 'No.' },
        ];
        const open = (wrapper: VueWrapper): boolean[] =>
            rows(wrapper).map((row) => row.get('details').attributes('open') !== undefined);

        expect(open(shown(answered))).toEqual([true, false]);
        expect(open(shown(answered, 2, 2))).toEqual([false, false]);
    });

    it('cuts a long title only while it is folded', () => {
        const title = 'Título larguísimo '.repeat(11).trim();
        const wrapper = shown([{ title, text: 'Detalles' }]);

        const heading = rows(wrapper)[0]?.get(`[data-testid="${its.row}-title"] > span`);
        expect(heading?.text()).toBe(title);
        // Never cut and then undone when open: the core's `line-clamp-2` would win
        expect(heading?.classes()).toContain('group-not-open:line-clamp-2');
        expect(heading?.classes()).not.toContain('line-clamp-2');
    });

    it('has no pages to turn when they all fit', () => {
        expect(
            shown([{ title: 'Una' }])
                .find('nav')
                .exists()
        ).toBe(false);
    });

    it('asks the server for the next page of this list alone', async () => {
        const wrapper = shown([{ title: 'Una' }], 2, 3);

        expect(wrapper.get('nav').attributes('aria-label')).toBe(its.pagesName);
        await button(wrapper, 'next').trigger('click');
        reloads[0]?.onSuccess();
        reloads[0]?.onFinish(ended);
        await button(wrapper, 'previous').trigger('click');

        // The address says which page it is, for a reload or an error of the form, without filling
        // the history
        expect(reloads.map(({ only, data, replace }) => ({ only, data, replace }))).toEqual([
            { only: [its.prop], data: { [its.parameter]: 3 }, replace: true },
            { only: [its.prop], data: { [its.parameter]: 1 }, replace: true },
        ]);
        expect(reloads[0]?.preserveUrl).toBeUndefined();
    });

    it('dims the list while the page is on its way, and says it is busy', async () => {
        const wrapper = shown([{ title: 'Una' }], 1, 2);
        const list = wrapper.get(`[data-testid="${its.section}"] ul`);
        expect(list.classes()).not.toContain('opacity-60');

        await button(wrapper, 'next').trigger('click');
        expect(list.classes()).toContain('opacity-60');
        expect(list.attributes('aria-busy')).toBe('true');

        reloads[0]?.onSuccess();
        reloads[0]?.onFinish(ended);
        await nextTick();
        expect(list.classes()).not.toContain('opacity-60');
        expect(list.attributes('aria-busy')).toBe('false');
    });

    it('turns one page at a time and none beyond the ends', async () => {
        const wrapper = shown([{ title: 'Una' }], 1, 2);

        expect(button(wrapper, 'previous').attributes('aria-disabled')).toBe('true');
        expect(button(wrapper, 'next').attributes('aria-disabled')).toBe('false');
        await button(wrapper, 'previous').trigger('click');
        expect(reloads).toHaveLength(0);

        await button(wrapper, 'next').trigger('click');
        await button(wrapper, 'next').trigger('click');
        expect(reloads).toHaveLength(1);
    });

    it('keeps the focus on the button, even at the end, and says which page it is', async () => {
        const wrapper = shown([{ title: 'Una' }], 1, 2);
        const status = wrapper.get('nav [role="status"]');
        expect(status.text()).toBe('Página 1 de 2');
        const next = button(wrapper, 'next');
        (next.element as HTMLElement).focus();

        await next.trigger('click');
        await wrapper.setProps(props([{ title: 'Otra' }], 2, 2));
        reloads[0]?.onSuccess();
        reloads[0]?.onFinish(ended);
        await nextTick();

        expect(rows(wrapper)[0]?.text()).toContain('Otra');
        expect(document.activeElement).toBe(next.element);
        // Said as disabled, never `disabled`: the browser would take the focus away
        expect(next.attributes('aria-disabled')).toBe('true');
        expect(next.attributes('disabled')).toBeUndefined();
        // The same element with another text, or a screen reader says nothing
        expect(wrapper.get('nav [role="status"]').element).toBe(status.element);
        expect(status.text()).toBe('Página 2 de 2');
    });

    it('keeps the buttons where they were on the screen when the page is shorter', async () => {
        const scrolled = vi.spyOn(window, 'scrollBy').mockImplementation(() => undefined);
        const wrapper = shown([{ title: 'Una' }, { title: 'Dos' }], 1, 2);
        const nav = wrapper.get('nav').element;
        vi.spyOn(nav, 'getBoundingClientRect').mockImplementation(
            () => ({ top: rows(wrapper).length * 100 }) as DOMRect
        );

        await button(wrapper, 'next').trigger('click');
        await wrapper.setProps(props([{ title: 'Tres' }], 2, 2));
        await nextTick();

        expect(scrolled).toHaveBeenCalledWith({ top: -100, behavior: 'instant' });
        scrolled.mockRestore();
    });

    const failed = `[data-testid="${its.row}-failed"]`;

    it.each([
        ['the server fails', (visit: Reload): boolean => visit.onHttpException({ status: 500 })],
        [
            'it is asked too often',
            (visit: Reload): boolean => visit.onHttpException({ status: 429 }),
        ],
        ['there is no network', (visit: Reload): boolean => visit.onNetworkError()],
    ])('says that it can be tried again when %s', async (_, fail) => {
        const wrapper = shown([{ title: 'Una' }], 1, 2);
        await button(wrapper, 'next').trigger('click');
        expect(wrapper.get(failed).text()).toBe('');

        // Handled here: nothing else is shown over the page
        expect(fail(reloads[0]!)).toBe(false);
        reloads[0]?.onFinish(ended);
        await nextTick();
        expect(wrapper.get(failed).text()).toBe(RETRY);
        expect(rows(wrapper)[0]?.text()).toContain('Una');

        await button(wrapper, 'next').trigger('click');
        expect(wrapper.get(failed).text()).toBe('');
        expect(reloads).toHaveLength(2);
    });

    it.each([
        // Another version of the site: Inertia drops the answer and only says that it ended
        ['the site has changed', (): void => undefined],
        [
            'the member is no longer one',
            (visit: Reload): void => void visit.onHttpException({ status: 403 }),
        ],
        [
            'the portal is gone',
            (visit: Reload): void => void visit.onHttpException({ status: 404 }),
        ],
    ])('says to reload when trying again is no use: %s', async (_, end) => {
        const wrapper = shown([{ title: 'Una' }], 1, 2);
        await button(wrapper, 'next').trigger('click');

        end(reloads[0]!);
        reloads[0]?.onFinish(ended);
        await nextTick();

        expect(wrapper.get(failed).text()).toBe(RELOAD);
    });

    it('takes the notice away when the list comes anew by another way', async () => {
        const wrapper = shown([{ title: 'Una' }], 1, 2);
        await button(wrapper, 'next').trigger('click');
        reloads[0]?.onNetworkError();
        reloads[0]?.onFinish(ended);
        await nextTick();
        expect(wrapper.get(failed).text()).toBe(RETRY);

        await wrapper.setProps(props([{ title: 'Nueva' }, { title: 'Una' }], 1, 2));

        expect(wrapper.get(failed).text()).toBe('');
    });

    it('drops the page on its way when one is sent, so it never covers the new one', async () => {
        const wrapper = shown([{ title: 'Una' }], 1, 2);
        const cancel = vi.fn(() => reloads[0]?.onFinish({ cancelled: true, interrupted: false }));
        await button(wrapper, 'next').trigger('click');
        reloads[0]?.onCancelToken({ cancel });

        const field = its.prop === 'documentRequests' ? 'document' : 'point';
        const form = forms.filter((one) => field in one).at(-1)!;
        form.processing = true;
        await nextTick();

        expect(cancel).toHaveBeenCalledOnce();
        expect(wrapper.get(failed).text()).toBe('');
        // Nor is another asked for until it is saved
        await button(wrapper, 'next').trigger('click');
        expect(reloads).toHaveLength(1);

        form.processing = false;
        await nextTick();
        await button(wrapper, 'next').trigger('click');
        expect(reloads).toHaveLength(2);
    });

    it('is still there for whoever sent some while none is taken', () => {
        const wrapper = mount(Index, { props: props([{ title: 'Una', response: 'Sí.' }], 1, 2) });

        const section = wrapper.get(`[data-testid="${its.section}"]`);
        expect(section.get('h2').text()).toContain(its.heading);
        expect(section.find('nav').exists()).toBe(true);
        expect(section.find(`[data-testid="${its.row}-open"]`).exists()).toBe(false);
    });
});

describe('A request with nothing more than its title', () => {
    it('is not drawn as something to open, and its title is read whole', () => {
        const wrapper = mount(Index, {
            props: {
                documentRequests: {
                    items: [request(1, { title: 'Estatutos' })],
                    page: 1,
                    pages: 1,
                },
            },
        });

        const row = wrapper.get('[data-testid="transparency-request"]');
        expect(row.find('details').exists()).toBe(false);
        expect(row.find('svg').exists()).toBe(false);
        // Not even `open="false"`, which the styles of something open would match
        expect(row.find('[open]').exists()).toBe(false);
        expect(row.text()).toContain('Pendiente');
        expect(
            row.get('[data-testid="transparency-request-title"] > span').classes()
        ).not.toContain('group-not-open:line-clamp-2');
    });
});
