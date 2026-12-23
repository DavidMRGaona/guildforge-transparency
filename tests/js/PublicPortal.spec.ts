import { afterEach, describe, expect, it } from 'vitest';
import * as inertia from '@inertiajs/vue3';
import { mount } from '@vue/test-utils';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import RuleBook from '../../resources/js/pages/Transparency/RuleBook.vue';
import RulesBlock from '../../resources/js/components/RulesBlock.vue';
import en from '../../resources/js/locales/en';
import es from '../../resources/js/locales/es';
import type { MembersOnly, RuleBookSummary } from '../../resources/js/types/transparency';

const page = (inertia as unknown as { __page: { props: Record<string, unknown> } }).__page;

const statutes: RuleBookSummary = {
    kind: 'statutes',
    url: '/transparencia/estatutos',
    inForce: {
        name: 'Estatutos',
        approvedOn: '2020-05-01',
        registeredOn: null,
        copyUrl: null,
    },
    proposal: null,
};

const visitor: MembersOnly = {
    parts: ['assemblies', 'documents'],
    more: true,
    reader: 'visitor',
    url: '/transparencia/entrar',
};

const strip = '[data-testid="transparency-members-only-parts"]';

function sentence(membersOnly: MembersOnly): string {
    return mount(Index, { props: { membersOnly } }).get(`${strip} p`).text();
}

describe('the portal for whoever is not a member', () => {
    afterEach(() => {
        delete page.props.authSettings;
    });

    it('draws what is public and, last, one strip without a title nor a list', () => {
        const wrapper = mount(Index, {
            props: { rules: [statutes], rulesSearchUrl: '/buscar', membersOnly: visitor },
        });

        expect(wrapper.findAll('h2').map((title) => title.text())).toEqual([
            'Normas de la asociación',
        ]);
        const section = wrapper.get(strip);
        expect(section.find('h2, h3, ul, li').exists()).toBe(false);
        expect(section.element.nextElementSibling).toBeNull();
        expect(wrapper.text()).toContain('que puede consultar cualquiera');
        expect(wrapper.text()).not.toContain('a disposición de sus socios');
    });

    it('names one part, two, and says there are others only when there are', () => {
        expect(sentence(visitor)).toBe(
            'Los socios pueden ver también las asambleas, los documentos y otros apartados.'
        );
        expect(sentence({ ...visitor, more: false })).toBe(
            'Los socios pueden ver también las asambleas y los documentos.'
        );
        expect(sentence({ ...visitor, parts: ['board'], more: false })).toBe(
            'Los socios pueden ver también la junta directiva.'
        );
    });

    it.each([
        'assemblies',
        'documents',
        'board',
        'statutes',
        'internal_rules',
        'association',
        'member_count',
        'fees',
        'grants',
        'requests',
        'proposals',
    ] as const)('has words for %s in both languages', (part) => {
        for (const messages of [es, en]) {
            expect(messages.transparency.membersOnlyParts.parts[part]).toMatch(/\S/);
        }
        expect(sentence({ ...visitor, parts: [part], more: false })).not.toContain(part);
    });

    it('lets a visitor sign in and come back', () => {
        const enter = mount(Index, { props: { membersOnly: visitor } }).get(`${strip} a`);

        expect(enter.attributes('href')).toBe('/transparencia/entrar');
        expect(enter.text()).toBe('Iniciar sesión');
    });

    it('offers no way in where signing in is turned off, and says the same', () => {
        page.props.authSettings = { loginEnabled: false };
        const wrapper = mount(Index, { props: { membersOnly: visitor } });

        expect(wrapper.find(`${strip} a`).exists()).toBe(false);
        expect(wrapper.get(strip).text()).toBe(
            'Los socios pueden ver también las asambleas, los documentos y otros apartados.'
        );
    });

    it('tells an account that is not a member the same, without a button', () => {
        const wrapper = mount(Index, {
            props: { membersOnly: { ...visitor, reader: 'account', url: null } },
        });

        expect(wrapper.find(`${strip} a`).exists()).toBe(false);
        expect(wrapper.get(strip).text()).toBe(
            'Los socios pueden ver también las asambleas, los documentos y otros apartados.'
        );
    });

    it('tells an account with its email to verify what to do, also with signing in turned off', () => {
        page.props.authSettings = { loginEnabled: false };
        const wrapper = mount(Index, {
            props: { membersOnly: { ...visitor, reader: 'unverified', url: '/verificar' } },
        });

        expect(wrapper.get(`${strip} p`).text()).toBe(
            'Los socios pueden ver también las asambleas, los documentos y otros apartados. ' +
                'Si eres socio, antes tienes que verificar tu correo.'
        );
        const verify = wrapper.get(`${strip} a`);
        expect(verify.text()).toBe('Verificar mi correo');
        expect(verify.attributes('href')).toBe('/verificar');
    });

    it('draws no block of rules without public ones, and no strip with nothing for members', () => {
        const wrapper = mount(Index, {
            props: { membersOnly: { ...visitor, parts: [], more: false } },
        });

        expect(wrapper.find('[data-testid="transparency-rules"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="transparency-members-only-parts"]').exists()).toBe(
            false
        );
    });

    it('gives a member the page of always', () => {
        const wrapper = mount(Index, { props: { rules: [statutes], documents: [] } });

        expect(wrapper.find('[data-testid="transparency-members-only-parts"]').exists()).toBe(
            false
        );
        expect(wrapper.text()).toContain('a disposición de sus socios');
    });

    it('says nothing of proposals by the search box', () => {
        const forEverybody = mount(RulesBlock, {
            props: { rules: [statutes], searchUrl: '/buscar', forMembers: false },
        });
        expect(forEverybody.text()).not.toContain('propuestas');
        expect(forEverybody.get('ul').classes()).not.toContain('md:grid-cols-2');

        const forMembers = mount(RulesBlock, {
            props: { rules: [statutes, { ...statutes }], searchUrl: '/buscar' },
        });
        expect(forMembers.text()).toContain('y en las propuestas');
        expect(forMembers.get('ul').classes()).toContain('md:grid-cols-2');
    });

    it('draws the public rules without the list of versions nor the copy', () => {
        const wrapper = mount(RuleBook, {
            props: {
                book: {
                    kind: 'statutes',
                    versions: [],
                    current: {
                        id: null,
                        name: 'Estatutos',
                        status: 'in_force',
                        assemblyOn: null,
                        approvedOn: '2020-05-01',
                        registeredOn: null,
                        repealedOn: null,
                        copyUrl: null,
                    },
                    isDefault: true,
                    articles: [],
                },
                pageUrl: '/transparencia/estatutos',
                portalUrl: '/transparencia',
                searchUrl: '/buscar',
                forMembers: false,
            },
        });

        expect(wrapper.find('[data-testid="transparency-rules-versions"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="transparency-rules-copy"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="transparency-rules-in-force"]').exists()).toBe(true);
        expect(wrapper.text()).not.toContain('propuestas');
    });
});
