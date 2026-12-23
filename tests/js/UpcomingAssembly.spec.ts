import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import UpcomingAssembly from '../../resources/js/components/UpcomingAssembly.vue';
import Index from '../../resources/js/pages/Transparency/Index.vue';
import type { UpcomingAssembly as Assembly } from '../../resources/js/types/transparency';

const assembly: Assembly = {
    id: '0193f5a0-0000-7000-8000-000000000001',
    kind: 'ordinary',
    title: 'Asamblea general ordinaria',
    // 19:00 in Madrid, whatever zone the browser running the test is in
    startsAt: '2027-03-01T19:00:00+01:00',
    secondCallAt: null,
    place: 'Local social',
    onlineUrl: 'https://meet.example.org/asamblea',
    agenda: ['Lectura del acta anterior', '<b>Cuentas</b> del ejercicio'],
    notice: { title: 'Convocatoria de marzo', url: '/transparencia/documentos/abc' },
    calendarLinks: {
        google: 'https://calendar.google.com/calendar/render?action=TEMPLATE',
        outlook: 'https://outlook.live.com/calendar/0/deeplink/compose?rru=addevent',
        ics: '/transparencia/asambleas/abc/calendario.ics',
    },
};

describe('UpcomingAssembly', () => {
    it('shows the date and time in the site zone, the place and the agenda in order', () => {
        const wrapper = mount(UpcomingAssembly, { props: { assemblies: [assembly] } });

        expect(wrapper.get('h2').text()).toBe('Próxima asamblea');
        expect(wrapper.text()).toContain('Asamblea general ordinaria');
        const when = wrapper.get('[data-testid="transparency-assembly-when"]');
        expect(when.attributes('datetime')).toBe('2027-03-01T19:00:00+01:00');
        expect(when.text()).toContain('1 de marzo de 2027');
        expect(when.text()).toContain('19:00');
        expect(wrapper.get('[data-testid="transparency-assembly-place"]').text()).toBe(
            'Local social'
        );
        const items = wrapper.findAll('[data-testid="transparency-assembly-agenda"] li');
        expect(items.map((item) => item.text())).toEqual([
            'Lectura del acta anterior',
            '<b>Cuentas</b> del ejercicio',
        ]);
    });

    it.each([
        ['only its time on the same day', '2027-03-01T19:30:00+01:00', /^19:30$/],
        [
            'its whole date on another day',
            '2027-03-02T19:00:00+01:00',
            /2 de marzo de 2027.*19:00$/,
        ],
    ])('shows the second call under the date: %s', (_, secondCallAt, written) => {
        const wrapper = mount(UpcomingAssembly, {
            props: { assemblies: [{ ...assembly, secondCallAt }] },
        });

        const terms = wrapper.findAll('dt').map((term) => term.text());
        expect(terms).toEqual(['Fecha y hora', 'Segunda convocatoria', 'Lugar', 'En línea']);
        const second = wrapper.get('[data-testid="transparency-assembly-second-call"]');
        expect(second.attributes('datetime')).toBe(secondCallAt);
        expect(second.text()).toMatch(written);
    });

    it('tells the day of the second call by the site zone, not by UTC', () => {
        // 23:30 and 00:15 in Madrid: one day in UTC, two for the site
        const wrapper = mount(UpcomingAssembly, {
            props: {
                assemblies: [
                    {
                        ...assembly,
                        startsAt: '2027-03-01T23:30:00+01:00',
                        secondCallAt: '2027-03-02T00:15:00+01:00',
                    },
                ],
            },
        });

        expect(wrapper.get('[data-testid="transparency-assembly-second-call"]').text()).toContain(
            '2 de marzo'
        );
    });

    it('leaves no empty line without a second call', () => {
        const wrapper = mount(UpcomingAssembly, { props: { assemblies: [assembly] } });

        expect(wrapper.text()).not.toContain('Segunda convocatoria');
        expect(wrapper.find('[data-testid="transparency-assembly-second-call"]').exists()).toBe(
            false
        );
    });

    it('draws what the board wrote as text, never as HTML', () => {
        const wrapper = mount(UpcomingAssembly, { props: { assemblies: [assembly] } });

        expect(wrapper.find('b').exists()).toBe(false);
    });

    it('opens the online link in a new tab without passing the page on', () => {
        const wrapper = mount(UpcomingAssembly, { props: { assemblies: [assembly] } });
        const link = wrapper.get('[data-testid="transparency-assembly-online"]');

        expect(link.attributes('href')).toBe('https://meet.example.org/asamblea');
        expect(link.attributes('target')).toBe('_blank');
        expect(link.attributes('rel')).toBe('noopener noreferrer nofollow');
    });

    it('links the notice only when the server sent it', () => {
        const withNotice = mount(UpcomingAssembly, { props: { assemblies: [assembly] } });
        const notice = withNotice.get('[data-testid="transparency-assembly-notice"]');
        expect(notice.attributes('href')).toBe('/transparencia/documentos/abc');
        // A file, so a plain link; the document's title would only say again what the heading says
        expect(notice.element.tagName).toBe('A');
        expect(notice.text()).toBe(
            'Leer la convocatoria (Asamblea general ordinaria, 1 de marzo de 2027)'
        );
        expect(notice.get('.sr-only').text()).toBe(
            '(Asamblea general ordinaria, 1 de marzo de 2027)'
        );

        const without = mount(UpcomingAssembly, {
            props: { assemblies: [{ ...assembly, notice: null, onlineUrl: null }] },
        });
        expect(without.find('[data-testid="transparency-assembly-notice"]').exists()).toBe(false);
        expect(without.find('[data-testid="transparency-assembly-online"]').exists()).toBe(false);
    });

    it('offers the members their own calendar file next to Google and Outlook', async () => {
        const wrapper = mount(UpcomingAssembly, { props: { assemblies: [assembly] } });

        await wrapper.get('button[aria-haspopup="menu"]').trigger('click');
        const hrefs = wrapper.findAll('[role="menuitem"]').map((item) => item.attributes('href'));

        expect(hrefs).toEqual([
            assembly.calendarLinks.google,
            assembly.calendarLinks.outlook,
            assembly.calendarLinks.ics,
        ]);
    });

    it('keeps the box with the date and the buttons ahead of the agenda, as a phone shows them', () => {
        const wrapper = mount(UpcomingAssembly, { props: { assemblies: [assembly] } });

        const box = wrapper.get('[data-testid="transparency-assembly-box"]');
        for (const part of ['when', 'place', 'online', 'notice']) {
            expect(box.find(`[data-testid="transparency-assembly-${part}"]`).exists()).toBe(true);
        }
        expect(box.find('button[aria-haspopup="menu"]').exists()).toBe(true);
        expect(box.find('[data-testid="transparency-assembly-agenda"]').exists()).toBe(false);

        const html = wrapper.html();
        const places = [
            '<h3',
            'transparency-assembly-box',
            'aria-haspopup="menu"',
            'transparency-assembly-notice',
            'transparency-assembly-agenda',
        ].map((mark) => html.indexOf(mark));
        expect(places).not.toContain(-1);
        expect(places).toEqual([...places].sort((a, b) => a - b));
    });

    it('offers the calendar alone without a published notice', () => {
        const wrapper = mount(UpcomingAssembly, {
            props: { assemblies: [{ ...assembly, notice: null, place: null }] },
        });

        const box = wrapper.get('[data-testid="transparency-assembly-box"]');
        expect(box.findAll('button')).toHaveLength(1);
        expect(box.find('[data-testid="transparency-assembly-notice"]').exists()).toBe(false);
        expect(box.find('[data-testid="transparency-assembly-online"]').exists()).toBe(true);
    });

    it('lists every assembly of that day in order, under a plural heading', () => {
        const extraordinary: Assembly = {
            ...assembly,
            id: '0193f5a0-0000-7000-8000-000000000002',
            kind: 'extraordinary',
            title: 'Asamblea general extraordinaria',
            startsAt: '2027-03-01T20:30:00+01:00',
        };
        const wrapper = mount(UpcomingAssembly, {
            props: { assemblies: [assembly, extraordinary] },
        });

        expect(wrapper.get('h2').text()).toBe('Próximas asambleas');
        const items = wrapper.findAll('[data-testid="transparency-assembly-item"]');
        expect(items.map((item) => item.get('h3').text())).toEqual([
            'Asamblea general ordinaria',
            'Asamblea general extraordinaria',
        ]);
        // Each with its box, and each notice and article told apart by its name
        expect(wrapper.findAll('[data-testid="transparency-assembly-box"]')).toHaveLength(2);
        const names = wrapper
            .findAll('[data-testid="transparency-assembly-notice"]')
            .map((link) => link.text());
        expect(new Set(names).size).toBe(2);
        expect(items[1]?.attributes('aria-labelledby')).toBe(
            [
                items[1]?.get('h3').attributes('id'),
                items[1]?.get('[data-testid="transparency-assembly-when"]').attributes('id'),
            ].join(' ')
        );
        // A line between them, never above the first
        expect(items.map((item) => item.classes('border-t'))).toEqual([false, true]);
        expect(items[1]?.get('[data-testid="transparency-assembly-when"]').text()).toContain(
            '20:30'
        );
    });

    it('leaves neither an empty heading nor a box alone on the right without an agenda', () => {
        const wrapper = mount(UpcomingAssembly, {
            props: { assemblies: [{ ...assembly, agenda: [] }] },
        });

        expect(wrapper.text()).not.toContain('Orden del día');
        expect(wrapper.find('h4').exists()).toBe(false);
        expect(wrapper.get('[data-testid="transparency-assembly-box"]').classes()).not.toContain(
            'lg:col-start-2'
        );
    });

    it('shows no place when the assembly is online only', () => {
        const wrapper = mount(UpcomingAssembly, {
            props: { assemblies: [{ ...assembly, place: null }] },
        });

        expect(wrapper.find('[data-testid="transparency-assembly-place"]').exists()).toBe(false);
    });
});

describe('Transparency/Index assembly block', () => {
    it('shows the block after the rules and before the board', () => {
        const wrapper = mount(Index, {
            props: {
                introduction: [],
                documents: [],
                assemblies: [assembly],
                board: [
                    {
                        position: 'Presidencia',
                        name: 'Luis',
                        startsOn: '2022-05-20',
                        profileUrl: null,
                    },
                ],
            },
        });

        const html = wrapper.html();
        expect(wrapper.find('[data-testid="transparency-assembly"]').exists()).toBe(true);
        expect(html.indexOf('data-testid="transparency-assembly"')).toBeLessThan(
            html.indexOf('data-testid="transparency-board"')
        );
    });

    it('shows no block without an assembly', () => {
        const wrapper = mount(Index, {
            props: { introduction: [], documents: [], assembly: null },
        });

        expect(wrapper.find('[data-testid="transparency-assembly"]').exists()).toBe(false);
    });
});
