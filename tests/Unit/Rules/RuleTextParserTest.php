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
        yield 'abbreviated without a full stop' => ['Art 7. Duración', 'Artículo 7', 'Duración', 'articulo-7'];
        yield 'abbreviated in capitals' => ['ART 7. DURACIÓN', 'Artículo 7', 'DURACIÓN', 'articulo-7'];
        yield 'abbreviated and a dash' => ['ART 7- DURACIÓN', 'Artículo 7', 'DURACIÓN', 'articulo-7'];
        yield 'abbreviated and a dash apart' => ['ART 7 - DURACIÓN', 'Artículo 7', 'DURACIÓN', 'articulo-7'];
        yield 'abbreviated and nothing between' => ['ART 7 DURACIÓN', 'Artículo 7', 'DURACIÓN', 'articulo-7'];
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
        yield 'an abbreviation without a full stop' => ['Art 22 CE reconoce el derecho de asociación.'];
        yield 'an abbreviated paragraph of an article' => ['Art 13.2 de la Ley Orgánica 1/2002 establece el régimen.'];
        yield 'a word that starts like the abbreviation' => ['Arte primero, juegos después.'];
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

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function titlesInCapitals(): iterable
    {
        yield 'cut after a preposition' => ["ART 10. USO DE\nLAS SALAS COMUNES\nLas salas se reservan.", 'USO DE LAS SALAS COMUNES', 'Las salas se reservan.'];
        yield 'cut before a preposition' => ["ART 10. RESERVA\nDE LAS SALAS\nLas salas se reservan.", 'RESERVA DE LAS SALAS', 'Las salas se reservan.'];
        yield 'a long line and one word' => ["ART 10. CONDICIONES PARA RESERVAR SALAS\nCOMUNES\nLas salas se reservan.", 'CONDICIONES PARA RESERVAR SALAS COMUNES', 'Las salas se reservan.'];
        yield 'after an infinitive and its article' => ["ART 10. CONDICIONES PARA RESERVAR LAS\nSALAS.\nLas salas se reservan.", 'CONDICIONES PARA RESERVAR LAS SALAS', 'Las salas se reservan.'];
        yield 'ending in a full stop' => ["ART 10. CUSTODIA Y PRÉSTAMO DEL\nMATERIAL.\nEl material se presta.", 'CUSTODIA Y PRÉSTAMO DEL MATERIAL', 'El material se presta.'];
        yield 'on the lines after the number' => ["ARTÍCULO 10\nUSO DE\nLAS SALAS COMUNES\nLas salas se reservan.", 'USO DE LAS SALAS COMUNES', 'Las salas se reservan.'];
        yield 'longer than eight words' => ["ART 10. USO, RESERVA Y LIMPIEZA DE LAS SALAS DE\nJUEGO DE LA PLANTA BAJA\nLas salas se reservan.", 'USO, RESERVA Y LIMPIEZA DE LAS SALAS DE JUEGO DE LA PLANTA BAJA', 'Las salas se reservan.'];
        yield 'a finished title is not cut' => ["ART 10. CONDICIONES PARA RESERVAR SALAS.\nCOMUNES O NO, LAS SALAS SE RESERVAN.\nCon un día.", 'CONDICIONES PARA RESERVAR SALAS', "COMUNES O NO, LAS SALAS SE RESERVAN.\n\nCon un día."];
        yield 'a short title and a name in capitals' => ["ART 10. PAPELES\nORGANIZADOR\nEs quien prepara la partida.", 'PAPELES', 'ORGANIZADOR Es quien prepara la partida.'];
        yield 'a text that only starts in capitals' => ["ART 10. PAPELES EN LAS PARTIDAS DEL CLUB\nORGANIZADOR es quien prepara la partida.", 'PAPELES EN LAS PARTIDAS DEL CLUB', 'ORGANIZADOR es quien prepara la partida.'];
        yield 'a line of its own under a long title' => ["ART 10. MATERIAL DE LA BIBLIOTECA DEL CLUB\nJUEGOS DE MESA\nLos juegos se prestan.", 'MATERIAL DE LA BIBLIOTECA DEL CLUB', 'JUEGOS DE MESA Los juegos se prestan.'];
        yield 'a text in capitals under a long title' => ["ARTÍCULO 10. FUNCIONES DE LA JUNTA DIRECTIVA\nREPRESENTACIÓN LEGAL DEL CLUB.\nY otras.", 'FUNCIONES DE LA JUNTA DIRECTIVA', "REPRESENTACIÓN LEGAL DEL CLUB.\n\nY otras."];
        yield 'a warning' => ["ART 10. CONDICIONES DE RESERVA DE SALAS Y\nIMPORTANTE: TRAER EL CARNÉ\nSe pide en la entrada.", 'CONDICIONES DE RESERVA DE SALAS Y', 'IMPORTANTE: TRAER EL CARNÉ Se pide en la entrada.'];
        yield 'to be, without its accent' => ["ARTÍCULO 10. LA JUNTA DIRECTIVA ESTA FORMADA POR LOS\nCARGOS ELECTOS.\nSe reúne cada mes.", null, "LA JUNTA DIRECTIVA ESTA FORMADA POR LOS CARGOS ELECTOS.\n\nSe reúne cada mes."];
        yield 'a verb like an adjective' => ["ART 10. LA JUNTA DIRECTIVA COMUNICA A LOS SOCIOS\nDE HONOR SUS ACUERDOS.\nLo hace por correo.", null, "LA JUNTA DIRECTIVA COMUNICA A LOS SOCIOS DE HONOR SUS ACUERDOS.\n\nLo hace por correo."];
        yield 'a sentence in capitals' => ["ART 10. CONDICIONES PARA RESERVAR SALAS\nLAS SALAS SE RESERVAN CON UN DÍA.\nSin excepción.", 'CONDICIONES PARA RESERVAR SALAS', "LAS SALAS SE RESERVAN CON UN DÍA.\n\nSin excepción."];
        yield 'a text all in capitals' => ["ART 10. CONDICIONES PARA RESERVAR SALAS\nCUALQUIER PERSONA MAYOR DE EDAD Y AL\nCORRIENTE DE PAGO.", 'CONDICIONES PARA RESERVAR SALAS', 'CUALQUIER PERSONA MAYOR DE EDAD Y AL CORRIENTE DE PAGO.'];
        yield 'nothing after the second line' => ["ART 10. CONDICIONES PARA RESERVAR SALAS\nLAS DE COSTUMBRE.", 'CONDICIONES PARA RESERVAR SALAS', 'LAS DE COSTUMBRE.'];
        yield 'a blank line between' => ["ART 10. CONDICIONES PARA RESERVAR SALAS\n\nCOMUNES\nLas salas se reservan.", 'CONDICIONES PARA RESERVAR SALAS', 'COMUNES Las salas se reservan.'];
        yield 'a list below' => ["ART 10. MATERIAL PARA PRESTAR EN EL LOCAL\n- DADOS\n- TABLEROS", 'MATERIAL PARA PRESTAR EN EL LOCAL', "- DADOS\n- TABLEROS"];
    }

    #[DataProvider('titlesInCapitals')]
    public function test_a_title_in_capitals_cut_in_two_lines_is_joined(string $text, ?string $title, string $body): void
    {
        $parsed = RuleTextParser::parse($text);

        $this->assertCount(1, $parsed->articles);
        $this->assertSame($title, $parsed->articles[0]->title);
        $this->assertSame($body, $parsed->articles[0]->body);
    }

    public function test_a_heading_in_capitals_cut_in_two_lines_is_joined(): void
    {
        $parsed = RuleTextParser::parse(<<<'TXT'
            SECCIÓN I- EL CLUB EN GENERAL Y CANALES DE
            AVISOS
            ART 1. OBJETO
            Estas normas ordenan el uso del local.
            CAPÍTULO II
            RESERVA DE SALAS Y
            PRÉSTAMO DE MATERIAL
            ART 2. RESERVAS
            Se piden con un día.
            CAPÍTULO III. CUOTAS
            LAS FIJA LA ASAMBLEA.
            ART 3. PAGO
            Se paga cada mes.
            TXT);

        $this->assertSame(['Sección I. EL CLUB EN GENERAL Y CANALES DE AVISOS'], $parsed->articles[0]->headings);
        $this->assertSame(['Capítulo II. RESERVA DE SALAS Y PRÉSTAMO DE MATERIAL'], $parsed->articles[1]->headings);
        $this->assertSame(['Capítulo III. CUOTAS'], $parsed->articles[2]->headings);
        $this->assertEquals([new IgnoredText('Capítulo III. CUOTAS', ['LAS FIJA LA ASAMBLEA.'], 1)], $parsed->ignored);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function titlesWithAFullStop(): iterable
    {
        yield 'long' => ['Procedimiento para el préstamo de juegos de mesa y de libros de la biblioteca'];
        yield 'long, with brackets' => ['Procedimiento para la renovación de los cargos del órgano de gobierno (o Junta Directiva)'];
        yield 'an article and capitals' => ['La Asamblea General'];
        yield 'an article and an adjective' => ['La junta directiva'];
        yield 'an article and a preposition' => ['Los medios de comunicación con los socios'];
        yield 'an adjective with an accent' => ['La gestión económica'];
        yield 'an adjective ending like a verb' => ['La comisión liquidadora'];
        yield 'an infinitive and its object' => ['La forma de solicitar el uso de las salas'];
        yield 'two nouns' => ['El presidente y el secretario'];
        yield 'long, in capitals' => ['PROCEDIMIENTO PARA EL PRÉSTAMO DE JUEGOS DE MESA Y DE LIBROS'];
    }

    #[DataProvider('titlesWithAFullStop')]
    public function test_a_phrase_alone_on_the_article_line_is_a_title_even_long_or_with_an_article(string $title): void
    {
        foreach (['La junta lo organiza.', '1. La junta lo organiza.', 'a) Lo organiza la junta.'] as $text) {
            $article = RuleTextParser::parse('Artículo 14. '.$title.".\n".$text)->articles[0];

            $this->assertSame($title, $article->title);
            $this->assertSame($text, $article->body);
        }

        // Without a text below that starts anew it stays as text
        $this->assertNull(RuleTextParser::parse('Artículo 14. '.$title.'.')->articles[0]->title);
        $this->assertNull(RuleTextParser::parse('Artículo 14. '.$title.".\nartículo aparte.")->articles[0]->title);
    }

    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function sentencesOnTheArticleLine(): iterable
    {
        yield 'to be' => ['El domicilio social es la calle Mayor.'];
        yield 'future' => ['La junta directiva podrá cambiar el domicilio.'];
        yield 'a verb and its object' => ['La junta dirige la asociación.'];
        yield 'a verb and a preposition' => ['El presidente representa a la asociación.'];
        yield 'a verb after an adjective' => ['El patrimonio fundacional asciende a cien euros.'];
        yield 'an object first' => ['Los libros los custodia el secretario.'];
        yield 'plural' => ['Los socios eligen a la junta.'];
        yield 'plural and no object' => ['Los socios pagan cada mes.'];
        yield 'negated' => ['El local no abre los lunes.'];
        yield 'verb first, long' => ['Carece la asociación de ánimo de lucro y de bienes propios.'];
        yield 'verb first and a preposition, long' => ['Consta la biblioteca de libros, juegos de mesa y revistas de otros años.'];
        yield 'who may' => ['Cualquier persona mayor de edad con interés en los juegos.'];
        yield 'no verb and a preposition' => ['En caso de empate, voto de calidad del presidente.'];
        yield 'a preposition at the start' => ['A petición de un tercio de los socios de la asociación.'];
        yield 'another one' => ['Ante la falta del presidente, el vicepresidente.'];
        yield 'for a purpose' => ['Para reservar una sala, correo a la junta con un día de antelación.'];
        yield 'a condition' => ['Con el voto favorable de dos tercios de los presentes.'];
        yield 'a prohibition' => ['No fumar en el local.'];
        yield 'forbidden' => ['Prohibido comer, beber y fumar en todas las salas del local.'];
        yield 'compulsory' => ['Obligatorio el carné de socio para usar las salas del local.'];
        yield 'one each' => ['Un voto por cada socio.'];
        yield 'each one' => ['Cada socio, un voto.'];
        yield 'all of them' => ['Todos los socios mayores de edad al corriente de pago.'];
        yield 'watch over' => ['Vela por el cumplimiento de los estatutos y de los acuerdos de la asamblea.'];
        yield 'a verb like an adjective' => ['La comisión asesora a la junta.'];
        yield 'past' => ['Los socios fueron convocados por carta.'];
        yield 'first person' => ['Los socios somos responsables de las llaves.'];
        yield 'to be, without its accent' => ['LA ASAMBLEA GENERAL ORDINARIA ESTA FORMADA POR TODOS LOS SOCIOS.'];
        yield 'a clause' => ['Las personas que cumplan los requisitos.'];
        yield 'reflexive' => ['El patrimonio se destina a los fines de la asociación.'];
        yield 'a list announced' => ['Los fines siguientes:'];
        yield 'too long' => ['Procedimiento para el préstamo y la devolución de juegos de mesa y de libros de la biblioteca del local y de la sede.'];
        yield 'two sentences' => ['La junta directiva. El presidente.'];
    }

    /**
     * @param  non-empty-string  $sentence
     */
    #[DataProvider('sentencesOnTheArticleLine')]
    public function test_a_sentence_alone_on_the_article_line_is_still_text(string $sentence): void
    {
        $article = RuleTextParser::parse('Artículo 3. '.$sentence."\nLa asamblea lo revisa cada año.")->articles[0];

        $this->assertNull($article->title);
        $this->assertStringStartsWith($sentence, $article->body);
        $this->assertStringEndsWith('La asamblea lo revisa cada año.', $article->body);
    }

    /**
     * @return iterable<string, array{string, bool}> title, and whether the next word had room in a page's line
     */
    public static function longTitlesWithoutAFullStop(): iterable
    {
        yield 'nine words' => ['Turnos y normas de uso de la Sala Grande', true];
        yield 'with brackets' => ['Procedimiento para la renovación de los cargos del órgano de gobierno (o Junta Directiva)', false];
        yield 'starting with an article' => ['La reserva de las salas de juego y de la biblioteca', true];
    }

    #[DataProvider('longTitlesWithoutAFullStop')]
    public function test_a_long_phrase_without_a_full_stop_is_a_title_when_the_page_did_not_cut_it(string $title, bool $hasRoom): void
    {
        $text = 'La junta directiva lo organiza cada año, lo anuncia en el tablón del local y responde por escrito a quien lo pida.';

        $article = RuleTextParser::parse('Artículo 14. '.$title."\n".$text)->articles[0];
        $this->assertSame($title, $article->title);
        $this->assertSame($text, $article->body);

        // Copied from a page, it is one while the next word had room in the line
        $cut = "\nArtículo 15. Avisos.\nLa junta directiva los pone en el tablón del local, en la web y en el boletín que se envía cada mes a todo el\nclub.";
        $this->assertSame($hasRoom ? $title : null, RuleTextParser::parse('Artículo 14. '.$title."\nLa junta lo organiza.".$cut)->articles[0]->title);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function longLinesThatAreText(): iterable
    {
        yield 'cut by the page before a name' => ['Personas mayores de edad con domicilio en la provincia de', 'Soria o en otra provincia, con el visto bueno de la junta directiva.'];
        yield 'cut by the page in the middle of a name' => ['Personas mayores de edad con domicilio en la villa de San', 'Esteban o en otra, con el visto bueno de la junta y del club.'];
        yield 'cut in the middle of a name, with one word below' => ['Órgano de gobierno y de representación compuesto por miembros de la Junta', 'Directiva. Se renueva cada dos años.'];
        yield 'left hanging' => ['Turnos y normas de uso de la sala de', 'San Jorge.'];
        yield 'a verb' => ['La junta directiva organiza cada año unas jornadas de juegos en el local', 'Las anuncia en el tablón y en la web, con todos los detalles que hagan falta para apuntarse a ellas sin preguntar.'];
        yield 'text below in lower case' => ['Turnos y normas de uso de la sala grande', 'y de la pequeña, que se acuerdan en la junta directiva de cada mes con quien quiera asistir a ella.'];
    }

    #[DataProvider('longLinesThatAreText')]
    public function test_a_long_line_cut_by_the_page_is_still_text(string $line, string $below): void
    {
        $alone = RuleTextParser::parse('Artículo 4. '.$line."\n".$below)->articles[0];
        $this->assertSame($line.' '.$below, trim($alone->title.' '.$alone->body));

        $article = RuleTextParser::parse('Artículo 4. '.$line."\n".$below."\nArtículo 5. Avisos.\nLa junta directiva los pone en el tablón del local, en la web y en el\nboletín.")->articles[0];

        $this->assertNull($article->title);
        $this->assertSame($line.' '.$below, $article->body);
    }

    public function test_a_page_break_never_hides_an_article(): void
    {
        $parsed = RuleTextParser::parse("ART 1. OBJETO\nOrdenar el uso del local.\fART 2. HORARIO\nEl local abre por la\n\ftarde.\n\n\fSECCIÓN II. CUOTAS\r\n\fART 3. PAGO\nCada mes.\n\f");

        $this->assertSame(['Artículo 1', 'Artículo 2', 'Artículo 3'], array_map(static fn (ParsedArticle $article): string => $article->label, $parsed->articles));
        $this->assertSame('El local abre por la tarde.', $parsed->articles[1]->body);
        $this->assertSame(['Sección II. CUOTAS'], $parsed->articles[2]->headings);
    }

    public function test_a_sentence_that_announces_a_list_is_not_its_title(): void
    {
        foreach (['El club persigue estos fines', 'Los socios pierden su condición'] as $sentence) {
            $article = RuleTextParser::parse('Artículo 5. '.$sentence."\na) uno;\nb) dos.")->articles[0];

            $this->assertNull($article->title);
            $this->assertSame($sentence."\n\na) uno;\nb) dos.", $article->body);
        }
    }

    public function test_a_blank_line_in_the_middle_of_a_sentence_does_not_cut_it(): void
    {
        $body = static fn (string $text): string => RuleTextParser::parse("Artículo 1. Pasos.\n".$text)->articles[0]->body;

        $this->assertSame("1- Se pide la sala con un día. La junta responde.\n2- Se usa.", $body("1- Se pide la sala con un día. La\n\njunta responde.\n2- Se usa."));
        $this->assertSame('El local abre cada tarde.', $body("El local abre\n\n\fcada tarde."));
        $this->assertSame('El local abre de lunes a viernes por la tarde.', $body("El local abre de lunes a\n\nviernes por la tarde."));
        // A list without marks, or a line on its own: they were not cut
        $this->assertSame("Son funciones de la junta:\n\nconvocar la asamblea\n\ngestionar el patrimonio\n\nadmitir a los socios", $body("Son funciones de la junta:\n\nconvocar la asamblea\n\ngestionar el patrimonio\n\nadmitir a los socios"));
        $this->assertSame("Lunes a viernes\n\nde 17 a 21 h", $body("Lunes a viernes\n\nde 17 a 21 h"));
        // Finished, or starting with a capital or as a list item, it is another one
        $this->assertSame("El local abre.\n\ncada tarde.", $body("El local abre.\n\ncada tarde."));
        $this->assertSame("Horario\n\nEl local abre.", $body("Horario\n\nEl local abre."));
        $this->assertSame("Casos\n\na) uno;\nb) dos.", $body("Casos\n\na) uno;\nb) dos."));
    }

    public function test_a_list_with_letters_may_start_right_after_the_title(): void
    {
        $article = RuleTextParser::parse("Artículo 5. Fines\na) promover el juego;\nb) enseñarlo.")->articles[0];

        $this->assertSame('Fines', $article->title);
        $this->assertSame("a) promover el juego;\nb) enseñarlo.", $article->body);
    }

    public function test_an_o_is_a_bullet_only_among_other_bullets(): void
    {
        $body = static fn (string $text): string => RuleTextParser::parse("Artículo 1. Faltas.\n".$text)->articles[0]->body;

        $this->assertSame(
            "Las faltas son:\n\n- LEVES\no Llegar tarde a una partida reservada.\no El desorden en la sala\n- GRAVES\no Romper material.\no Reincidir.",
            $body("Las faltas son:\n- LEVES\no Llegar tarde a una partida\nreservada.\no El desorden en la sala\n- GRAVES\no Romper material.\n\n\fo Reincidir."),
        );

        // The conjunction, at the start of a line cut by the page
        $this->assertSame("- La preside el presidente o quien le sustituya.\n- Otra.", $body("- La preside el presidente\no quien le sustituya.\n- Otra."));
        $this->assertSame("- Sedes en Soria o Ávila.\n- Otra.", $body("- Sedes en Soria\no Ávila.\n- Otra."));
        $this->assertSame("- Vivir en Soria o Ávila.\n- Trabajar en Burgos o Palencia.", $body("- Vivir en Soria\no Ávila.\n- Trabajar en Burgos\no Palencia."));
        $this->assertSame(
            "- La asamblea ordinaria la convoca y la preside el Presidente o Vicepresidente, que fija el orden del día.\n- La extraordinaria, si la pide un tercio de los socios, el Secretario o Tesorero, en el plazo de un mes.",
            $body("- La asamblea ordinaria la convoca y la preside el Presidente\no Vicepresidente, que fija el orden del día.\n- La extraordinaria, si la pide un tercio de los socios, el Secretario\no Tesorero, en el plazo de un mes."),
        );
        $this->assertSame('Puede pedirlo un socio o El Consejo.', $body("Puede pedirlo un socio\no El Consejo."));
        $this->assertSame("a) Un socio o La Junta.\nb) Otro.", $body("a) Un socio\no La Junta.\nb) Otro."));
    }

    public function test_a_bullet_alone_on_its_line_goes_with_the_text_below(): void
    {
        $article = RuleTextParser::parse("Artículo 1. Ventajas.\nSon ventajas:\n-\n\nUsar la biblioteca.\n\n•\n\nVotar.\n-\n- Proponer.\n-")->articles[0];

        $this->assertSame("Son ventajas:\n\n- Usar la biblioteca.\n• Votar.\n- Proponer.", $article->body);
    }

    public function test_a_line_cut_right_before_the_mention_of_an_article_opens_none(): void
    {
        foreach ([
            "Pierden la condición según el\nArt 7. También por impago.",
            "El derecho lo reconoce el\nArt 22 CE\ny la ley.",
            "Lo dicen el artículo 5 y\nArtículo 6. También la ley.",
            "Se aplican los\nArt 5-7 de la ley.",
            "SE RIGE POR LO DISPUESTO EN EL\nARTÍCULO 5 DE LA LEY ORGÁNICA 1/2002.",
            "Lo desarrolla el\nCAPÍTULO II. Fines, de la ley.",
        ] as $text) {
            $parsed = RuleTextParser::parse("Artículo 1. Objeto.\n".$text."\nArtículo 2. Fines.\nJugar.");

            $this->assertSame(['Artículo 1', 'Artículo 2'], array_map(static fn (ParsedArticle $article): string => $article->label, $parsed->articles));
            $this->assertSame(str_replace("\n", ' ', $text), $parsed->articles[0]->body);
        }

        // A page break may leave a blank line there
        $parsed = RuleTextParser::parse("Artículo 1. Objeto.\nSe pide según el\n\n\fArt 7. También por correo.");
        $this->assertCount(1, $parsed->articles);
        $this->assertSame("Se pide según el\n\nArt 7. También por correo.", $parsed->articles[0]->body);

        // «Grupo A» is not left hanging, nor is a title without a text
        $this->assertCount(2, RuleTextParser::parse("Artículo 1. Grupos.\nEl primero es el Grupo A\nArtículo 2. Fines.\nJugar.")->articles);
        $this->assertCount(2, RuleTextParser::parse("ART 1. USO DE\nART 2. FINES\nJugar.")->articles);
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function unfinishedArticles(): iterable
    {
        yield 'a letter' => ["La expulsión se decide como dice la letra a\n\nArtículo 8. Cuotas.\nLas fija la asamblea.", ['Artículo 7', 'Artículo 8'], []];
        yield 'a preposition' => ["El club tiene su sede en\nArtículo 8. Cuotas.\nLas fija la asamblea.", ['Artículo 7', 'Artículo 8'], []];
        yield 'a conjunction and a blank line' => ["Se presta con fianza y\n\nDISPOSICIÓN FINAL\nRige desde hoy.", ['Artículo 7', 'Disposición final'], []];
        yield 'a list' => ["- Cada mes, una\n- En agosto, una\nArtículo 8. Cuotas.\nLas fija la asamblea.", ['Artículo 7', 'Artículo 8'], []];
        yield 'a chapter' => ["Los avisos se ponen en el tablón y por\nCAPÍTULO II. CUOTAS\nArtículo 8. Pago.\nCada mes.", ['Artículo 7', 'Artículo 8'], ['Capítulo II. CUOTAS']];
    }

    /**
     * @param  list<string>  $labels
     * @param  list<string>  $headings
     */
    #[DataProvider('unfinishedArticles')]
    public function test_a_text_without_its_end_never_swallows_what_comes_next(string $text, array $labels, array $headings): void
    {
        $parsed = RuleTextParser::parse("Artículo 7. Varios.\n".$text);

        $this->assertSame($labels, array_map(static fn (ParsedArticle $article): string => $article->label, $parsed->articles));
        $this->assertSame($headings, $parsed->articles[1]->headings);
    }

    public function test_the_end_of_a_title_left_hanging_is_joined_even_with_no_text_below(): void
    {
        $parsed = RuleTextParser::parse("ART 1. DISOLUCIÓN DEL CLUB Y LIQUIDACIÓN DEL\nPATRIMONIO\nART 2. FINES\nJugar.");

        $this->assertSame('DISOLUCIÓN DEL CLUB Y LIQUIDACIÓN DEL PATRIMONIO', $parsed->articles[0]->title);
        $this->assertSame(['Artículo 1'], $parsed->emptyArticles);
    }

    public function test_a_heading_without_any_article_is_reported(): void
    {
        $parsed = RuleTextParser::parse("TÍTULO I\nCAPÍTULO I. PREÁMBULO\nTÍTULO II. DEL CLUB\nArtículo 1. Objeto.\nJugar.\nCAPÍTULO II. ANEXO DE TARIFAS Y\nOTRAS CUOTAS\nCAPÍTULO III. FIRMAS\nLas de la junta.");

        $this->assertSame(['Título II. DEL CLUB'], $parsed->articles[0]->headings);
        $this->assertEquals([
            new IgnoredText(null, ['Título I', 'Capítulo I. PREÁMBULO'], 2),
            new IgnoredText('Artículo 1', ['Capítulo II. ANEXO DE TARIFAS Y OTRAS CUOTAS'], 1),
            new IgnoredText('Capítulo III. FIRMAS', ['Las de la junta.'], 1),
        ], $parsed->ignored);
    }

    public function test_one_very_long_line_does_not_make_the_page_wider(): void
    {
        $body = "Personas inscritas y mayores de edad según el censo municipal\nSoria capital, o con el visto bueno de la junta, que se reúne\ncada mes.";
        $url = 'https://example.org/'.str_repeat('una-direccion-larga/', 8);

        $article = RuleTextParser::parse('Artículo 2. '.$body."\nArtículo 3. Web.\nEstá en ".$url)->articles[0];

        $this->assertNull($article->title);
        $this->assertSame(str_replace("\n", ' ', $body), $article->body);
    }

    /**
     * Every word of the text is in the articles, the headings or what is told as left out, and
     * none is made up, wherever the page cut it.
     */
    public function test_no_word_is_ever_lost_wherever_the_page_cuts_the_text(): void
    {
        $paragraphs = [
            'NORMAS DEL CLUB DE EJEMPLO',
            'CAPÍTULO I. EL CLUB, SUS SOCIOS Y EL USO DE LAS SALAS COMUNES Y DEL MATERIAL',
            'ART 1. OBJETO DE ESTAS NORMAS Y DE LOS ACUERDOS DE LA JUNTA',
            'Estas normas desarrollan los estatutos según el artículo 22 de la Constitución, el Art 13.2 de la Ley Orgánica 1/2002 y el Artículo 5 de los estatutos.',
            'ART 2. Convocan las reuniones:',
            '- La Asamblea General, el Presidente o Vicepresidente con quince días de antelación al menos.',
            '- La Junta Directiva, el Secretario o Tesorero, cuando lo pida la mitad de sus vocales o Delegados.',
            '- FALTAS',
            'o Llegar tarde a una partida reservada con otros socios de Soria o Ávila.',
            'o Dejar la sala sin recoger o Con basura en el suelo.',
            'SECCIÓN II- MATERIAL DE LA BIBLIOTECA Y JUEGOS DE MESA DE',
            'ART 3 - Procedimiento para el préstamo de juegos de mesa, de libros y de otro material de la biblioteca.',
            '1- Se pide a la junta en el tablón o por correo, con dos días.',
            '2.- Se devuelve en el plazo de 10 o 12 días, según el Art 7. También en verano.',
            'Artículo 4. La Asamblea General.',
            'LA ASAMBLEA GENERAL ESTA FORMADA POR TODOS LOS SOCIOS O SUS REPRESENTANTES, Y DECIDE POR MAYORÍA.',
            'DISPOSICIÓN FINAL',
            'Entran en vigor hoy.',
            'CAPÍTULO III. ANEXO DE TARIFAS',
        ];
        $words = static fn (string $text): array => preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // The names of articles are written in full, and the dash of a bullet is not a word
        $expected = $words((string) preg_replace('/^ART\b/mu', 'Artículo', implode("\n", $paragraphs)));
        sort($expected);

        foreach (range(30, 130) as $width) {
            foreach (["\n", "\n\n"] as $between) {
                foreach ([0, 9] as $linesPerPage) {
                    $lines = explode("\n", implode($between, array_map(static fn (string $paragraph): string => self::cutAt($paragraph, $width), $paragraphs)));
                    $text = implode("\n", array_map(static fn (int $n, string $line): string => ($linesPerPage > 0 && $n % $linesPerPage === 0 ? "\n\f" : '').$line, array_keys($lines), $lines));

                    $parsed = RuleTextParser::parse($text, RuleKind::InternalRules);

                    $kept = [];
                    $previous = [];
                    foreach ($parsed->articles as $article) {
                        $kept = [...$kept, ...array_diff($article->headings, $previous), $article->label, (string) $article->title, $article->body];
                        $previous = $article->headings;
                    }
                    foreach ($parsed->ignored as $ignored) {
                        $this->assertCount($ignored->count, $ignored->lines);
                        $kept = [...$kept, ...$ignored->lines];
                    }
                    $found = $words(implode("\n", $kept));
                    sort($found);

                    $this->assertSame($expected, $found, "Cut at {$width} columns, {$linesPerPage} lines a page");
                }
            }
        }
    }

    /** As a page of that many characters cuts it */
    private static function cutAt(string $paragraph, int $width): string
    {
        $lines = [''];
        foreach (explode(' ', $paragraph) as $word) {
            $last = array_key_last($lines);
            if ($lines[$last] !== '' && mb_strlen($lines[$last].' '.$word) > $width) {
                $lines[] = $word;
            } else {
                $lines[$last] = ltrim($lines[$last].' '.$word);
            }
        }

        return implode("\n", $lines);
    }

    public function test_a_dash_between_two_words_is_not_a_bullet(): void
    {
        $body = static fn (string $text): string => RuleTextParser::parse("Artículo 1. Horario.\n".$text)->articles[0]->body;

        $this->assertSame('De lunes – viernes, por la tarde.', $body("De lunes\n–\nviernes, por la tarde."));
        $this->assertSame('El presidente - El secretario', $body("El presidente\n-\nEl secretario"));
    }

    public function test_numbers_with_a_dash_are_list_items(): void
    {
        $article = RuleTextParser::parse("Artículo 1. Pasos.\n1- Pedir la\nsala.\n2- Usarla.\n3.- Recogerla.\n4.– Devolver la llave en\n10-12 días.")->articles[0];

        $this->assertSame("1- Pedir la sala.\n2- Usarla.\n3.- Recogerla.\n4.– Devolver la llave en 10-12 días.", $article->body);

        $blocks = ArticleBody::blocks($article->body);
        $this->assertCount(1, $blocks);
        $this->assertSame(['1-', '2-', '3.-', '4.–'], array_column($blocks[0]['items'] ?? [], 'marker'));

        // Part of a date is not
        $this->assertSame('Se aprobó el 12- 3- 2020 en asamblea.', RuleTextParser::parse("Artículo 1. Fecha.\nSe aprobó el\n12- 3- 2020 en asamblea.")->articles[0]->body);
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

    public function test_too_many_articles_are_refused_without_reading_them_all(): void
    {
        $text = str_repeat("Artículo 1.\n", 16_000);
        $start = hrtime(true);

        try {
            RuleTextParser::parse($text);
            $this->fail('Too many articles were accepted');
        } catch (RuleTextNotRecognisedException $exception) {
            $this->assertSame(RuleTextRefusal::TooManyArticles, $exception->reason);
        }

        // Looking for a free anchor for each one took many seconds
        $this->assertLessThan(3.0, (hrtime(true) - $start) / 1e9);
    }

    public function test_an_article_with_nothing_to_see_in_it_is_told_as_empty(): void
    {
        foreach (["\u{3164}", "\u{FE0F}"] as $invisible) {
            $parsed = RuleTextParser::parse("Artículo 1. Nombre.\n{$invisible}\nArtículo 2. Fines.\nJugar.", RuleKind::Statutes);

            $this->assertSame(['Artículo 1'], $parsed->emptyArticles);
        }
    }
}
