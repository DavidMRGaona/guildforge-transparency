/** The size of a file as people read it: «820 B», «12,5 kB», «1,2 MB» */
export function formatFileSize(bytes: number, locale: string): string {
    const number = (value: number): string =>
        new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(value);

    if (bytes < 1024) {
        return `${number(bytes)} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${number(bytes / 1024)} kB`;
    }

    return `${number(bytes / (1024 * 1024))} MB`;
}
