import { describe, expect, it } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import HeldAssemblies from '../../resources/js/components/HeldAssemblies.vue';
import type {
    AssemblyMinutes,
    HeldAssemblies as Held,
    HeldAssembly,
} from '../../resources/js/types/transparency';

const minutes: AssemblyMinutes = {
    id: 'm1',
    title: 'Acta de enero',
    kind: 'PDF',
    bytes: 1258291,
    url: '/transparencia/documentos/m1',
    approval: { status: 'approved', approvedOn: '2027-02-10' },
};

function assembly(id: string, over: Partial<HeldAssembly> = {}): HeldAssembly {
    return {
        id,
        kind: 'ordinary',
        title: 'Asamblea general ordinaria',
        // 19:00 in Madrid, whatever zone the browser running the test is in
        heldAt: '2027-01-20T19:00:00+01:00',
        place: 'Local social',
        agenda: ['Lectura del acta anterior', '<b>Cuentas</b> del ejercicio'],
        notice: null,
        minutes: [],
        ...over,
    };
}

function mountWith(
    latest: HeldAssembly,
    earlier: Held['earlier'] = [],
    updatedOn?: string
): VueWrapper {
    return mount(HeldAssemblies, { props: { held: { latest, earlier }, updatedOn } });
}

describe('HeldAssemblies', () => {
    it('shows the latest one in full: when, where, its agenda, its notice and its minutes', () => {
        const wrapper = mountWith(
            assembly('a', {
                notice: { title: 'Convocatoria de enero', url: '/transparencia/documentos/n1' },
                minutes: [minutes],
            }),
            [],
            '2027-02-10'
        );

        expect(wrapper.get('h2').text()).toBe('Asambleas celebradas');
        expect(wrapper.text()).toContain('Actualizado el 10 de febrero de 2027');
        expect(wrapper.get('h3').text()).toBe('Asamblea general ordinaria');
        const when = wrapper.get('[data-testid="transparency-held-when"]');
        expect(when.attributes('datetime')).toBe('2027-01-20T19:00:00+01:00');
        expect(when.text()).toContain('20 de enero de 2027');
        expect(when.text()).toContain('19:00');
        expect(wrapper.get('[data-testid="transparency-held-place"]').text()).toBe('Local social');
        expect(
            wrapper.findAll('[data-testid="transparency-held-agenda"] li').map((li) => li.text())
        ).toEqual(['Lectura del acta anterior', '<b>Cuentas</b> del ejercicio']);
        expect(wrapper.find('b').exists()).toBe(false);
        const notice = wrapper.get('[data-testid="transparency-held-notice"]');
        expect(notice.attributes('href')).toBe('/transparencia/documentos/n1');
        // Without the document's title, and told apart from the ones of other assemblies
        expect(notice.text()).toBe(
            'Leer la convocatoria (Asamblea general ordinaria, 20 de enero de 2027)'
        );
        expect(notice.get('.sr-only').text()).toBe(
            '(Asamblea general ordinaria, 20 de enero de 2027)'
        );
        const row = wrapper.get('[data-testid="transparency-held-minutes"]');
        expect(row.get('a').attributes('href')).toBe('/transparencia/documentos/m1');
        expect(row.get('a').text()).toBe('Acta de enero');
        expect(row.text()).toContain('PDF, 1,2 MB');
        expect(row.text()).toContain('Aprobada el 10 de febrero de 2027');
        expect(wrapper.find('details').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Asambleas anteriores');
    });

    it('lists every minutes sent, each with where it stands', () => {
        const wrapper = mountWith(
            assembly('a', {
                minutes: [
                    {
                        ...minutes,
                        id: 'm2',
                        title: 'Anexo',
                        approval: { status: 'pending', approvedOn: null },
                    },
                    minutes,
                ],
            })
        );

        const rows = wrapper.findAll('[data-testid="transparency-held-minutes"]');
        expect(rows.map((row) => row.get('a').text())).toEqual(['Anexo', 'Acta de enero']);
        expect(rows[0]?.text()).toContain('Pendiente de aprobación');
        expect(wrapper.findAll('h4').map((heading) => heading.text())).toEqual([
            'Actas',
            'Orden del día',
        ]);
    });

    it('says the minutes are not available yet when none arrive', () => {
        const wrapper = mountWith(assembly('a'));

        expect(wrapper.get('[data-testid="transparency-held-no-minutes"]').text()).toBe(
            'El acta todavía no está disponible.'
        );
        expect(wrapper.get('h4').text()).toBe('Acta');
        expect(wrapper.find('a').exists()).toBe(false);
    });

    it('folds the earlier ones by year in the order they arrive, with a real disclosure', () => {
        const wrapper = mountWith(assembly('a'), [
            { year: 2026, assemblies: [assembly('b'), assembly('c')] },
            { year: 2024, assemblies: [assembly('d', { place: null })] },
        ]);

        const years = wrapper.findAll('details');
        expect(years.map((year) => year.get('summary').text().replace(/\s+/g, ' '))).toEqual([
            '2026 2 asambleas',
            '2024 1 asamblea',
        ]);
        expect(years.every((year) => year.attributes('open') === undefined)).toBe(true);
        // `summary` is the first child: without it there the browser draws one of its own
        expect(years[0]?.element.firstElementChild?.tagName).toBe('SUMMARY');
        expect(
            years.map((year) => year.findAll('[data-testid="transparency-held-assembly"]').length)
        ).toEqual([2, 1]);
        expect(years[1]?.find('[data-testid="transparency-held-place"]').exists()).toBe(false);
    });

    it('skips no heading level inside the folded years', () => {
        const wrapper = mountWith(assembly('a'), [{ year: 2026, assemblies: [assembly('b')] }]);

        expect(wrapper.findAll('h2, h3, h4, h5').map((heading) => heading.element.tagName)).toEqual(
            ['H2', 'H3', 'H4', 'H4', 'H3', 'H4', 'H5', 'H5']
        );
    });
});
