import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import DocumentUnavailable from '../../resources/js/pages/Transparency/DocumentUnavailable.vue';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import MembersOnly from '../../resources/js/pages/Transparency/MembersOnly.vue';
import type { TextLines } from '../../resources/js/types/transparency';

describe('Transparency/Index', () => {
    it('draws the introduction as paragraphs of text and links, never as HTML', () => {
        const introduction: TextLines = [
            [{ text: '<b>Cuentas</b> claras.', href: null }],
            [{ text: 'Segunda línea.', href: null }],
            [],
            [
                { text: 'Más en ', href: null },
                { text: 'https://example.org/estatutos', href: 'https://example.org/estatutos' },
            ],
        ];
        const wrapper = mount(Index, { props: { introduction, documents: [] } });

        const section = wrapper.get('[data-testid="transparency-introduction"]');
        const paragraphs = section.findAll('p');
        expect(paragraphs).toHaveLength(2);
        expect(paragraphs[0]?.text()).toContain('<b>Cuentas</b> claras.');
        expect(paragraphs[0]?.find('b').exists()).toBe(false);
        expect(paragraphs[0]?.findAll('br')).toHaveLength(1);

        const link = section.get('a');
        expect(link.attributes('href')).toBe('https://example.org/estatutos');
        expect(link.attributes('rel')).toBe('nofollow ugc noopener');
    });

    it('never links an address that is not http or https', () => {
        const wrapper = mount(Index, {
            props: {
                introduction: [[{ text: 'pulsa', href: 'javascript:alert(1)' }]],
                documents: [],
            },
        });

        expect(wrapper.find('a').exists()).toBe(false);
        expect(wrapper.text()).toContain('pulsa');
    });

    it('shows no introduction when none was written', () => {
        const wrapper = mount(Index, { props: { introduction: [], documents: [] } });

        expect(wrapper.find('h1').text()).toBe('Transparencia');
        expect(wrapper.find('[data-testid="transparency-introduction"]').exists()).toBe(false);
    });
});

describe('Transparency/MembersOnly', () => {
    it('says the section is for members only and leads back to the home page', () => {
        const wrapper = mount(MembersOnly);

        expect(wrapper.find('h1').text()).toBe('Esta sección es solo para socios');
        const home = wrapper.get('a');
        expect(home.attributes('href')).toBe('/');
        expect(home.text()).toBe('Volver a la portada');
    });
});

describe('Transparency/DocumentUnavailable', () => {
    it('says the document is not available now and leads back to the portal', () => {
        const wrapper = mount(DocumentUnavailable);

        expect(wrapper.find('h1').text()).toBe('El documento no está disponible ahora');
        expect(wrapper.text()).toContain('Inténtalo más tarde.');
        const back = wrapper.get('a');
        expect(back.attributes('href')).toBe('/transparencia');
        expect(back.text()).toBe('Volver al portal de transparencia');
    });
});
