/**
 * An amount in its currency's minor unit (cents for the euro, whole yens for the yen) written in
 * that currency and the site's language: «1.234,50 €». Thousands are always grouped, as the panel
 * writes them.
 */
export function formatMoney(minorUnits: number, currency: string, locale: string): string {
    const formatter = new Intl.NumberFormat(locale, {
        style: 'currency',
        currency,
        useGrouping: 'always',
    });
    const decimals = formatter.resolvedOptions().maximumFractionDigits ?? 2;

    return formatter.format(minorUnits / 10 ** decimals);
}
