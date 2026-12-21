import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import DocumentsBlock from '../../resources/js/components/DocumentsBlock.vue';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import type { PortalDocumentGroup } from '../../resources/js/types/transparency';

const groups: PortalDocumentGroup[] = [
    {
        type: 'minutes',
        label: 'Actas de asamblea',
        byFiscalYear: false,
        documents: [
            {
                id: '0195f0c8-0000-7000-8000-000000000001',
                title: 'Acta de la asamblea de <b>marzo</b>',
                date: '2026-03-15',
                fiscalYear: null,
                description: 'Aprobada por unanimidad.',
                kind: 'PDF',
                bytes: 1_258_291,
                url: '/transparencia/documentos/0195f0c8-0000-7000-8000-000000000001',
                approval: { status: 'pending', approvedOn: null },
            },
        ],
    },
    {
        type: 'annual_accounts',
        label: 'Cuentas anuales',
        byFiscalYear: true,
        documents: [
            {
                id: '0195f0c8-0000-7000-8000-000000000002',
                title: 'Cuentas anuales corregidas',
                date: '2026-02-10',
                fiscalYear: 2025,
                description: null,
                kind: 'XLSX',
                bytes: 900,
                url: '/transparencia/documentos/0195f0c8-0000-7000-8000-000000000002',
                approval: null,
            },
            {
                id: '0195f0c8-0000-7000-8000-000000000003',
                title: 'Cuentas anuales',
                date: '2026-01-31',
                fiscalYear: 2025,
                description: null,
                kind: 'PDF',
                bytes: 2048,
                url: '/transparencia/documentos/0195f0c8-0000-7000-8000-000000000003',
                approval: null,
            },
            {
                id: '0195f0c8-0000-7000-8000-000000000004',
                title: 'Cuentas anuales',
                date: '2025-02-01',
                fiscalYear: 2024,
                description: null,
                kind: 'PDF',
                bytes: 2048,
                url: '/transparencia/documentos/0195f0c8-0000-7000-8000-000000000004',
                approval: null,
            },
        ],
    },
];

describe('DocumentsBlock', () => {
    it('lists each group with its heading, in the order the server sends', () => {
        const wrapper = mount(DocumentsBlock, { props: { groups } });

        const headings = wrapper.findAll('h3').map((heading) => heading.text());
        expect(headings).toEqual(['Actas de asamblea', 'Cuentas anuales']);
        expect(wrapper.find('[data-testid="transparency-documents-empty"]').exists()).toBe(false);
    });

    it('links each title to the site download route, as text and never as HTML', () => {
        const wrapper = mount(DocumentsBlock, { props: { groups } });

        const link = wrapper.get('[data-testid="transparency-documents-group-minutes"] a');
        expect(link.attributes('href')).toBe(
            '/transparencia/documentos/0195f0c8-0000-7000-8000-000000000001'
        );
        expect(link.text()).toContain('Acta de la asamblea de <b>marzo</b>');
        expect(link.find('b').exists()).toBe(false);
        expect(link.attributes('target')).toBeUndefined();
    });

    it('shows the date, the description, the kind and the size of each document', () => {
        const wrapper = mount(DocumentsBlock, { props: { groups } });

        const minutes = wrapper.get('[data-testid="transparency-documents-group-minutes"]');
        expect(minutes.get('time').attributes('datetime')).toBe('2026-03-15');
        expect(minutes.get('time').text()).toBe('15 de marzo de 2026');
        expect(minutes.text()).toContain('Aprobada por unanimidad.');
        expect(minutes.text()).toContain('PDF, 1,2 MB');
        // Not listed by fiscal year: no year headings
        expect(minutes.find('h4').exists()).toBe(false);
    });

    it('lists accounts, budgets and activity reports under a heading per fiscal year', () => {
        const wrapper = mount(DocumentsBlock, { props: { groups } });

        const accounts = wrapper.get(
            '[data-testid="transparency-documents-group-annual_accounts"]'
        );
        const sections = accounts.findAll('[data-testid="transparency-documents-section"]');
        expect(sections).toHaveLength(2);
        expect(sections[0]?.get('h4').text()).toBe('Ejercicio 2025');
        expect(
            sections[0]
                ?.findAll('[data-testid="transparency-document"] a')
                .map((link) => link.text())
        ).toEqual(['Cuentas anuales corregidas (XLSX, 900 B)', 'Cuentas anuales (PDF, 2 kB)']);
        expect(sections[1]?.get('h4').text()).toBe('Ejercicio 2024');
        expect(sections[1]?.findAll('[data-testid="transparency-document"]')).toHaveLength(1);
    });

    it('says whether minutes are pending or when they were approved, and nothing for the rest', () => {
        const approved: PortalDocumentGroup = {
            ...groups[0]!,
            documents: [
                {
                    ...groups[0]!.documents[0]!,
                    id: 'approved',
                    approval: { status: 'approved', approvedOn: '2027-03-01' },
                },
            ],
        };
        const wrapper = mount(DocumentsBlock, { props: { groups: [...groups, approved] } });

        const labels = wrapper
            .findAll('[data-testid="transparency-document-approval"]')
            .map((label) => label.text());
        expect(labels).toEqual(['Pendiente de aprobación', 'Aprobada el 1 de marzo de 2027']);
    });

    it('says so when nothing is published', () => {
        const wrapper = mount(DocumentsBlock, { props: { groups: [] } });

        expect(wrapper.get('h2').text()).toBe('Documentos');
        expect(wrapper.get('[data-testid="transparency-documents-empty"]').text()).toBe(
            'Todavía no hay documentos publicados.'
        );
        expect(wrapper.find('h3').exists()).toBe(false);
    });

    it('is part of the portal page', () => {
        const wrapper = mount(Index, { props: { introduction: [], documents: groups } });

        expect(wrapper.find('[data-testid="transparency-documents"]').exists()).toBe(true);
        expect(wrapper.findAll('[data-testid="transparency-document"]')).toHaveLength(4);
    });
});
