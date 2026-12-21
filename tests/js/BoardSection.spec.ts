import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import BoardSection from '../../resources/js/components/BoardSection.vue';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import type { BoardEntry } from '../../resources/js/types/transparency';

const entries: BoardEntry[] = [
    {
        position: 'Presidencia',
        name: 'Luis Pérez',
        startsOn: '2022-05-20',
        profileUrl: 'https://example.org/miembros/luis',
    },
    { position: 'Tesorería', name: '<b>Marta</b> Ruiz', startsOn: '2023-03-01', profileUrl: null },
];

describe('BoardSection', () => {
    it('lists each position with its name and the day it started', () => {
        const wrapper = mount(BoardSection, { props: { entries } });

        expect(wrapper.get('h2').text()).toBe('Junta directiva');
        const rows = wrapper.findAll('[data-testid="transparency-board-entry"]');
        expect(rows).toHaveLength(2);
        expect(rows[0]?.text()).toContain('Presidencia');
        expect(rows[0]?.text()).toContain('Luis Pérez');
        expect(rows[0]?.text()).toContain('Desde el 20 de mayo de 2022');
        expect(rows[1]?.text()).toContain('Desde el 1 de marzo de 2023');
    });

    it('links the name only when the server sent a profile address', () => {
        const wrapper = mount(BoardSection, { props: { entries } });
        const rows = wrapper.findAll('[data-testid="transparency-board-entry"]');

        const link = rows[0]?.get('a');
        expect(link?.attributes('href')).toBe('https://example.org/miembros/luis');
        expect(link?.text()).toBe('Luis Pérez');
        expect(rows[1]?.find('a').exists()).toBe(false);
    });

    it('draws names as text, never as HTML', () => {
        const wrapper = mount(BoardSection, { props: { entries } });

        expect(wrapper.text()).toContain('<b>Marta</b> Ruiz');
        expect(wrapper.find('b').exists()).toBe(false);
    });
});

describe('Transparency/Index board block', () => {
    it('shows the block when there are positions in force', () => {
        const wrapper = mount(Index, {
            props: { introduction: [], documents: [], board: entries },
        });

        expect(wrapper.find('[data-testid="transparency-board"]').exists()).toBe(true);
    });

    it('shows no block without positions in force', () => {
        const wrapper = mount(Index, { props: { introduction: [], documents: [], board: [] } });

        expect(wrapper.find('[data-testid="transparency-board"]').exists()).toBe(false);
    });
});
