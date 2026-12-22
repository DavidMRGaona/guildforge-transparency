import { VENUE_TIMEZONE } from '@/utils/datetime';

/**
 * When an assembly is or was held, written out with its time in the site's zone, whatever the
 * browser's is: «lunes, 1 de marzo de 2027, 19:00». What cannot be read is shown as it came.
 */
export function formatAssemblyDate(instant: string, locale: string): string {
    const date = new Date(instant);

    if (Number.isNaN(date.getTime())) {
        return instant;
    }

    return new Intl.DateTimeFormat(locale, {
        dateStyle: 'full',
        timeStyle: 'short',
        timeZone: VENUE_TIMEZONE,
    }).format(date);
}
