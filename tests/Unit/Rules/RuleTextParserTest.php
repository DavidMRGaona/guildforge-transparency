<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit\Rules;

use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleTextRefusal;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;
use Modules\Transparency\Domain\Rules\ArticleBody;
use Modules\Transparency\Domain\Rules\IgnoredText;
use Modules\Transparency\Domain\Rules\NumberingGap;
use Modules\Transparency\Domain\Rules\ParsedArticle;
use Modules\Transparency\Domain\Rules\RuleTextParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The board pastes the whole text of the statutes or the internal rules; the parser finds titles,
 * chapters and articles in it, the way such texts are usually written in Spain, and normalises
 * each article's body into paragraphs and simple lists.
 */
final class RuleTextParserTest extends TestCase
{
    private const string STATUTES = <<<'TXT'
        ESTATUTOS DE LA ASOCIACIÓN CULTURAL DE EJEMPLO

        TÍTULO I. DISPOSICIONES GENERALES

        CAPÍTULO I
        DENOMINACIÓN, DOMICILIO Y ÁMBITO

        Artículo 1. Denominación.
        Con la denominación «Asociación Cultural de Ejemplo» se constituye una entidad
        sin ánimo de lucro, al amparo de la Ley Orgánica 1/2002, de 22 de marzo.

        Artículo 2.- Domicilio.
        El domicilio social radicará en la calle Mayor, 1.

        CAPÍTULO II. FINES Y ACTIVIDADES

        Artículo 3. Fines.
        Son fines de la asociación:
        a) Promover los juegos de rol y de tablero;
        b) Organizar jornadas y torneos, abiertas
        a cualquier persona interesada.
        Para cumplir sus fines realizará actividades culturales.

        TÍTULO II. DE LOS SOCIOS

        Artículo 4º.- Podrán pertenecer a la asociación las personas mayores de edad.

        Artículo 5. Derechos de los socios.
        - Asistir a las asambleas.
        - Consultar la documentación en https://example.org/documentos.

        DISPOSICIÓN FINAL
        Estos estatutos entran en vigor el día de su inscripción.
        TXT;

    public function test_it_finds_the_titles_chapters_and_articles_of_real_statutes(): void
    {
        $parsed = RuleTextParser::parse(self::STATUTES);

        $this->assertSame(
            ['Artículo 1', 'Artículo 2', 'Artículo 3', 'Artículo 4', 'Artículo 5', 'Disposición final'],
            array_map(static fn (ParsedArticle $article): string => $article->label, $parsed->articles),
        );

        [$first, $second, $third, $fourth, $fifth, $final] = $parsed->articles;

        $this->assertSame(['Título I. DISPOSICIONES GENERALES', 'Capítulo I. DENOMINACIÓN, DOMICILIO Y ÁMBITO'], $first->headings);
        $this->assertSame('1', $first->number);
        $this->assertSame('Denominación', $first->title);
        $this->assertSame('articulo-1', $first->anchor);
        // Lines cut by the page it was copied from are joined again
        $this->assertSame(
            'Con la denominación «Asociación Cultural de Ejemplo» se constituye una entidad sin ánimo de lucro, al amparo de la Ley Orgánica 1/2002, de 22 de marzo.',
            $first->body,
        );

        $this->assertSame('Domicilio', $second->title);
        $this->assertSame(['Título I. DISPOSICIONES GENERALES', 'Capítulo II. FINES Y ACTIVIDADES'], $third->headings);
        $this->assertSame(
            "Son fines de la asociación:\n\na) Promover los juegos de rol y de tablero;\nb) Organizar jornadas y torneos, abiertas a cualquier persona interesada.\n\nPara cumplir sus fines realizará actividades culturales.",
            $third->body,
        );

        // A single sentence on the article's line is its body, not a title
        $this->assertSame(['Título II. DE LOS SOCIOS'], $fourth->headings);
        $this->assertSame('4', $fourth->number);
        $this->assertNull($fourth->title);
        $this->assertSame('Podrán pertenecer a la asociación las personas mayores de edad.', $fourth->body);

        $this->assertSame("- Asistir a las asambleas.\n- Consultar la documentación en https://example.org/documentos.", $fifth->body);

        $this->assertNull($final->number);
        $this->assertSame('disposicion-final', $final->anchor);
        $this->assertSame('Estos estatutos entran en vigor el día de su inscripción.', $final->body);

        // The document's own title is not part of any article: the preview says so
        $this->assertEquals([new IgnoredText(null, ['ESTATUTOS DE LA ASOCIACIÓN CULTURAL DE EJEMPLO'], 1)], $parsed->ignored);
        $this->assertSame(0, $parsed->moreIgnoredLines);
        $this->assertSame([], $parsed->numberingGaps);
    }

    /**
     * @return iterable<string, array{string, string, string|null, string|null}>
     */
    public static function articleLines(): iterable
    {
        yield 'plain' => ['Artículo 7. Duración', 'Artículo 7', 'Duración', 'articulo-7'];
        yield 'capitals' => ['ARTÍCULO 7. DURACIÓN', 'Artículo 7', 'DURACIÓN', 'articulo-7'];
        yield 'without accent' => ['Articulo 7 - Duración', 'Artículo 7', 'Duración', 'articulo-7'];
        yield 'abbreviated' => ['Art. 7.- Duración', 'Artículo 7', 'Duración', 'articulo-7'];
        yield 'ordinal mark' => ['Artículo 7º.- Duración', 'Artículo 7', 'Duración', 'articulo-7'];
        yield 'ordinal mark with dot' => ['Artículo 7.º Duración', 'Artículo 7', 'Duración', 'articulo-7'];
        yield 'colon' => ['Artículo 7: Duración', 'Artículo 7', 'Duración', 'articulo-7'];
        yield 'dash' => ['Artículo 7 — Duración', 'Artículo 7', 'Duración', 'articulo-7'];
        yield 'bis' => ['Artículo 7 bis. Duración', 'Artículo 7 bis', 'Duración', 'articulo-7-bis'];
        yield 'word' => ['ARTÍCULO PRIMERO.- Duración', 'Artículo primero', 'Duración', 'articulo-primero'];
        yield 'compound word' => ['Artículo decimotercero. Duración', 'Artículo decimotercero', 'Duración', 'articulo-decimotercero'];
        yield 'two words' => ['Artículo vigésimo primero. Duración', 'Artículo vigésimo primero', 'Duración', 'articulo-vigesimo-primero'];
        yield 'single article' => ['Artículo único. Duración', 'Artículo único', 'Duración', 'articulo-unico'];
        yield 'no title' => ['Artículo 7.', 'Artículo 7', null, 'articulo-7'];
    }

    #[DataProvider('articleLines')]
    public function test_it_reads_the_usual_ways_of_writing_an_article(string $line, string $label, ?string $title, ?string $anchor): void
    {
        $parsed = RuleTextParser::parse($line."\nLa asociación se constituye por tiempo indefinido.");

        $this->assertCount(1, $parsed->articles);
        $this->assertSame($label, $parsed->articles[0]->label);
        $this->assertSame($title, $parsed->articles[0]->title);
        $this->assertSame($anchor, $parsed->articles[0]->anchor);
        $this->assertSame('La asociación se constituye por tiempo indefinido.', $parsed->articles[0]->body);
    }

    public function test_a_title_and_the_body_may_share_the_article_line(): void
    {
        $article = RuleTextParser::parse('Artículo 8. Disolución. La asociación se disolverá por acuerdo de la asamblea.')->articles[0];

        $this->assertSame('Disolución', $article->title);
        $this->assertSame('La asociación se disolverá por acuerdo de la asamblea.', $article->body);
    }

    public function test_a_sentence_that_starts_like_one_is_not_taken_for_a_title(): void
    {
        $article = RuleTextParser::parse("Artículo 3.- El domicilio radicará en Madrid.\nPodrá trasladarse por acuerdo de la junta.")->articles[0];

        $this->assertNull($article->title);
        $this->assertSame("El domicilio radicará en Madrid.\n\nPodrá trasladarse por acuerdo de la junta.", $article->body);
    }

    public function test_a_title_may_come_on_the_line_after_the_article(): void
    {
        $article = RuleTextParser::parse("Artículo 9\nDe la junta directiva\nLa junta directiva gestiona la asociación.")->articles[0];

        $this->assertSame('De la junta directiva', $article->title);
        $this->assertSame('La junta directiva gestiona la asociación.', $article->body);
    }

    public function test_a_line_that_only_mentions_a_chapter_is_body_text(): void
    {
        $article = RuleTextParser::parse("Artículo 10. Régimen.\nCapítulo II de la Ley Orgánica 1/2002 regula los derechos.")->articles[0];

        $this->assertSame([], $article->headings);
        $this->assertSame('Capítulo II de la Ley Orgánica 1/2002 regula los derechos.', $article->body);
    }

    public function test_preliminary_titles_and_sections_are_headings(): void
    {
        $parsed = RuleTextParser::parse(<<<'TXT'
            TÍTULO PRELIMINAR
            Artículo 1. Objeto.
            Estas normas desarrollan los estatutos.
            Título 1 - Del uso del local
            Sección 1.ª Horarios
            Artículo 2. Apertura.
            El local abre por la tarde.
            TXT);

        $this->assertSame(['Título preliminar'], $parsed->articles[0]->headings);
        $this->assertSame(['Título 1. Del uso del local', 'Sección 1. Horarios'], $parsed->articles[1]->headings);
    }

    public function test_dispositions_under_a_plural_heading_are_units_of_their_own(): void
    {
        $parsed = RuleTextParser::parse(<<<'TXT'
            Artículo 30. Reforma.
            Los estatutos se reforman en asamblea extraordinaria.
            DISPOSICIONES TRANSITORIAS
            Primera.- La junta actual sigue hasta la próxima asamblea.
            Segunda. Las cuotas se mantienen este año.
            Disposición derogatoria única. Quedan derogados los estatutos anteriores.
            TXT);

        $this->assertSame(
            ['Artículo 30', 'Disposición transitoria primera', 'Disposición transitoria segunda', 'Disposición derogatoria única'],
            array_map(static fn (ParsedArticle $article): string => $article->label, $parsed->articles),
        );
        $this->assertSame(['Disposiciones transitorias'], $parsed->articles[1]->headings);
        $this->assertSame('La junta actual sigue hasta la próxima asamblea.', $parsed->articles[1]->body);
        $this->assertSame('disposicion-transitoria-segunda', $parsed->articles[2]->anchor);
        // A singular disposition leaves the plural heading
        $this->assertSame([], $parsed->articles[3]->headings);
        $this->assertSame('Quedan derogados los estatutos anteriores.', $parsed->articles[3]->body);
    }

    public function test_paragraphs_separated_by_a_full_stop_or_a_blank_line_stay_apart(): void
    {
        $article = RuleTextParser::parse(<<<'TXT'
            Artículo 11. Asambleas.
            1. La asamblea general es el órgano supremo.
            2. Se reúne al menos una vez al año.


            Las convocatorias se envían con quince días.
            Su orden del día
            lo fija la junta.
            TXT)->articles[0];

        $this->assertSame(
            "1. La asamblea general es el órgano supremo.\n2. Se reúne al menos una vez al año.\n\nLas convocatorias se envían con quince días.\n\nSu orden del día lo fija la junta.",
            $article->body,
        );
    }

    public function test_invisible_characters_and_odd_spaces_are_cleaned(): void
    {
        $article = RuleTextParser::parse("\u{FEFF}Artículo\u{00A0}12.\tCuotas.\r\nLas cuotas\u{202E} las fija la asamblea.\r\n")->articles[0];

        $this->assertSame('Artículo 12', $article->label);
        $this->assertSame('Cuotas', $article->title);
        $this->assertSame('Las cuotas las fija la asamblea.', $article->body);
    }

    public function test_repeated_labels_get_their_own_anchor_and_a_warning(): void
    {
        $parsed = RuleTextParser::parse("Artículo 3. A.\nUno.\nArtículo 3. B.\nDos.\nArtículo 4.");

        $this->assertSame(['articulo-3', 'articulo-3-2', 'articulo-4'], array_map(static fn (ParsedArticle $article): string => $article->anchor, $parsed->articles));
        $this->assertSame(['Artículo 3'], $parsed->repeatedLabels);
        $this->assertSame(['Artículo 4'], $parsed->emptyArticles);
    }

    public function test_ignored_text_is_reported_with_the_place_it_was_in(): void
    {
        $text = implode("\n", array_map(static fn (int $n): string => 'Preámbulo '.$n, range(1, 4)))
            ."\nCAPÍTULO I. SOCIOS\nTexto suelto del capítulo.\nArtículo 1. Objeto.\nTexto.";

        $parsed = RuleTextParser::parse($text);

        $this->assertEquals([
            new IgnoredText(null, ['Preámbulo 1', 'Preámbulo 2', 'Preámbulo 3'], 4),
            new IgnoredText('Capítulo I. SOCIOS', ['Texto suelto del capítulo.'], 1),
        ], $parsed->ignored);
        $this->assertSame(0, $parsed->moreIgnoredLines);
    }

    public function test_only_the_first_places_with_ignored_text_are_kept(): void
    {
        $text = implode("\n", array_map(static fn (int $n): string => 'Título '.$n.'. Parte '.$n."\nSuelto ".$n.'.', range(1, 7)))."\nArtículo 1. Objeto.\nTexto.";

        $parsed = RuleTextParser::parse($text);

        $this->assertCount(RuleTextParser::IGNORED_PLACES_SHOWN, $parsed->ignored);
        $this->assertSame(2, $parsed->moreIgnoredLines);
    }

    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function mentionsOfArticles(): iterable
    {
        yield 'a paragraph of an article' => ['Artículo 13.2 de la Ley Orgánica 1/2002 establece el régimen.'];
        yield 'an abbreviation that goes on' => ['Art. 22 CE reconoce el derecho de asociación.'];
        yield 'an ordinal that goes on' => ['Artículo 3º de la Ley regula los fines.'];
        yield 'a disposition that goes on' => ['Disposición transitoria segunda de la ley anterior.'];
    }

    /**
     * @param  non-empty-string  $line
     */
    #[DataProvider('mentionsOfArticles')]
    public function test_a_line_that_mentions_an_article_is_text(string $line): void
    {
        $parsed = RuleTextParser::parse("Artículo 1. Régimen.\nLa asociación se rige por la ley.\n".$line);

        $this->assertCount(1, $parsed->articles);
        $this->assertStringEndsWith($line, $parsed->articles[0]->body);
    }

    public function test_a_sentence_with_a_verb_is_not_a_title(): void
    {
        $article = RuleTextParser::parse("Artículo 4.- Podrán ser socios las personas mayores de edad.\nLa solicitud se presentará por escrito.")->articles[0];

        $this->assertNull($article->title);
        $this->assertSame("Podrán ser socios las personas mayores de edad.\n\nLa solicitud se presentará por escrito.", $article->body);
    }

    public function test_a_short_sentence_on_the_article_line_is_not_a_title_either(): void
    {
        $article = RuleTextParser::parse('Artículo 6. Son socios todos. Los demás, no.')->articles[0];

        $this->assertNull($article->title);
        $this->assertSame('Son socios todos. Los demás, no.', $article->body);
    }

    public function test_internal_rules_may_be_written_as_norms_or_rules(): void
    {
        $text = "Norma 1.ª Horario.\nEl local abre por la tarde.\nRegla 2. Llaves.\nLas guarda la junta.";

        $parsed = RuleTextParser::parse($text, RuleKind::InternalRules);

        $this->assertSame(['Norma 1', 'Regla 2'], array_map(static fn (ParsedArticle $article): string => $article->label, $parsed->articles));
        $this->assertSame(['norma-1', 'regla-2'], array_map(static fn (ParsedArticle $article): string => $article->anchor, $parsed->articles));
        $this->assertSame('Horario', $parsed->articles[0]->title);

        // In the statutes those words are only text
        $this->expectExceptionObject(new RuleTextNotRecognisedException(RuleTextRefusal::NoArticles));
        RuleTextParser::parse($text);
    }

    public function test_a_plain_numbering_is_never_an_article(): void
    {
        $this->expectExceptionObject(new RuleTextNotRecognisedException(RuleTextRefusal::NoArticles));

        RuleTextParser::parse("1. Socios\nPueden serlo todos.\n2. Cuotas\nLas fija la asamblea.", RuleKind::InternalRules);
    }

    public function test_anchors_never_clash(): void
    {
        $parsed = RuleTextParser::parse("Disposición final\nUna.\nDisposición final\nDos.\nDisposición final 2\nTres.");

        $this->assertSame(
            ['disposicion-final', 'disposicion-final-2', 'disposicion-final-2-2'],
            array_map(static fn (ParsedArticle $article): string => $article->anchor, $parsed->articles),
        );
    }

    public function test_numbers_out_of_order_or_skipped_are_reported(): void
    {
        $parsed = RuleTextParser::parse("Artículo 1.\nUno.\nArtículo 2.\nDos.\nArtículo 2 bis.\nBis.\nArtículo 4.\nCuatro.\nArtículo 3.\nTres.\nDisposición final\nFin.");

        $this->assertEquals([
            new NumberingGap('Artículo 4', 'Artículo 2 bis'),
            new NumberingGap('Artículo 3', 'Artículo 4'),
        ], $parsed->numberingGaps);
    }

    public function test_a_disposition_under_its_own_plural_heading_keeps_it(): void
    {
        $parsed = RuleTextParser::parse("Artículo 1.\nUno.\nDISPOSICIONES TRANSITORIAS\nDisposición transitoria primera. Sigue la junta.\nSegunda. Siguen las cuotas.");

        $this->assertSame(['Disposiciones transitorias'], $parsed->articles[1]->headings);
        $this->assertSame('Disposición transitoria primera', $parsed->articles[1]->label);
        $this->assertSame(['Disposiciones transitorias'], $parsed->articles[2]->headings);
        $this->assertSame('Disposición transitoria segunda', $parsed->articles[2]->label);
    }

    public function test_line_and_paragraph_separators_are_line_breaks(): void
    {
        $article = RuleTextParser::parse("Artículo 1. Objeto.\u{2028}Primero.\u{2029}Segundo.")->articles[0];

        $this->assertSame("Primero.\n\nSegundo.", $article->body);
    }

    public function test_a_paragraph_too_long_to_be_shown_whole_is_reported(): void
    {
        $paragraph = str_repeat('palabra ', ArticleBody::MAX_BLOCK_LENGTH / 8 + 10).'fin.';

        $parsed = RuleTextParser::parse("Artículo 1. Objeto.\nCorto.\nArtículo 2. Largo.\n".$paragraph);

        $this->assertSame(['Artículo 2'], $parsed->longParagraphs);
    }

    public function test_a_long_text_cut_by_the_page_is_read_in_one_go(): void
    {
        // Lines without a full stop are joined: each one must not read the whole paragraph again
        $lines = implode("\n", array_fill(0, 18_000, 'diez letra'));

        $parsed = RuleTextParser::parse("Artículo 1. Largo.\nEmpieza\n".$lines.'.');

        $this->assertSame(1, substr_count($parsed->articles[0]->body, "\n") + 1);
    }

    public function test_a_text_without_any_article_is_refused(): void
    {
        try {
            RuleTextParser::parse("TÍTULO I\nLa asociación se rige por estas normas.");
            $this->fail('A text without articles was accepted');
        } catch (RuleTextNotRecognisedException $exception) {
            $this->assertSame(RuleTextRefusal::NoArticles, $exception->reason);
        }
    }

    public function test_an_empty_text_is_refused(): void
    {
        $this->expectExceptionObject(new RuleTextNotRecognisedException(RuleTextRefusal::Empty));

        RuleTextParser::parse(" \n\u{200E}\n ");
    }

    public function test_a_text_over_the_limit_is_refused(): void
    {
        $this->expectExceptionObject(new RuleTextNotRecognisedException(RuleTextRefusal::TooLong));

        RuleTextParser::parse("Artículo 1. Objeto.\n".str_repeat('a', RuleTextParser::MAX_LENGTH));
    }

    public function test_too_many_articles_are_refused(): void
    {
        $text = implode("\n", array_map(static fn (int $n): string => 'Artículo '.$n.'.', range(1, RuleTextParser::MAX_ARTICLES + 1)));

        $this->expectExceptionObject(new RuleTextNotRecognisedException(RuleTextRefusal::TooManyArticles));

        RuleTextParser::parse($text);
    }
}
