/** Loads a whole page of the site, for when asking for part of it is no use any more */
export function openPage(url: string): void {
    window.location.assign(url);
}
