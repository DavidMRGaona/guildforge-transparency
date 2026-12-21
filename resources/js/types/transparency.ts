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

/** A published document, as the portal lists it (`PortalDocumentDTO`) */
export interface PortalDocument {
    id: string;
    title: string;
    /** Calendar day, `YYYY-MM-DD` */
    date: string;
    fiscalYear: number | null;
    description: string | null;
    /** «PDF», «XLSX», «ODS» or «CSV» */
    kind: string;
    bytes: number;
    /** The site's own download route, checked again on every request */
    url: string;
}

/** The published documents of one kind, newest first (`PortalDocumentGroupDTO`) */
export interface PortalDocumentGroup {
    type: string;
    label: string;
    /** Accounts, budgets and activity reports: listed by fiscal year */
    byFiscalYear: boolean;
    documents: PortalDocument[];
}

/**
 * A position of the board in force today, as the portal sends it: the name written in the panel
 * (never the account's), the day it started (`YYYY-MM-DD`) and the profile address only when the
 * person looking may see that profile.
 */
export interface BoardEntry {
    position: string;
    name: string;
    startsOn: string;
    profileUrl: string | null;
}
