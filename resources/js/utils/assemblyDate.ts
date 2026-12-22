import { VENUE_TIMEZONE } from '@/utils/datetime';

/**
 * When an assembly is or was held, written out with its time in the site's zone, whatever the
 * browser's is: «lunes, 1 de marzo de 2027, 19:00». What cannot be read is shown as it came.
 */
export function formatAssemblyDate(instant: string, locale: string): string {
    return write(instant, locale, { dateStyle: 'full', timeStyle: 'short' });
}

/**
 * The second call of an assembly as it is read under the first one: only its time when they are on
 * the same day («19:30»), its whole date otherwise. Both instants come in the site's zone.
 */
export function formatSecondCall(secondCall: string, firstCall: string, locale: string): string {
    return secondCall.slice(0, 10) === firstCall.slice(0, 10)
        ? write(secondCall, locale, { timeStyle: 'short' })
        : formatAssemblyDate(secondCall, locale);
}

function write(instant: string, locale: string, style: Intl.DateTimeFormatOptions): string {
    const date = new Date(instant);

    if (Number.isNaN(date.getTime())) {
        return instant;
    }

    return new Intl.DateTimeFormat(locale, { ...style, timeZone: VENUE_TIMEZONE }).format(date);
}
