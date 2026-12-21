/**
 * A calendar day (`YYYY-MM-DD`, no time, no zone) written out for people: «1 de marzo de 2027».
 * It is read and written in UTC, so no time zone can move it to another day.
 */
export function formatCalendarDay(day: string, locale: string): string {
    const [year, month, date] = day.split('-').map(Number);
    if (
        year === undefined ||
        month === undefined ||
        date === undefined ||
        [year, month, date].some(Number.isNaN)
    ) {
        return day;
    }

    return new Intl.DateTimeFormat(locale, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month - 1, date)));
}
