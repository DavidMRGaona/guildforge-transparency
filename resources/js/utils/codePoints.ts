/** Length of a text as the server counts it: code points, not UTF-16 units */
export function codePoints(text: string): number {
    return [...text].length;
}
