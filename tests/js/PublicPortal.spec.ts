import { afterEach, describe, expect, it } from 'vitest';
import * as inertia from '@inertiajs/vue3';
import { mount } from '@vue/test-utils';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import RuleBook from '../../resources/js/pages/Transparency/RuleBook.vue';
import RulesBlock from '../../resources/js/components/RulesBlock.vue';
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
    parts: ['internal_rules', 'board', 'proposals'],
    reader: 'visitor',
    url: '/transparencia/entrar',
};

describe('the portal for whoever is not a member', () => {
    afterEach(() => {
        delete page.props.authSettings;
    });

    it('draws what is public and, under it, what members have besides', () => {
        const wrapper = mount(Index, {
            props: { rules: [statutes], rulesSearchUrl: '/buscar', membersOnly: visitor },
        });

        expect(wrapper.findAll('h2').map((title) => title.text())).toEqual([
            'Normas de la asociación',
            'Solo para socios',
        ]);
        const section = wrapper.get('[data-testid="transparency-members-only-parts"]');
        expect(section.findAll('h3').map((name) => name.text())).toEqual([
            'Normas de régimen interno',
            'Junta directiva',
            'Proponer un punto para el orden del día',
        ]);
        expect(section.text()).toContain('Quién ocupa cada cargo y desde cuándo.');
        expect(wrapper.text()).toContain('que puede consultar cualquiera');
        expect(wrapper.text()).not.toContain('a disposición de sus socios');
    });

    it('lets a visitor sign in and come back', () => {
        const wrapper = mount(Index, { props: { membersOnly: visitor } });

        const enter = wrapper.get('[data-testid="transparency-members-only-parts"] a');
        expect(enter.attributes('href')).toBe('/transparencia/entrar');
        expect(enter.text()).toBe('Iniciar sesión');
    });

    it('offers no way in where signing in is turned off', () => {
        page.props.authSettings = { loginEnabled: false };
        const wrapper = mount(Index, { props: { membersOnly: visitor } });

        expect(wrapper.find('[data-testid="transparency-members-only-parts"] a').exists()).toBe(
            false
        );
        // Nor asks for what cannot be done
        expect(wrapper.get('[data-testid="transparency-members-only-how"]').text()).toBe(
            'Estos apartados son solo para los socios de la asociación.'
        );
    });

    it('tells an account why it does not see them, and one to verify what to do', () => {
        const account = mount(Index, {
            props: { membersOnly: { ...visitor, reader: 'account', url: null } },
        });
        expect(account.get('[data-testid="transparency-members-only-how"]').text()).toContain(
            'Tu cuenta no tiene acceso'
        );
        expect(account.find('[data-testid="transparency-members-only-parts"] a').exists()).toBe(
            false
        );

        const unverified = mount(Index, {
            props: { membersOnly: { ...visitor, reader: 'unverified', url: '/verificar' } },
        });
        const verify = unverified.get('[data-testid="transparency-members-only-parts"] a');
        expect(verify.text()).toBe('Verificar mi correo');
        expect(verify.attributes('href')).toBe('/verificar');
    });

    it('draws no block of rules without public ones, and no empty list of parts', () => {
        const wrapper = mount(Index, { props: { membersOnly: { ...visitor, parts: [] } } });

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
