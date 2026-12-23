/**
 * Highlighting what was searched in the rules, done in the browser over plain text: pieces of the
 * text marked as a match or not, drawn as text (never HTML). Matching ignores case and accents
 * («cuotas» finds «Cuotas», «asamblea» finds «Asamblea», «regimen» finds «régimen») while the
 * pieces keep the text exactly as written.
 */

export interface HighlightPiece {
    text: string;
    match: boolean;
}

/**
 * Words shorter than this are not highlighted («de», «la», «y» would mark half the page), unless
 * they are all that was searched for
 */
const MIN_TERM_LENGTH = 3;

/** At most this many words of a query are highlighted */
const MAX_TERMS = 10;

/** What is read of the address at most: the server takes no longer search */
export const MAX_QUERY_LENGTH = 200;

/** Name of the address parameter that carries the words to highlight on a rules page */
export const HIGHLIGHT_PARAMETER = 'resaltar';

const LETTER = /\p{L}/u;

/** Without case nor accents, to compare texts people wrote */
export function fold(text: string): string {
    return text.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('es');
}

/**
 * The words of a query worth highlighting, as written, without repeats (compared without case or
 * accents), in the order they were written
 */
export function highlightWords(query: string | null | undefined): string[] {
    const words = (query ?? '').split(/[\s\p{P}\p{S}]+/u).filter((word) => word !== '');
    const kept =
        words.length === 1
            ? words
            : words.filter((word) => Array.from(word).length >= MIN_TERM_LENGTH);
    const seen = new Set<string>();

    return kept
        .filter((word) => {
            const folded = fold(word);
            if (seen.has(folded)) {
                return false;
            }
            seen.add(folded);

            return true;
        })
        .slice(0, MAX_TERMS);
}

/** The words of a query worth highlighting, folded, longest first */
export function highlightTerms(query: string | null | undefined): string[] {
    return highlightWords(query)
        .map(fold)
        .sort((a, b) => b.length - a.length);
}

/**
 * The text cut into pieces where the terms appear at the start of a word («socio» marks the start
 * of «socios», never the inside of «asociación»). Each character is folded on its own, so a
 * position in the folded text always leads back to the character of the original it came from.
 */
export function highlightPieces(text: string, terms: string[]): HighlightPiece[] {
    if (terms.length === 0 || text === '') {
        return [{ text, match: false }];
    }

    const characters = Array.from(text);
    let folded = '';
    // For each code unit of the folded text, the character of the original it comes from
    const origin: number[] = [];
    characters.forEach((character, index) => {
        const piece = fold(character);
        folded += piece;
        for (let unit = 0; unit < piece.length; unit++) {
            origin.push(index);
        }
    });

    const marked = new Array<boolean>(characters.length).fill(false);
    for (const term of terms) {
        for (
            let start = folded.indexOf(term);
            start !== -1;
            start = folded.indexOf(term, start + 1)
        ) {
            const first = origin[start] ?? 0;
            // The start of a character of the original, not preceded by a letter
            if (origin[start - 1] === first || LETTER.test(characters[first - 1] ?? '')) {
                continue;
            }
            for (let at = start; at < start + term.length; at++) {
                marked[origin[at] ?? 0] = true;
            }
        }
    }

    const pieces: HighlightPiece[] = [];
    characters.forEach((character, index) => {
        const match = marked[index] ?? false;
        const last = pieces.at(-1);
        if (last && last.match === match) {
            last.text += character;
        } else {
            pieces.push({ text: character, match });
        }
    });

    return pieces;
}

/**
 * An article's address with the words to highlight, before its fragment:
 * `/transparencia/estatutos?resaltar=cuotas#articulo-12`.
 */
export function withHighlight(url: string, query: string): string {
    const hashAt = url.indexOf('#');
    const path = hashAt === -1 ? url : url.slice(0, hashAt);
    const hash = hashAt === -1 ? '' : url.slice(hashAt);
    const separator = path.includes('?') ? '&' : '?';

    return `${path}${separator}${HIGHLIGHT_PARAMETER}=${encodeURIComponent(query.trim())}${hash}`;
}

/** What was searched for, as an address carries it to highlight (`?resaltar=…`); empty without it */
export function highlightQueryFromUrl(url: string | undefined): string {
    const queryAt = url ? url.indexOf('?') : -1;
    if (!url || queryAt === -1) {
        return '';
    }

    const hashAt = url.indexOf('#', queryAt);
    const search = url.slice(queryAt + 1, hashAt === -1 ? undefined : hashAt);

    return Array.from(new URLSearchParams(search).get(HIGHLIGHT_PARAMETER) ?? '')
        .slice(0, MAX_QUERY_LENGTH)
        .join('')
        .trim();
}
