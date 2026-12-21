/**
 * A piece of a plain text people wrote, as the server cuts it (`LinkedPlainText`): text, or a link
 * when `href` is set (only http/https addresses). Its text is always what was written.
 */
export interface TextSegment {
    text: string;
    href: string | null;
}

/** Lines in order, each a list of pieces; a blank line (between paragraphs) is an empty list */
export type TextLines = TextSegment[][];
