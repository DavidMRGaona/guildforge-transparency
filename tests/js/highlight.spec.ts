import { describe, expect, it } from 'vitest';
import {
    highlightPieces,
    highlightQueryFromUrl,
    highlightTerms,
    highlightWords,
    withHighlight,
} from '../../resources/js/utils/highlight';

describe('highlight', () => {
    it('takes the words worth marking, without case, accents or repeats', () => {
        expect(highlightTerms('  Cuotas, régimen y CUOTAS ')).toEqual(['regimen', 'cuotas']);
        expect(highlightTerms(null)).toEqual([]);
    });

    it('leaves out words under three letters, unless they are all that was searched', () => {
        expect(highlightWords('cuotas de socio')).toEqual(['cuotas', 'socio']);
        expect(highlightWords('IVA')).toEqual(['IVA']);
        expect(highlightWords('de')).toEqual(['de']);
        expect(highlightWords('de la')).toEqual([]);
    });

    it('marks words from their start only', () => {
        expect(
            highlightPieces(
                'Las cuotas de los socios y de la asociación',
                highlightTerms('cuotas de socio')
            )
        ).toEqual([
            { text: 'Las ', match: false },
            { text: 'cuotas', match: true },
            { text: ' de los ', match: false },
            { text: 'socio', match: true },
            { text: 's y de la asociación', match: false },
        ]);
        expect(highlightPieces('«Cuotas» y (cuotas)', highlightTerms('cuotas'))).toEqual([
            { text: '«', match: false },
            { text: 'Cuotas', match: true },
            { text: '» y (', match: false },
            { text: 'cuotas', match: true },
            { text: ')', match: false },
        ]);
    });

    it('marks every place a word appears, keeping the text as written', () => {
        expect(highlightPieces('Las Cuotas y las cuotas', highlightTerms('cuotas'))).toEqual([
            { text: 'Las ', match: false },
            { text: 'Cuotas', match: true },
            { text: ' y las ', match: false },
            { text: 'cuotas', match: true },
        ]);
    });

    it('finds words written with or without accents', () => {
        expect(highlightPieces('Normas de régimen interno', highlightTerms('regimen'))).toEqual([
            { text: 'Normas de ', match: false },
            { text: 'régimen', match: true },
            { text: ' interno', match: false },
        ]);
        expect(highlightPieces('La asamblea', highlightTerms('ASAMBLÉA'))).toEqual([
            { text: 'La ', match: false },
            { text: 'asamblea', match: true },
        ]);
    });

    it('leaves the text whole without words', () => {
        expect(highlightPieces('<b>Texto</b>', [])).toEqual([
            { text: '<b>Texto</b>', match: false },
        ]);
    });

    it('carries what was searched in the address, before the article', () => {
        expect(withHighlight('/transparencia/estatutos#articulo-2', 'cuotas anuales')).toBe(
            '/transparencia/estatutos?resaltar=cuotas%20anuales#articulo-2'
        );
        expect(withHighlight('/transparencia/estatutos?version=abc#articulo-2', 'cuotas')).toBe(
            '/transparencia/estatutos?version=abc&resaltar=cuotas#articulo-2'
        );
        expect(
            highlightQueryFromUrl(
                '/transparencia/estatutos?version=abc&resaltar=cuotas%20anuales#x'
            )
        ).toBe('cuotas anuales');
        expect(highlightQueryFromUrl('/transparencia/estatutos#resaltar=x')).toBe('');
        expect(
            highlightQueryFromUrl(`/transparencia/estatutos?resaltar=${'a'.repeat(300)}`)
        ).toHaveLength(200);
    });
});
