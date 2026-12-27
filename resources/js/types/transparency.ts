/**
 * A piece of a plain text people wrote, as the server cuts it (`LinkedPlainText`): text, or a link
 * when `href` is set (only http/https addresses). Its text is always what was written, but for the
 * links with a name of the introduction and the purposes (`NamedLinkText`), which show the name and
 * may also lead to a path of the site.
 */
export interface TextSegment {
    text: string;
    href: string | null;
}

/** Lines in order, each a list of pieces; a blank line (between paragraphs) is an empty list */
export type TextLines = TextSegment[][];

/** Where minutes stand: pending, or approved on a calendar day (`YYYY-MM-DD`) */
export interface MinutesApproval {
    status: 'pending' | 'approved';
    approvedOn: string | null;
}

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
    /** Minutes only; null for the rest */
    approval: MinutesApproval | null;
    /** The name of its type, only where documents of several are listed together */
    type?: string;
}

/** A type with published documents and how many it has (`DocumentTypeCountDTO`) */
export interface DocumentTypeCount {
    type: string;
    label: string;
    count: number;
}

/** The published documents summed up, when they are many (`PortalDocumentsSummaryDTO`) */
export interface PortalDocumentsSummary {
    total: number;
    latest: PortalDocument[];
    types: DocumentTypeCount[];
}

/** A page of the documents a member looks for (`DocumentPageDTO`) */
export interface DocumentPage {
    total: number;
    page: number;
    pages: number;
    /** Newest first; the year is the fiscal one for the types that go by it */
    years: { year: number; documents: PortalDocument[] }[];
    filters: {
        text: string;
        type: string | null;
        year: number | null;
        /** What can be chosen, whatever is chosen now */
        types: DocumentTypeCount[];
        years: number[];
    };
}

/** The published documents of one type, newest first (`PortalDocumentGroupDTO`) */
export interface PortalDocumentGroup {
    /** The key of the type, the platform's or one of the association's */
    type: string;
    /** As the association calls it: always drawn as text */
    label: string;
    /** The types that go by fiscal year are listed by it */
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

/** One grant: amounts in whole euro cents; the resolution link only when that document is published */
export interface PortalGrant {
    /** Null for whoever is not a member */
    id: string | null;
    grantor: string;
    purpose: string;
    awardedCents: number;
    receivedCents: number | null;
    /** Null when nothing was given back */
    returnedCents: number | null;
    /** `YYYY-MM-DD`: the day the amounts are of, when they could not be brought up to date since */
    amountsAsOf: string | null;
    /** Whether what was received is not of that day, since somebody wrote it by hand */
    receivedApart: boolean;
    resolutionUrl: string | null;
}

/** The grants of one year; `receivedCents` is null when none of them has a received amount */
export interface PortalGrantYear {
    year: number;
    awardedCents: number;
    receivedCents: number | null;
    grants: PortalGrant[];
}

/** A page of what the member sent to the board (`OwnListPageDTO`), the pending ones first */
export interface OwnListPage<T> {
    items: T[];
    /** From 1 */
    page: number;
    /** At least 1 */
    pages: number;
}

/** Something sent to the board as its row shows it, every text already written */
export interface SentItem {
    id: string;
    title: string;
    /** Null when there is nothing more than the title */
    text: string | null;
    /** The day it was sent, in words, and whatever goes with it */
    sent: string;
    /** The day the board answered, in words; null while it is pending */
    answered: string | null;
    status: string;
    tone: 'waiting' | 'yes' | 'no';
    response: string | null;
}

export type DocumentRequestStatus = 'pending' | 'granted' | 'rejected';

/** One of the member's own requests to the board: never anybody else's */
export interface DocumentRequest {
    id: string;
    /** What is needed: a document or some information */
    document: string;
    /** More details; null when none were given */
    purpose: string | null;
    status: DocumentRequestStatus;
    /** The board's written answer, plain text */
    response: string | null;
    /** Day it was sent, `YYYY-MM-DD` */
    createdOn: string;
    /** Day the board answered, `YYYY-MM-DD`; null while it is pending */
    answeredOn: string | null;
}

export interface DocumentRequestLimits {
    document: number;
    purpose: number;
}

export type AgendaProposalStatus = 'pending' | 'accepted' | 'rejected';

/** One of the member's own proposals for the agenda (`OwnAgendaProposalDTO`); plain texts */
export interface AgendaProposal {
    id: string;
    point: string;
    reason: string;
    status: AgendaProposalStatus;
    /** The board's written answer */
    response: string | null;
    /** The assembly it was sent for, its name written to go inside a sentence; null when it is not told */
    assembly: { name: string; day: string; calledOff: boolean } | null;
    /** Sent for a coming assembly, with none called then */
    forComing: boolean;
    /** Day it was sent, `YYYY-MM-DD` */
    createdOn: string;
    /** Day the board answered, `YYYY-MM-DD`; null while it is pending */
    answeredOn: string | null;
}

export interface AgendaProposalLimits {
    point: number;
    reason: number;
}

/** The next assembly, for a proposal sent now (`NextProposalAssemblyDTO`); days are `YYYY-MM-DD` */
export interface AgendaProposalAssembly {
    name: string;
    day: string;
    /** Last day it takes them, included; null when the board set none */
    until: string | null;
    /** False once that day is over: a proposal sent now is for a later assembly */
    open: boolean;
}

/** The association's rules: statutes and internal rules («normas de régimen interno») */
export type RuleKind = 'statutes' | 'internal_rules';

/** Only published versions reach the portal; drafts are the panel's */
export type RuleVersionStatus = 'proposed' | 'in_force' | 'repealed';

/** One kind of rules in the portal's first block. Dates are calendar days, `YYYY-MM-DD` */
export interface RuleBookSummary {
    kind: RuleKind;
    url: string;
    inForce: {
        name: string;
        approvedOn: string | null;
        registeredOn: string | null;
        /** The PDF of its certified or registered copy, when it has one */
        copyUrl: string | null;
    } | null;
    proposal: { assemblyOn: string | null } | null;
}

/** A published version, as the version list names it. Dates are calendar days, `YYYY-MM-DD` */
export interface RuleVersionSummary {
    id: string;
    name: string;
    status: RuleVersionStatus;
    assemblyOn: string | null;
    approvedOn: string | null;
    registeredOn: string | null;
    repealedOn: string | null;
    /** The PDF of its certified or registered copy, when it has one */
    copyUrl: string | null;
}

/** A piece of an article's text: a paragraph, or a list whose items may keep their marker («a)», «1.») */
export type ArticleBlock =
    | { type: 'paragraph'; lines: TextLines }
    | { type: 'list'; items: { marker: string | null; lines: TextLines }[] };

export interface RuleArticle {
    /** Fragment of its address, stable while the version's text does not change */
    anchor: string;
    label: string;
    title: string | null;
    /** Titles, chapters and sections it belongs to, outermost first */
    headings: string[];
    blocks: ArticleBlock[];
}

export interface RuleBook {
    kind: RuleKind;
    versions: RuleVersionSummary[];
    /** Without id for whoever is not a member, who reads the version in force alone */
    current: (Omit<RuleVersionSummary, 'id'> & { id: string | null }) | null;
    /** The version shown is the one the page opens with: a link to it needs no version */
    isDefault: boolean;
    articles: RuleArticle[];
}

/** An article found by the search of the rules (`RuleSearchHitDTO`) */
export interface RuleSearchHit {
    /** «Estatutos · Artículo 12. Cuotas» */
    title: string;
    /** The page at the article, with the version for a proposal */
    url: string;
    /** The version's name, or the assembly a proposal is for */
    meta: string | null;
    /** The text around the match, plain pieces, never HTML */
    snippet: { text: string; match: boolean }[];
}

/** The answer of `GET /transparencia/normas/buscar` */
export interface RuleSearchAnswer {
    hits: RuleSearchHit[];
    /** It matched more articles than it lists */
    more: boolean;
    failed: boolean;
}

/**
 * The next assembly still called, as the portal sends it. `startsAt` is ISO 8601 with the display
 * zone's offset; texts are plain and drawn as text; the notice comes only when it is published.
 */
export interface UpcomingAssembly {
    id: string;
    kind: 'ordinary' | 'extraordinary';
    /** «Asamblea general ordinaria» */
    title: string;
    startsAt: string;
    /** Always after `startsAt`; null when it has no second call */
    secondCallAt: string | null;
    place: string | null;
    /** An https address only */
    onlineUrl: string | null;
    agenda: string[];
    notice: { title: string; url: string } | null;
    calendarLinks: { google: string; outlook: string; ics: string };
}

/** Published minutes under the assembly they record (`PortalMinutesDTO`) */
export interface AssemblyMinutes {
    id: string;
    title: string;
    /** «PDF», «XLSX», «ODS» or «CSV» */
    kind: string;
    bytes: number;
    /** The site's own download route, checked again on every request */
    url: string;
    approval: MinutesApproval | null;
}

/**
 * An assembly already held (`HeldAssemblyDTO`). `heldAt` is ISO 8601 with the display zone's
 * offset; the place already says «En línea» for one held online only, whose link never arrives.
 */
export interface HeldAssembly {
    id: string;
    kind: 'ordinary' | 'extraordinary';
    title: string;
    heldAt: string;
    place: string | null;
    agenda: string[];
    notice: { title: string; url: string } | null;
    /** The published ones, oldest first; none when there are none to read */
    minutes: AssemblyMinutes[];
}

/** What an assembly shows alike, whether it is still to come or already held */
export type AssemblyBasics = Pick<HeldAssembly, 'id' | 'title' | 'place' | 'agenda' | 'notice'>;

/** The latest assembly held and the earlier ones by year, newest first (`HeldAssembliesDTO`) */
export interface HeldAssemblies {
    latest: HeldAssembly;
    earlier: { year: number; assemblies: HeldAssembly[] }[];
}

/**
 * Who the association is (`AssociationFactsDTO`): null, or no lines, for what nobody wrote. Name,
 * tax id, registry and address come from the site's legal texts.
 */
export interface AssociationFacts {
    name: string | null;
    taxId: string | null;
    registry: string | null;
    address: string | null;
    /** Calendar day, `YYYY-MM-DD` */
    foundedOn: string | null;
    scope: string | null;
    purposes: TextLines;
    /** Whether the board's positions are paid; null when it is not said */
    boardPay: 'unpaid' | 'paid' | null;
}

/** A fee in force; the amount is in the minor unit of its currency (ISO 4217) */
export interface MembershipFee {
    label: string;
    amountCents: number;
    currency: string;
    /** «Al año», already written by the server */
    period: string;
    /** Who it applies to; null when it applies to every member */
    memberType: string | null;
}

/** The members and the fees today: what could not be told is null, or no fees, never a zero */
export interface MembershipFigures {
    /** Calendar day, `YYYY-MM-DD` */
    asOf: string;
    /** From the members register, or from the accounts that hold the member role */
    members: { count: number; source: 'register' | 'role' } | null;
    fees: MembershipFee[];
}

/** The parts of the portal that can be for members only, by the name the strip gives them */
export type MembersOnlyPart =
    | 'assemblies'
    | 'documents'
    | 'board'
    | 'statutes'
    | 'internal_rules'
    | 'association'
    | 'member_count'
    | 'fees'
    | 'grants'
    | 'requests'
    | 'proposals';

/**
 * What whoever is not a member gets with the public blocks: two names at most of what members have
 * besides, who they are to the portal and where they go to get in, when there is somewhere to go.
 */
export interface MembersOnly {
    /** Empty with nothing for members only */
    parts: MembersOnlyPart[];
    /** Whether there are others besides the ones named */
    more: boolean;
    /** Not signed in, signed in and not a member, or with the email still to verify */
    reader: 'visitor' | 'account' | 'unverified';
    url: string | null;
}

/** Blocks with a day of last update (`YYYY-MM-DD`): what changed is something this member sees */
export type BlockUpdates = Partial<
    Record<
        | 'introduction'
        | 'rules'
        | 'assembly'
        | 'held_assemblies'
        | 'association'
        | 'board'
        | 'grants'
        | 'documents'
        | 'requests'
        | 'proposals',
        string
    >
>;
