import { describe, expect, it } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import AssociationSection from '../../resources/js/components/AssociationSection.vue';
import MembershipFigures from '../../resources/js/components/MembershipFigures.vue';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import type {
    AssociationFacts,
    MembershipFigures as Figures,
} from '../../resources/js/types/transparency';

const facts: AssociationFacts = {
    name: 'Asociación <b>Lúdica</b> de Ejemplo',
    taxId: 'G12345678',
    registry: null,
    address: null,
    foundedOn: '1998-04-23',
    scope: null,
    purposes: [
        [
            { text: 'Más en ', href: null },
            { text: 'https://example.org/fines', href: 'https://example.org/fines' },
        ],
    ],
    boardPay: 'unpaid',
};

const figures: Figures = {
    asOf: '2027-03-11',
    members: { count: 1287, source: 'register' },
    fees: [
        {
            label: 'Cuota ordinaria',
            amountCents: 2550,
            currency: 'EUR',
            period: 'Al año',
            memberType: null,
        },
        {
            label: 'Cuota reducida',
            amountCents: 1000,
            currency: 'USD',
            period: 'Al mes',
            memberType: 'Estudiante',
        },
        {
            label: 'Donativo',
            amountCents: 500,
            currency: 'JPY',
            period: 'Una vez',
            memberType: null,
        },
    ],
};

/** Intl separates the amount from its symbol with a no-break space */
function plain(text: string): string {
    return text.replace(/[\u00a0\u202f]/g, ' ');
}

function headings(wrapper: VueWrapper): string[] {
    return wrapper.findAll('h2, h3').map((heading) => heading.text());
}

describe('AssociationSection', () => {
    it('lists only the facts somebody wrote, as text', () => {
        const wrapper = mount(AssociationSection, { props: { facts } });

        expect(wrapper.get('h2').text()).toBe('Datos de la asociación');
        expect(wrapper.findAll('dt').map((term) => term.text())).toEqual([
            'Denominación',
            'CIF',
            'Fecha de constitución',
            'Cargos de la junta',
            'Fines',
        ]);
        expect(wrapper.text()).toContain('Asociación <b>Lúdica</b> de Ejemplo');
        expect(wrapper.find('b').exists()).toBe(false);
        expect(wrapper.text()).toContain('23 de abril de 1998');
        expect(wrapper.text()).toContain('Gratuitos');
        expect(wrapper.get('a').attributes('rel')).toBe('nofollow ugc noopener');
    });
});

describe('MembershipFigures', () => {
    it('says how many members there are, where the figure comes from and that it is today’s', () => {
        const wrapper = mount(MembershipFigures, { props: { figures } });

        expect(wrapper.get('h2').text()).toBe('Socios en cifras');
        expect(wrapper.get('[data-testid="transparency-figures-members"]').text()).toMatch(
            /1\.?287\s*socios/
        );
        expect(wrapper.text()).toContain('Según el libro de socios');
        expect(wrapper.text()).toContain('A día de hoy, 11 de marzo de 2027');
    });

    it('writes each fee in its own currency, with who it is for', () => {
        const wrapper = mount(MembershipFigures, { props: { figures } });
        const rows = wrapper.findAll('[data-testid="transparency-figures-fee"]');

        expect(rows).toHaveLength(3);
        expect(plain(rows[0]?.text() ?? '')).toContain('25,50 €');
        expect(rows[0]?.text()).toContain('Al año');
        expect(plain(rows[1]?.text() ?? '')).toContain('10,00 US$');
        expect(rows[1]?.text()).toContain('Estudiante');
        // The yen has no minor unit: 500 is five hundred, not five
        expect(plain(rows[2]?.text() ?? '')).toMatch(/500 (JPY|¥)/);
    });

    it('tells one member apart, says when the figure comes from the accounts and shows no fees without any', () => {
        const wrapper = mount(MembershipFigures, {
            props: { figures: { ...figures, members: { count: 1, source: 'role' }, fees: [] } },
        });

        expect(wrapper.get('[data-testid="transparency-figures-members"]').text()).toMatch(
            /1\s*socio$/
        );
        expect(wrapper.text()).toContain('Según las cuentas de la web con el rol de socio');
        expect(wrapper.text()).not.toContain('Cuotas vigentes');
        expect(headings(wrapper)).toEqual(['Número de socios']);
    });

    it('shows the fees alone when the members cannot be counted, never a zero', () => {
        const wrapper = mount(MembershipFigures, {
            props: { figures: { ...figures, members: null } },
        });

        expect(wrapper.find('[data-testid="transparency-figures-members"]').exists()).toBe(false);
        // Once: the section is already about the fees
        expect(headings(wrapper)).toEqual(['Cuotas vigentes']);
    });

    it('is titled after both figures only with both of them', () => {
        const wrapper = mount(MembershipFigures, { props: { figures } });

        expect(headings(wrapper)).toEqual(['Socios en cifras', 'Cuotas vigentes']);
    });

    it.each([
        ['Cuota de socio regular', 'Regular', false],
        ['CUOTA DE SOCIO JÓVEN', 'joven', false],
        ['Cuota (socio familiar) 2027', 'Socio familiar', false],
        ['Regular', 'Regular', false],
        ['Cuota irregular', 'Regular', true],
        ['Cuota de socio', 'Socio familiar', true],
        ['Cuota familiar de socio', 'Socio familiar', true],
        ['Cuota ordinaria', 'Regular', true],
        ['Cuota C', 'C++', true],
        ['Cuota C', 'C#', true],
        ['Cuota C#', 'C#', false],
        ['Cuota joven/estudiante', 'Estudiante', false],
        ['Cuota ordinaria', '...', true],
    ])('says who "%s" is for (%s) unless its name does', (label, memberType, said) => {
        const wrapper = mount(MembershipFigures, {
            props: {
                figures: {
                    ...figures,
                    fees: [
                        { label, memberType, amountCents: 100, currency: 'EUR', period: 'Al año' },
                    ],
                },
            },
        });

        expect(wrapper.text().includes(`Para: ${memberType}`)).toBe(said);
    });
});

describe('Transparency/Index blocks', () => {
    const rules = [{ kind: 'statutes' as const, url: '/e', inForce: null, proposal: null }];
    const everything = {
        introduction: [[{ text: 'Hola', href: null }]],
        rules,
        assemblies: [
            {
                id: 'a',
                kind: 'ordinary' as const,
                title: 'Asamblea general ordinaria',
                startsAt: '2027-03-01T19:00:00+01:00',
                secondCallAt: null,
                place: 'Local',
                onlineUrl: null,
                agenda: ['Cuentas'],
                notice: null,
                calendarLinks: { google: 'https://g', outlook: 'https://o', ics: '/a.ics' },
            },
        ],
        heldAssemblies: {
            latest: {
                id: 'h',
                kind: 'ordinary' as const,
                title: 'Asamblea general ordinaria',
                heldAt: '2026-03-01T19:00:00+01:00',
                place: 'Local',
                agenda: ['Cuentas'],
                notice: null,
                minutes: [],
            },
            earlier: [],
        },
        association: facts,
        board: [{ position: 'Presidencia', name: 'Ana', startsOn: '2024-01-10', profileUrl: null }],
        figures,
        grants: [
            {
                year: 2026,
                awardedCents: 1,
                receivedCents: null,
                grants: [
                    {
                        id: 'g',
                        grantor: 'Ayuntamiento',
                        purpose: 'Ayudas',
                        awardedCents: 1,
                        receivedCents: null,
                        returnedCents: null,
                        amountsAsOf: null,
                        receivedApart: false,
                        resolutionUrl: null,
                    },
                ],
            },
        ],
        documents: [],
        documentRequests: { items: [], page: 1, pages: 1 },
        requestLimits: { document: 200, purpose: 1000 },
        requestUrl: '/s',
    };

    it('draws the blocks in their order, with one h1 and no heading level skipped', () => {
        const wrapper = mount(Index, { props: everything });

        expect(wrapper.findAll('h2').map((heading) => heading.text())).toEqual([
            'Presentación',
            'Normas de la asociación',
            'Próxima asamblea',
            'Asambleas celebradas',
            'Datos de la asociación',
            'Junta directiva',
            'Socios en cifras',
            'Subvenciones y ayudas públicas',
            'Documentos',
            'Preguntar a la junta',
        ]);

        const levels = wrapper
            .findAll('h1, h2, h3, h4, h5, h6')
            .map((heading) => Number(heading.element.tagName.slice(1)));
        expect(levels.filter((level) => level === 1)).toHaveLength(1);
        levels.forEach((level, index) => {
            expect(level - (levels[index - 1] ?? 0)).toBeLessThanOrEqual(1);
        });
    });

    it('says in each block when it was last updated, only where the server gave a day', () => {
        const wrapper = mount(Index, {
            props: {
                ...everything,
                updates: {
                    rules: '2027-01-10',
                    held_assemblies: '2027-02-04',
                    board: '2027-02-05',
                    documents: '2027-02-06',
                },
            },
        });

        const dateIn = (block: string): string | undefined => {
            const date = wrapper.find(
                `[data-testid="transparency-${block}"] [data-testid="transparency-block-updated"]`
            );

            return date.exists() ? date.text() : undefined;
        };

        expect(dateIn('rules')).toBe('Actualizado el 10 de enero de 2027');
        expect(dateIn('held-assemblies')).toBe('Actualizado el 4 de febrero de 2027');
        expect(dateIn('board')).toBe('Actualizado el 5 de febrero de 2027');
        expect(dateIn('documents')).toBe('Actualizado el 6 de febrero de 2027');
        expect(dateIn('grants')).toBeUndefined();
        expect(dateIn('figures')).toBeUndefined();
    });

    it('draws nothing of the blocks the server left out, and the rules always', () => {
        const wrapper = mount(Index, { props: { rules } });

        expect(wrapper.findAll('h2').map((heading) => heading.text())).toEqual([
            'Normas de la asociación',
        ]);
    });

    it('shows the requests already made without a way to send new ones when they are not taken', () => {
        const wrapper = mount(Index, {
            props: {
                rules,
                documentRequests: {
                    page: 1,
                    pages: 1,
                    items: [
                        {
                            id: 'a',
                            document: 'Acta de 2024',
                            purpose: 'Leerla',
                            status: 'granted',
                            response: 'Publicada.',
                            createdOn: '2026-12-01',
                            answeredOn: null,
                        },
                    ],
                },
            },
        });

        expect(wrapper.find('[data-testid="transparency-request-open"]').exists()).toBe(false);
        const block = wrapper.get('[data-testid="transparency-requests"]');
        expect(block.get('h2').text()).toBe('Tus solicitudes a la junta');
        expect(block.text()).toContain('Ahora no se admiten solicitudes nuevas');
        expect(block.text()).toContain('Publicada.');
    });
});
