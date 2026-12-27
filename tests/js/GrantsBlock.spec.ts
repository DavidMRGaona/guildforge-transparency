import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import GrantsBlock from '../../resources/js/components/GrantsBlock.vue';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import type { PortalGrantYear } from '../../resources/js/types/transparency';

const years: PortalGrantYear[] = [
    {
        year: 2025,
        awardedCents: 123456,
        receivedCents: 100000,
        grants: [
            {
                id: 'a',
                grantor: 'Ayuntamiento',
                purpose: 'Local de <b>ensayo</b>',
                awardedCents: 123456,
                receivedCents: 100000,
                returnedCents: 2550,
                amountsAsOf: '2027-04-10',
                receivedApart: false,
                resolutionUrl: '/transparencia/documentos/abc',
            },
        ],
    },
    {
        year: 2024,
        awardedCents: 5000,
        receivedCents: null,
        grants: [
            {
                id: 'b',
                grantor: 'Diputación',
                purpose: 'Juventud',
                awardedCents: 5000,
                receivedCents: null,
                returnedCents: null,
                amountsAsOf: null,
                receivedApart: false,
                resolutionUrl: null,
            },
        ],
    },
];

describe('GrantsBlock', () => {
    it('draws one group per year in the order it receives them', () => {
        const wrapper = mount(GrantsBlock, { props: { years } });

        expect(wrapper.get('h2').text()).toBe('Subvenciones y ayudas públicas');
        const groups = wrapper.findAll('[data-testid="transparency-grants-year"]');
        expect(groups.map((group) => group.get('h3').text())).toEqual(['2025', '2024']);
    });

    it('formats amounts as euros from the cents', () => {
        const wrapper = mount(GrantsBlock, { props: { years } });
        const first = wrapper.findAll('[data-testid="transparency-grants-year"]')[0];

        expect(first?.get('[data-testid="transparency-grants-total-awarded"]').text()).toMatch(
            /^Total concedido: 1\.234,56\s€$/
        );
        expect(first?.get('[data-testid="transparency-grants-total-received"]').text()).toMatch(
            /^Total cobrado: 1\.000,00\s€$/
        );
    });

    it('shows the received total only for a year that has one', () => {
        const wrapper = mount(GrantsBlock, { props: { years } });
        const second = wrapper.findAll('[data-testid="transparency-grants-year"]')[1];

        expect(second?.find('[data-testid="transparency-grants-total-received"]').exists()).toBe(
            false
        );
        expect(second?.text()).not.toContain('Cobrado');
    });

    it('tells what was given back and the day of the amounts only when there is one', () => {
        const wrapper = mount(GrantsBlock, { props: { years } });
        const rows = wrapper.findAll('[data-testid="transparency-grant"]');

        expect(rows[0]?.get('[data-testid="transparency-grant-returned"]').text()).toMatch(
            /^Devuelto:\s*25,50\s€$/
        );
        expect(rows[0]?.get('[data-testid="transparency-grant-as-of"]').text()).toBe(
            'Importes a 10 de abril de 2027'
        );
        expect(rows[1]?.text()).not.toContain('Devuelto');
        expect(rows[1]?.text()).not.toContain('Importes a');
    });

    it('leaves what was received out of the day when somebody wrote it', () => {
        const apart = years.map((year) => ({
            ...year,
            grants: year.grants.map((grant) => ({ ...grant, receivedApart: true })),
        }));
        const wrapper = mount(GrantsBlock, { props: { years: apart } });

        expect(wrapper.get('[data-testid="transparency-grant-as-of"]').text()).toBe(
            'Importes a 10 de abril de 2027, salvo lo cobrado'
        );
    });

    it('links the resolution only when the server sent an address', () => {
        const wrapper = mount(GrantsBlock, { props: { years } });
        const rows = wrapper.findAll('[data-testid="transparency-grant"]');

        expect(rows[0]?.get('a').attributes('href')).toBe('/transparencia/documentos/abc');
        expect(rows[1]?.find('a').exists()).toBe(false);
    });

    it('draws texts as text, never as HTML', () => {
        const wrapper = mount(GrantsBlock, { props: { years } });

        expect(wrapper.find('b').exists()).toBe(false);
        expect(wrapper.text()).toContain('Local de <b>ensayo</b>');
    });
});

describe('Index with grants', () => {
    const base = { introduction: [], documents: [] };

    it('shows the block when there are grants', () => {
        const wrapper = mount(Index, { props: { ...base, grants: years } });

        expect(wrapper.find('[data-testid="transparency-grants"]').exists()).toBe(true);
    });

    it('leaves the block out without grants', () => {
        const wrapper = mount(Index, { props: { ...base, grants: [] } });

        expect(wrapper.find('[data-testid="transparency-grants"]').exists()).toBe(false);
    });
});
