import { beforeEach, describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import * as inertia from '@inertiajs/vue3';
import AgendaProposals from '../../resources/js/components/AgendaProposals.vue';
import type {
    AgendaProposal,
    AgendaProposalAssembly,
    OwnListPage,
} from '../../resources/js/types/transparency';

// What the Inertia stand-in records (tests/js/setup.ts)
const recorded = inertia as unknown as {
    __posts: { url: string; options: { onSuccess?: (page: { props: object }) => void } }[];
    __forms: { errors: Record<string, string>; point: string }[];
};

const taken = { limits: { point: 300, reason: 1000 }, url: '/transparencia/propuestas' };

const proposal: AgendaProposal = {
    id: 'a',
    point: '<b>Mesas</b> nuevas',
    reason: 'Las de ahora cojean.',
    status: 'pending',
    response: null,
    assembly: null,
    forComing: true,
    createdOn: '2027-02-15',
    answeredOn: null,
};

function page(items: AgendaProposal[]): OwnListPage<AgendaProposal> {
    return { items, page: 1, pages: 1 };
}

function next(overrides: Partial<AgendaProposalAssembly> = {}): AgendaProposalAssembly {
    return {
        name: 'asamblea general ordinaria',
        day: '2027-03-01',
        until: null,
        open: true,
        ...overrides,
    };
}

describe('AgendaProposals', () => {
    beforeEach(() => {
        recorded.__posts.length = 0;
        recorded.__forms.length = 0;
    });

    it.each([
        [null, 'Tu propuesta será para una próxima asamblea.'],
        [next(), 'Tu propuesta será para la asamblea general ordinaria del 1 de marzo de 2027.'],
        [
            next({ until: '2027-02-20' }),
            'Tu propuesta será para la asamblea general ordinaria del 1 de marzo de 2027. Puedes enviarla hasta el 20 de febrero de 2027, incluido.',
        ],
        [
            next({ until: '2027-03-01' }),
            'Tu propuesta será para la asamblea general ordinaria del 1 de marzo de 2027. Puedes enviarla hasta que empiece.',
        ],
        [
            next({ until: '2027-02-20', open: false }),
            'El plazo para proponer puntos para la asamblea general ordinaria del 1 de marzo de 2027 terminó el 20 de febrero de 2027. Tu propuesta será para una próxima asamblea.',
        ],
    ])('says which assembly a proposal sent now is for', (assembly, text) => {
        const wrapper = mount(AgendaProposals, { props: { ...taken, assembly } });

        expect(wrapper.get('[data-testid="transparency-proposal-for"]').text()).toBe(text);
    });

    it('says it is only a suggestion and leads to the statutes when there are some in force', async () => {
        const wrapper = mount(AgendaProposals, { props: { ...taken } });

        expect(wrapper.text()).toContain('no sustituye al procedimiento ni a los plazos');
        expect(wrapper.find('[data-testid="transparency-proposal-statutes"]').exists()).toBe(false);

        await wrapper.setProps({ statutesUrl: '/transparencia/estatutos' });
        expect(
            wrapper.get('[data-testid="transparency-proposal-statutes"]').attributes('href')
        ).toBe('/transparencia/estatutos');
    });

    it('shows the own ones as text, with the assembly each was for and the answer', () => {
        const wrapper = mount(AgendaProposals, {
            props: {
                ...taken,
                proposals: page([
                    proposal,
                    {
                        ...proposal,
                        id: 'b',
                        status: 'accepted',
                        response: 'La <i>llevaremos</i>.',
                        answeredOn: '2027-02-20',
                        assembly: {
                            name: 'asamblea general ordinaria',
                            day: '2027-03-01',
                            calledOff: false,
                        },
                        forComing: false,
                    },
                ]),
            },
        });

        const items = wrapper.findAll('[data-testid="transparency-proposal"]');
        expect(items).toHaveLength(2);
        expect(items[0]?.text()).toContain('<b>Mesas</b> nuevas');
        expect(items[0]?.find('b').exists()).toBe(false);
        expect(items[0]?.text()).toContain(
            'Enviada el 15 de febrero de 2027 para una próxima asamblea'
        );
        expect(items[0]?.get('[data-testid="transparency-proposal-status"]').text()).toBe(
            'Pendiente'
        );
        expect(items[0]?.find('[data-testid="transparency-proposal-response"]').exists()).toBe(
            false
        );
        expect(items[1]?.text()).toContain(
            'Enviada el 15 de febrero de 2027 para la asamblea general ordinaria del 1 de marzo de 2027'
        );
        // Which assembly it was for stays with the day it was sent, not with the one of the answer
        expect(items[1]?.get('[data-testid="transparency-proposal-answered"]').text()).toBe(
            'Respondida el 20 de febrero de 2027'
        );
        expect(items[1]?.get('[data-testid="transparency-proposal-status"]').text()).toBe(
            'Aceptada'
        );
        expect(items[1]?.get('[data-testid="transparency-proposal-response"]').text()).toContain(
            'La <i>llevaremos</i>.'
        );
    });

    it('says that the assembly was cancelled and, with the next one hidden, only the day it was sent', () => {
        const details = (overrides: Partial<AgendaProposal>): string =>
            mount(AgendaProposals, {
                props: {
                    ...taken,
                    proposals: page([{ ...proposal, forComing: false, ...overrides }]),
                },
            })
                .get('[data-testid="transparency-proposal-sent"]')
                .text();

        expect(
            details({
                assembly: {
                    name: 'asamblea general ordinaria',
                    day: '2027-03-01',
                    calledOff: true,
                },
            })
        ).toBe(
            'Enviada el 15 de febrero de 2027 para la asamblea general ordinaria del 1 de marzo de 2027 (desconvocada)'
        );
        expect(details({ assembly: null })).toBe('Enviada el 15 de febrero de 2027');
    });

    it('takes none without where to send them and keeps showing the own ones', () => {
        const wrapper = mount(AgendaProposals, { props: { proposals: page([proposal]) } });

        expect(wrapper.get('h2').text()).toBe('Tus propuestas para el orden del día');
        expect(wrapper.text()).toContain('Ahora no se admiten propuestas nuevas');
        expect(wrapper.find('button').exists()).toBe(false);
        expect(wrapper.find('[data-testid="transparency-proposal-for"]').exists()).toBe(false);
        expect(wrapper.findAll('[data-testid="transparency-proposal"]')).toHaveLength(1);
    });

    it('opens on the first field, sends what was written and closes once it is saved', async () => {
        const wrapper = mount(AgendaProposals, {
            props: { ...taken },
            attachTo: document.body,
        });
        await wrapper.get('[data-testid="transparency-proposal-open"]').trigger('click');
        await nextTick();
        const point = wrapper.get('input[name="point"]');
        expect(document.activeElement).toBe(point.element);

        await point.setValue('Comprar mesas');
        await wrapper.get('textarea[name="reason"]').setValue('Cojean');
        await wrapper.get('form').trigger('submit');

        expect(recorded.__posts.map((post) => post.url)).toEqual(['/transparencia/propuestas']);
        expect(recorded.__forms[0]?.point).toBe('Comprar mesas');
        recorded.__posts[0]?.options.onSuccess?.({ props: {} });
        await nextTick();
        expect(wrapper.find('form').exists()).toBe(false);
        expect(recorded.__forms[0]?.point).toBe('');
    });

    it('does not send a text that is too long and shows the errors of the server', async () => {
        const wrapper = mount(AgendaProposals, { props: { ...taken } });
        await wrapper.get('[data-testid="transparency-proposal-open"]').trigger('click');
        await wrapper.get('input[name="point"]').setValue('😀'.repeat(301));

        expect(wrapper.text()).toContain('Te sobra 1 carácter');
        await wrapper.get('form').trigger('submit');
        expect(recorded.__posts).toHaveLength(0);

        recorded.__forms[0]!.errors.point = 'Hay demasiadas propuestas seguidas.';
        await nextTick();
        expect(wrapper.get('#proposal-point-error').text()).toContain('demasiadas');
        expect(wrapper.get('input[name="point"]').attributes('aria-describedby')).toBe(
            'proposal-point-count proposal-point-error'
        );
    });
});
