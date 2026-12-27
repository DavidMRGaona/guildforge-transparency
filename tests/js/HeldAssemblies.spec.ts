import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { buttonClasses } from '@/utils/buttonClasses';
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

const notice = { title: 'Convocatoria de enero', url: '/transparencia/documentos/n1' };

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
                notice,
                minutes: [minutes],
            }),
            [],
            '2027-02-10'
        );

        expect(wrapper.get('h2').text()).toBe('Asambleas celebradas');
        expect(wrapper.text()).toContain('Actualizado el 10 de febrero de 2027');
        expect(wrapper.get('h3').text()).toBe('Asamblea general ordinaria');
        const when = wrapper.get('[data-testid="transparency-assembly-when"]');
        expect(when.attributes('datetime')).toBe('2027-01-20T19:00:00+01:00');
        expect(when.text()).toContain('20 de enero de 2027');
        expect(when.text()).toContain('19:00');
        expect(wrapper.get('[data-testid="transparency-assembly-place"]').text()).toBe(
            'Local social'
        );
        expect(
            wrapper
                .findAll('[data-testid="transparency-assembly-agenda"] li')
                .map((li) => li.text())
        ).toEqual(['Lectura del acta anterior', '<b>Cuentas</b> del ejercicio']);
        expect(wrapper.find('b').exists()).toBe(false);
        const link = wrapper.get('[data-testid="transparency-assembly-notice"]');
        expect(link.attributes('href')).toBe('/transparencia/documentos/n1');
        // Without the document's title, and told apart from the ones of other assemblies
        expect(link.text()).toBe(
            'Leer la convocatoria (Asamblea general ordinaria, 20 de enero de 2027)'
        );
        expect(link.get('.sr-only').text()).toBe(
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
        expect(years[1]?.find('[data-testid="transparency-assembly-place"]').exists()).toBe(false);
    });

    it('skips no heading level inside the folded years', () => {
        const wrapper = mountWith(assembly('a'), [{ year: 2026, assemblies: [assembly('b')] }]);

        expect(wrapper.findAll('h2, h3, h4, h5').map((heading) => heading.element.tagName)).toEqual(
            ['H2', 'H3', 'H4', 'H4', 'H3', 'H4', 'H5', 'H5']
        );
    });

    it('gathers when, where, the minutes and the notice in a box ahead of the agenda', () => {
        const wrapper = mountWith(assembly('a', { notice, minutes: [minutes] }));

        const box = wrapper.get('[data-testid="transparency-assembly-box"]');
        expect(box.find('[data-testid="transparency-assembly-agenda"]').exists()).toBe(false);

        // The order of the page is the one it is read in and the one the focus follows
        const html = wrapper.html();
        const places = [
            '<h3',
            'transparency-assembly-box',
            'transparency-assembly-when',
            'transparency-assembly-place',
            'transparency-held-minutes',
            'transparency-assembly-notice',
            'transparency-assembly-agenda',
        ].map((mark) => html.indexOf(mark));
        expect(places).not.toContain(-1);
        expect(places).toEqual([...places].sort((a, b) => a - b));
        for (const part of ['assembly-when', 'assembly-place', 'held-minutes', 'assembly-notice']) {
            expect(box.find(`[data-testid="transparency-${part}"]`).exists()).toBe(true);
        }
    });

    it('says in the box that the minutes are not available yet', () => {
        const wrapper = mountWith(assembly('a'));

        expect(
            wrapper
                .get('[data-testid="transparency-assembly-box"]')
                .find('[data-testid="transparency-held-no-minutes"]')
                .exists()
        ).toBe(true);
    });

    it('draws the notice as a button that is still a plain link to its file', () => {
        const link = mountWith(assembly('a', { notice })).get(
            '[data-testid="transparency-assembly-notice"]'
        );

        expect(link.element.tagName).toBe('A');
        expect(link.classes()).toEqual(
            buttonClasses({ variant: 'outline', block: true }).split(' ')
        );
    });

    it('names each assembly by its title and its date, so two of a kind are told apart', () => {
        const wrapper = mountWith(assembly('a'), [
            {
                year: 2026,
                assemblies: [
                    assembly('b', { heldAt: '2026-11-10T19:00:00+01:00' }),
                    assembly('c', { heldAt: '2026-06-20T18:00:00+02:00' }),
                ],
            },
        ]);

        // What a screen reader says: the texts the name points to, in order
        const names = wrapper.findAll('article').map((article) =>
            (article.attributes('aria-labelledby') ?? '')
                .split(' ')
                .map((id) => article.get(`#${id}`).text())
                .join(' ')
        );
        expect(names).toEqual([
            'Asamblea general ordinaria miércoles, 20 de enero de 2027, 19:00',
            'Asamblea general ordinaria martes, 10 de noviembre de 2026, 19:00',
            'Asamblea general ordinaria sábado, 20 de junio de 2026, 18:00',
        ]);
    });

    it('gives the earlier ones the same box, with a line between those of a year', () => {
        const wrapper = mountWith(assembly('a'), [
            { year: 2026, assemblies: [assembly('b'), assembly('c')] },
        ]);

        const articles = wrapper.get('details').findAll('article');
        expect(
            articles.map((one) => one.findAll('[data-testid="transparency-assembly-box"]').length)
        ).toEqual([1, 1]);
        expect(articles.map((one) => one.classes('border-t'))).toEqual([false, true]);
    });

    it('leaves no box alone on the right without an agenda', () => {
        const withAgenda = mountWith(assembly('a'));
        const without = mountWith(assembly('a', { agenda: [] }));
        const box = '[data-testid="transparency-assembly-box"]';

        expect(withAgenda.get(box).classes()).toContain('lg:col-start-2');
        expect(without.get(box).classes()).not.toContain('lg:col-start-2');
        expect(without.text()).not.toContain('Orden del día');
        expect(without.find('ol').exists()).toBe(false);
    });

    it('never shows a second call nor an online link, whatever arrives', () => {
        const extra = {
            ...assembly('a'),
            secondCallAt: '2027-01-20T19:30:00+01:00',
            onlineUrl: 'https://meet.example.org/asamblea',
        };
        const wrapper = mountWith(extra);

        expect(wrapper.findAll('dt').map((term) => term.text())).toEqual(['Fecha y hora', 'Lugar']);
        expect(wrapper.html()).not.toContain('meet.example.org');
    });

    describe('opened at one of its assemblies', () => {
        const scrolled: string[] = [];
        const earlier: Held['earlier'] = [
            { year: 2026, assemblies: [assembly('b')] },
            { year: 2025, assemblies: [assembly('c'), assembly('d')] },
        ];

        function mountAt(hash: string): VueWrapper {
            window.location.hash = hash;
            Element.prototype.scrollIntoView = vi.fn(function (this: Element) {
                scrolled.push(this.id);
            });

            return mount(HeldAssemblies, {
                props: { held: { latest: assembly('a'), earlier } },
                attachTo: document.body,
            });
        }

        function unfolded(wrapper: VueWrapper): (string | undefined)[] {
            return wrapper
                .findAll<HTMLDetailsElement>('details')
                .filter((year) => year.element.open)
                .map((year) => year.attributes('data-year'));
        }

        afterEach(() => {
            scrolled.length = 0;
            window.location.hash = '';
        });

        it('unfolds the year of an earlier one and goes to it', async () => {
            const wrapper = mountAt('#transparency-assembly-d');
            await flushPromises();

            expect(unfolded(wrapper)).toEqual(['2025']);
            expect(scrolled).toEqual(['transparency-assembly-d']);
        });

        it('leaves every year folded for the latest one or anything else', async () => {
            const latest = mountAt('#transparency-assembly-a');
            await flushPromises();
            expect(unfolded(latest)).toEqual([]);

            const other = mountAt('#transparency-board-title');
            await flushPromises();
            expect(unfolded(other)).toEqual([]);
            expect(scrolled).toEqual([]);
        });

        it('follows an address that changes with the page open', async () => {
            const wrapper = mountAt('');
            await flushPromises();
            expect(unfolded(wrapper)).toEqual([]);

            window.location.hash = '#transparency-assembly-b';
            window.dispatchEvent(new HashChangeEvent('hashchange'));
            await flushPromises();
            expect(unfolded(wrapper)).toEqual(['2026']);
        });
    });
});
