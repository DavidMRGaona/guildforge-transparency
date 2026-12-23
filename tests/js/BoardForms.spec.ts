import { beforeEach, describe, expect, it } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import * as inertia from '@inertiajs/vue3';
import { useNotifications } from '@/composables/useNotifications';
import Index from '../../resources/js/pages/Transparency/Index.vue';

// What the Inertia stand-in records (tests/js/setup.ts)
interface Visit {
    onSuccess?: (page: { props: { flash: { success: string | null } } }) => void;
    onError?: (errors: object) => void;
    onFinish?: () => void;
}
interface RecordedForm {
    errors: Record<string, string>;
    processing: boolean;
    [field: string]: unknown;
}
const recorded = inertia as unknown as {
    __posts: { url: string; options: Visit }[];
    __forms: RecordedForm[];
};

/** What the server answers: Inertia keeps the same props when nothing in them changed */
const answer = { props: { flash: { success: 'Enviada.' } } };

const none = { items: [], page: 1, pages: 1 };
const requests = {
    documentRequests: none,
    requestLimits: { document: 200, purpose: 1000 },
    requestUrl: '/transparencia/solicitudes',
};
const proposals = {
    agendaProposals: none,
    proposalLimits: { point: 300, reason: 1000 },
    proposalUrl: '/transparencia/propuestas',
};

const forms = [
    {
        what: 'a request to the board',
        testid: 'transparency-request',
        section: 'transparency-requests',
        taken: requests,
        off: { documentRequests: undefined, requestLimits: undefined, requestUrl: undefined },
        line: { name: 'document', limit: 200 },
        paragraphs: 'purpose',
        refused: 'Tu solicitud no se ha enviado',
    },
    {
        what: 'a proposal for the agenda',
        testid: 'transparency-proposal',
        section: 'transparency-proposals',
        taken: proposals,
        off: { agendaProposals: undefined, proposalLimits: undefined, proposalUrl: undefined },
        line: { name: 'point', limit: 300 },
        paragraphs: 'reason',
        refused: 'Tu propuesta no se ha enviado',
    },
];

describe.each(forms)('The form of $what', (its) => {
    const line = `input[name="${its.line.name}"]`;
    const paragraphs = `textarea[name="${its.paragraphs}"]`;
    const openButton = `[data-testid="${its.testid}-open"]`;
    const sendButton = `[data-testid="${its.testid}-send"]`;

    async function opened(): Promise<{ wrapper: VueWrapper; form: RecordedForm }> {
        const wrapper = mount(Index, {
            props: { documents: [], ...its.taken },
            attachTo: document.body,
        });
        await wrapper.get(openButton).trigger('click');
        await nextTick();
        await wrapper.get(line).setValue('Lo que pido');
        await wrapper.get(paragraphs).setValue('Para algo');

        return { wrapper, form: recorded.__forms.find((form) => its.line.name in form)! };
    }

    /** As Inertia ends a visit: what it left first, then the form is no longer being sent */
    async function sent(form: RecordedForm, ending: (visit: Visit) => void): Promise<void> {
        form.processing = true;
        await nextTick();
        const visit = recorded.__posts[0]?.options ?? {};
        ending(visit);
        form.processing = false;
        visit.onFinish?.();
        await nextTick();
        await nextTick();
    }

    beforeEach(() => {
        recorded.__posts.length = 0;
        recorded.__forms.length = 0;
        useNotifications().clearAll();
    });

    it('puts the focus on the first field with an error', async () => {
        const { wrapper, form } = await opened();
        await wrapper.get('form').trigger('submit');

        await sent(form, () => {
            form.errors[its.paragraphs] = 'Escribe algo.';
        });

        expect(document.activeElement).toBe(wrapper.get(paragraphs).element);
        expect(wrapper.get(paragraphs).attributes('aria-invalid')).toBe('true');
        expect(wrapper.get(line).attributes('aria-invalid')).toBe('false');
    });

    it('draws one border in the active field, its own and not the one of the browser too', async () => {
        const { wrapper } = await opened();

        for (const field of [line, paragraphs]) {
            expect(wrapper.get(field).classes()).toContain('focus:outline-hidden');
        }

        // With an error its border and its ring are of the same colour too
        expect(wrapper.get(line).classes()).toContain('focus:border-primary-500');
        await wrapper.get(line).setValue('a'.repeat(its.line.limit + 1));
        expect(wrapper.get(line).classes()).toEqual(
            expect.arrayContaining(['border-error', 'focus:border-error', 'focus:ring-error'])
        );
        expect(wrapper.get(line).classes().join(' ')).not.toMatch(/border-default|primary-500/);
    });

    it('gives the focus back to the button that opened it, sent or cancelled', async () => {
        const { wrapper, form } = await opened();
        await wrapper.get('form').trigger('submit');
        await sent(form, (visit) => visit.onSuccess?.(answer));

        expect(wrapper.find('form').exists()).toBe(false);
        expect(document.activeElement).toBe(wrapper.get(openButton).element);

        await wrapper.get(openButton).trigger('click');
        await nextTick();
        expect(document.activeElement).toBe(wrapper.get(line).element);
        await wrapper.get(`[data-testid="${its.testid}-cancel"]`).trigger('click');
        await nextTick();
        expect(document.activeElement).toBe(wrapper.get(openButton).element);
    });

    it('says every time that it was sent, the same words twice included', async () => {
        const { wrapper, form } = await opened();
        const said = (): string[] =>
            useNotifications().notifications.value.map((notice) => notice.message);

        await wrapper.get('form').trigger('submit');
        await sent(form, (visit) => visit.onSuccess?.(answer));
        expect(said()).toEqual(['Enviada.']);

        await wrapper.get(openButton).trigger('click');
        await wrapper.get('form').trigger('submit');
        await sent(form, (visit) => visit.onSuccess?.(answer));
        expect(said()).toEqual(['Enviada.', 'Enviada.']);
    });

    it('marks a text that is too long, says so once and leads to it instead of sending it', async () => {
        const { wrapper } = await opened();
        const notice = `#${wrapper.get(line).attributes('id')}-too-long`;
        expect(wrapper.get(notice).attributes('role')).toBe('status');
        expect(wrapper.get(notice).text()).toBe('');

        await wrapper.get(line).setValue('a'.repeat(its.line.limit + 1));
        const said = wrapper.get(notice).text();
        expect(said).toBe('El texto es demasiado largo: acórtalo para poder enviarlo.');
        expect(wrapper.get(line).attributes('aria-invalid')).toBe('true');

        await wrapper.get(line).setValue('a'.repeat(its.line.limit + 2));
        expect(wrapper.get(notice).text()).toBe(said);

        (wrapper.get(paragraphs).element as HTMLTextAreaElement).focus();
        await wrapper.get('form').trigger('submit');
        expect(recorded.__posts).toHaveLength(0);
        expect(document.activeElement).toBe(wrapper.get(line).element);

        await wrapper.get(line).setValue('Corto');
        expect(wrapper.get(notice).text()).toBe('');
        expect(wrapper.get(line).attributes('aria-invalid')).toBe('false');
    });

    it('keeps what was written when they stopped being taken meanwhile, and says why it was not sent', async () => {
        const { wrapper, form } = await opened();
        await wrapper.get('form').trigger('submit');

        await wrapper.setProps({ documents: [], ...its.off });
        await sent(form, () => {
            form.errors.closed = 'Ahora no se admiten.';
        });

        expect((wrapper.get(line).element as HTMLInputElement).value).toBe('Lo que pido');
        expect((wrapper.get(paragraphs).element as HTMLTextAreaElement).value).toBe('Para algo');
        const refusal = wrapper.get(`[data-testid="${its.testid}-refused"]`);
        expect(refusal.text()).toContain(its.refused);
        expect(document.activeElement).toBe(refusal.element);
        expect(wrapper.find(sendButton).exists()).toBe(false);
        expect(wrapper.get(line).attributes('aria-invalid')).toBe('false');

        await wrapper.get('form').trigger('submit');
        expect(recorded.__posts).toHaveLength(1);

        // Closed by hand, nothing is left of a block that is off
        await wrapper.get(`[data-testid="${its.testid}-cancel"]`).trigger('click');
        expect(wrapper.find(`[data-testid="${its.section}"]`).exists()).toBe(false);
    });

    it('says why it was not sent even when they are taken again by then', async () => {
        const { wrapper, form } = await opened();
        await wrapper.get('form').trigger('submit');

        await sent(form, (visit) => visit.onError?.({ closed: 'Ahora no se admiten.' }));

        expect(wrapper.get(`[data-testid="${its.testid}-refused"]`).text()).toContain(its.refused);
        expect(wrapper.find(sendButton).exists()).toBe(true);
    });

    it('is not there while they are not taken and none was sent', () => {
        const wrapper = mount(Index, { props: { documents: [], ...its.off } });

        expect(wrapper.find(`[data-testid="${its.section}"]`).exists()).toBe(false);
    });
});

describe('Transparency/Index', () => {
    it('hands the proposals over with all they need', () => {
        const wrapper = mount(Index, {
            props: {
                documents: [],
                ...proposals,
                statutesUrl: '/transparencia/estatutos',
                proposalAssembly: {
                    name: 'asamblea general ordinaria',
                    day: '2027-03-01',
                    until: '2027-02-20',
                    open: true,
                },
                agendaProposals: {
                    page: 1,
                    pages: 1,
                    items: [
                        {
                            id: 'a',
                            point: 'Comprar mesas',
                            reason: 'Cojean',
                            status: 'pending',
                            response: null,
                            assembly: null,
                            forComing: true,
                            createdOn: '2027-02-15',
                            answeredOn: null,
                        },
                    ],
                },
                updates: { proposals: '2027-02-15' },
            },
        });

        const section = wrapper.get('[data-testid="transparency-proposals"]');
        expect(section.text()).toContain('hasta el 20 de febrero de 2027, incluido');
        expect(section.text()).toContain('Comprar mesas');
        expect(section.text()).toContain('15 de febrero de 2027');
        expect(
            section.get('[data-testid="transparency-proposal-statutes"]').attributes('href')
        ).toBe('/transparencia/estatutos');
    });
});
