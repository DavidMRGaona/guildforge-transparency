/** What the page of documents is asked for; anything left out is not in the address */
export interface DocumentsAsked {
    text?: string;
    type?: string | null;
    year?: number | null;
    page?: number;
}

/** The address of the page of documents, which says what is looked for and can be shared */
export function documentsAddress(url: string, asked: DocumentsAsked = {}): string {
    const query = new URLSearchParams();

    if (asked.text) {
        query.set('buscar', asked.text);
    }

    if (asked.type) {
        query.set('tipo', asked.type);
    }

    if (asked.year) {
        query.set('anio', String(asked.year));
    }

    if (asked.page && asked.page > 1) {
        query.set('pagina', String(asked.page));
    }

    const written = query.toString();

    return written === '' ? url : `${url}?${written}`;
}
