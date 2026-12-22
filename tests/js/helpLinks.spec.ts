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
    it('opens the guide of the portal from its heading', () => {
        const wrapper = mount(Index, { props: { documents: [] } });

        expect(guides(wrapper)).toEqual(['transparency.site.portal']);
    });

    it('opens the guide on asking for documentation from its block', () => {
        const wrapper = mount(Index, {
            props: {
                documents: [],
                documentRequests: [],
                requestLimits: { document: 200, purpose: 1000 },
                requestUrl: '/transparencia/solicitudes',
            },
        });

        expect(guides(wrapper)).toEqual([
            'transparency.site.portal',
            'transparency.site.request-documents',
        ]);
        // The heading still names the section alone
        expect(wrapper.get('#transparency-requests-title').text()).toBe('Pedir documentación');
    });

    it('opens the guide on proposing an item from its block', () => {
        const wrapper = mount(Index, {
            props: {
                documents: [],
                agendaProposals: [],
                proposalLimits: { point: 300, reason: 1000 },
                proposalUrl: '/transparencia/propuestas',
            },
        });

        expect(guides(wrapper)).toEqual([
            'transparency.site.portal',
            'transparency.site.agenda-proposals',
        ]);
        expect(wrapper.get('#transparency-proposals-title').text()).toBe(
            'Proponer un punto para el orden del día'
        );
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
