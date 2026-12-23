import { describe, expect, it } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import RuleBook from '../../resources/js/pages/Transparency/RuleBook.vue';

function guides(wrapper: VueWrapper): (string | undefined)[] {
    return wrapper
        .findAll('[data-testid="help-link"]')
        .map((link) => link.attributes('data-guide'));
}

describe('help links', () => {
    it('opens the guide of the portal from its heading and the one on the rules from their block', () => {
        const wrapper = mount(Index, { props: { documents: [] } });

        expect(guides(wrapper)).toEqual(['transparency.site.portal', 'transparency.site.rules']);
    });

    it('opens the guide on asking the board from its block', () => {
        const wrapper = mount(Index, {
            props: {
                documents: [],
                documentRequests: { items: [], page: 1, pages: 1 },
                requestLimits: { document: 200, purpose: 1000 },
                requestUrl: '/transparencia/solicitudes',
            },
        });

        expect(guides(wrapper)).toEqual([
            'transparency.site.portal',
            'transparency.site.rules',
            'transparency.site.request-documents',
        ]);
        // The heading still names the section alone
        expect(wrapper.get('#transparency-requests-title').text()).toBe('Preguntar a la junta');
    });

    it('opens the guide on proposing an item from its block', () => {
        const wrapper = mount(Index, {
            props: {
                documents: [],
                agendaProposals: { items: [], page: 1, pages: 1 },
                proposalLimits: { point: 300, reason: 1000 },
                proposalUrl: '/transparencia/propuestas',
            },
        });

        expect(guides(wrapper)).toEqual([
            'transparency.site.portal',
            'transparency.site.rules',
            'transparency.site.agenda-proposals',
        ]);
        expect(wrapper.get('#transparency-proposals-title').text()).toBe(
            'Proponer un punto para el orden del día'
        );
    });

    it('names each block in its help link, so they can be told apart', () => {
        const wrapper = mount(Index, {
            props: {
                documents: [],
                documentRequests: { items: [], page: 1, pages: 1 },
                requestLimits: { document: 200, purpose: 1000 },
                requestUrl: '/transparencia/solicitudes',
                agendaProposals: { items: [], page: 1, pages: 1 },
                proposalLimits: { point: 300, reason: 1000 },
                proposalUrl: '/transparencia/propuestas',
            },
        });
        const links = wrapper.findAll('section [data-testid="help-link"]');

        expect(links.map((link) => link.attributes('aria-label'))).toEqual([
            'Ayuda sobre "Normas de la asociación"',
            'Ayuda sobre "Preguntar a la junta"',
            'Ayuda sobre "Proponer un punto para el orden del día"',
        ]);
    });

    it('opens the guide on the rules from their page', () => {
        const wrapper = mount(RuleBook, {
            props: {
                book: {
                    kind: 'statutes',
                    versions: [],
                    current: null,
                    isDefault: false,
                    articles: [],
                },
                pageUrl: '/transparencia/estatutos',
                portalUrl: '/transparencia',
            },
        });

        expect(guides(wrapper)).toEqual(['transparency.site.rules']);
    });
});
