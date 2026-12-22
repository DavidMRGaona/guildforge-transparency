<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use App\Domain\Text\LinkedPlainText;
use Modules\Transparency\Domain\NamedLinkText;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NamedLinkTextTest extends TestCase
{
    private const int MAX = 3000;

    public function test_a_named_link_shows_its_name_and_keeps_the_text_around_it(): void
    {
        $this->assertSame([[
            ['text' => 'Lee las ', 'href' => null],
            ['text' => 'preguntas frecuentes', 'href' => '/ayuda/preguntas?tema=1#socios'],
            ['text' => ' antes de escribir.', 'href' => null],
        ]], NamedLinkText::lines('Lee las [preguntas frecuentes](/ayuda/preguntas?tema=1#socios) antes de escribir.', self::MAX));
    }

    public function test_several_links_in_a_line_with_loose_addresses_among_them(): void
    {
        $this->assertSame([[
            ['text' => 'Ver ', 'href' => null],
            ['text' => 'las bases', 'href' => 'https://example.org/bases'],
            ['text' => ', ', 'href' => null],
            ['text' => 'https://example.com/a', 'href' => 'https://example.com/a'],
            ['text' => ' y (', 'href' => null],
            ['text' => 'el portal', 'href' => '/transparencia'],
            ['text' => ').', 'href' => null],
        ]], NamedLinkText::lines('Ver [las bases](https://example.org/bases), https://example.com/a y ([el portal](/transparencia)).', self::MAX));
    }

    public function test_links_next_to_each_other_stay_apart(): void
    {
        $this->assertSame([[
            ['text' => 'uno', 'href' => '/uno'],
            ['text' => 'dos', 'href' => '/dos'],
        ]], NamedLinkText::lines('[uno](/uno)[dos](/dos)', self::MAX));
    }

    public function test_an_address_keeps_its_own_brackets(): void
    {
        $this->assertSame([[
            ['text' => 'el rol', 'href' => 'https://es.wikipedia.org/wiki/Rol_(juego)'],
            ['text' => ').', 'href' => null],
        ]], NamedLinkText::lines('[el rol](https://es.wikipedia.org/wiki/Rol_(juego))).', self::MAX));
    }

    public function test_paragraphs_are_cut_as_in_any_other_text(): void
    {
        $this->assertSame([
            [['text' => 'Uno', 'href' => '/uno']],
            [],
            [['text' => 'Dos', 'href' => null]],
            [['text' => 'tres', 'href' => null]],
        ], NamedLinkText::lines("\n [Uno](/uno) \r\n\n \n\nDos\n\ttres\n\n", self::MAX));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLinks(): iterable
    {
        yield 'a script' => ['[pulsa](javascript:alert(1))'];
        yield 'a script in capitals' => ['[pulsa](JaVaScRiPt:alert(1))'];
        yield 'data' => ['[pulsa](data:text/html;base64,PHNjcmlwdD4=)'];
        yield 'mail' => ['[pulsa](mailto:hola@example.org)'];
        yield 'http' => ['[pulsa](http://example.org)'];
        yield 'another site without its scheme' => ['[pulsa](//evil.example/a)'];
        yield 'a backslash after the bar' => ['[pulsa](/\evil.example)'];
        yield 'a backslash in the address' => ['[pulsa](https://bank.example\@evil.example)'];
        yield 'a user in the address' => ['[pulsa](https://bank.example@evil.example)'];
        yield 'a user and a password' => ['[pulsa](https://bank:example@evil.example/a)'];
        yield 'a relative path' => ['[pulsa](ayuda/preguntas)'];
        yield 'an anchor' => ['[pulsa](#socios)'];
        yield 'no address' => ['[pulsa]()'];
        yield 'no host' => ['[pulsa](https:///a)'];
        yield 'a host with letters that look like others' => ["[pulsa](https://b\u{0430}nk.example)"];
        yield 'an invisible character in the host' => ["[pulsa](https://bank\u{200B}.example)"];
        yield 'an invisible character in the path' => ["[pulsa](/ay\u{200B}uda)"];
        yield 'no name' => ['[](https://example.org)'];
        yield 'a blank name' => ['[  ](https://example.org)'];
        yield 'an invisible name' => ["[\u{200B}\u{3164}\u{2060}](https://example.org)"];
        yield 'the address of another site' => ['[https://bank.example/](https://evil.example/)'];
        yield 'an address without its scheme' => ['[www.bank.example](https://evil.example)'];
        yield 'an address among other words' => ['[entra en bank.example ahora](https://evil.example)'];
        yield 'an address in capitals' => ['[BANK.EXAMPLE](https://evil.example)'];
        yield 'an address with an invisible character' => ["[bank\u{200B}.exam\u{2060}ple](https://evil.example)"];
        yield 'an address with letters that look like others' => ["[b\u{0430}nk.example](https://bank.example)"];
        yield 'an address with a full width dot' => ["[bank\u{FF0E}example](https://evil.example)"];
        yield 'an address with a user' => ['[https://evil.example@bank.example](https://evil.example)'];
        yield 'an address with no dots' => ['[https://localhost/a](https://evil.example)'];
        yield 'an address of http' => ['[http://bank.example](https://evil.example)'];
        yield 'the domain and the address of its attacker' => ['[bank.example](https://bank.example.evil.example)'];
        yield 'a subdomain passing for its parent' => ['[bank.example](https://login.bank.example)'];
        yield 'another port' => ['[bank.example](https://bank.example:8443)'];
        yield 'another page of the same site' => ['[https://example.org/a](https://example.org/b)'];
        yield 'a mail address of another site' => ['[hola@example.org](https://evil.example)'];
        yield 'a joiner after the dot' => ["[bank.\u{034F}example](https://evil.example)"];
        yield 'a variation selector after the dot' => ["[bank.\u{FE0F}example](https://evil.example)"];
        yield 'a reserved character after the dot' => ["[bank.\u{2065}example](https://evil.example)"];
        yield 'another reserved character after the dot' => ["[bank.\u{FFF0}example](https://evil.example)"];
        yield 'a reserved character before the dot' => ["[bank\u{2065}.example](https://evil.example)"];
        yield 'a filler inside the address' => ["[bank\u{3164}.example](https://evil.example)"];
        yield 'a blank nobody sees' => ["[bank.\u{200A}example](https://evil.example)"];
        yield 'an accent on the dot' => ["[bank.\u{0323}example](https://evil.example)"];
        yield 'a hyphenation point' => ["[bank\u{2027}example](https://evil.example)"];
        yield 'a dot of another alphabet' => ["[bank\u{A4F8}example](https://evil.example)"];
        yield 'an address in numbers' => ['[192.0.2.10/login](https://evil.example)'];
        yield 'an address in numbers alone' => ['[entra en 192.0.2.10](https://evil.example)'];
        yield 'an address in numbers after a hyphen' => ['-[192.0.2.10/login](https://evil.example)'];
        yield 'an address in numbers after a hyphen of its name' => ['[-192.0.2.10](https://evil.example)'];
        yield 'an address in numbers after a low line' => ['IP_[192.0.2.10](https://evil.example)'];
        yield 'an address in numbers with a mark on a dot' => ["[192.\u{0323}0.2.10](https://evil.example)"];
        yield 'an address in numbers with a mark on a number' => ["[192\u{0323}.0.2.10](https://evil.example)"];
        yield 'an address in numbers with a mark between two digits' => ["[1\u{0323}92.0.2.10](https://evil.example)"];
        yield 'an address in numbers with a mark in every group' => ["[19\u{0323}2.0\u{0323}.2.1\u{0323}0\u{0323}](https://evil.example)"];
        yield 'an address passing for a scheme' => ['[bank.example](https://evil.example)://evil.example'];
        yield 'an address passing for a scheme in the name' => ['[bank.example://evil.example](https://evil.example)'];
        yield 'the address of its attacker passing for a scheme' => ['[evil.example://bank.example](https://evil.example)'];
        yield 'an address passing for a scheme with backslashes' => ['[www.bank.example](https://evil.example):\\\\evil.example'];
        yield 'an address passing for a scheme across two links' => ['[bank.example](https://evil.example)://[evil.example](/x)'];
        yield 'an address after a word and a full stop, to the site' => ['[ver.https://bank.example](/a)'];
        yield 'a word next to a full stop, to another site' => ['[1.Estatutos](https://example.org/a)'];
        yield 'an address leading to a path of the site' => ['[https://example.org](/ayuda)'];
        yield 'an address with www leading to a path of the site' => ['[www.example.org](/ayuda)'];
        yield 'a path leading to another' => ['[/ayuda](/transparencia)'];
        yield 'a path leading to another site' => ['[/ayuda](https://evil.example/ayuda)'];
    }

    /**
     * As before there were links with a name: the text as written, and each address linked to itself.
     */
    #[DataProvider('refusedLinks')]
    public function test_what_is_not_a_valid_link_is_read_as_any_other_text(string $written): void
    {
        foreach ([$written, 'Aquí: '.$written.' fin'] as $text) {
            $lines = NamedLinkText::lines($text, self::MAX);

            $this->assertSame(LinkedPlainText::lines($text, self::MAX), $lines);
            foreach ($lines[0] as $segment) {
                $this->assertContains($segment['href'], [null, $segment['text']]);
            }
        }
    }

    public function test_the_addresses_of_what_is_no_link_with_a_name_still_lead_to_themselves(): void
    {
        $this->assertSame([[
            ['text' => '[bases](', 'href' => null],
            ['text' => 'http://example.org/a', 'href' => 'http://example.org/a'],
            ['text' => ') y [www.otra.example](', 'href' => null],
            ['text' => 'https://example.org', 'href' => 'https://example.org'],
            ['text' => '), y ', 'href' => null],
            ['text' => 'el portal', 'href' => '/transparencia'],
        ]], NamedLinkText::lines('[bases](http://example.org/a) y [www.otra.example](https://example.org), y [el portal](/transparencia)', self::MAX));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function sentencesAboutTheSite(): iterable
    {
        yield 'a link right after a full stop' => ['normas.', 'Estatutos', '/transparencia/estatutos', ''];
        yield 'a word right after the link' => ['', 'estatutos', '/a', '.Gracias'];
        yield 'a number' => ['', '1.Estatutos', '/a', ''];
        yield 'an initial' => ['', 'Guía de D.Juan', '/a', ''];
        yield 'a sentence in the name' => ['', 'Normas de 2026.Texto completo', '/a', ''];
        yield 'a file' => ['', 'bases.zip', '/a', ''];
        yield 'four numbers' => ['', 'Punto 3.1.2.4', '/a', ''];
    }

    #[DataProvider('sentencesAboutTheSite')]
    public function test_a_word_next_to_a_full_stop_may_lead_to_the_site(string $before, string $name, string $url, string $after): void
    {
        $this->assertSame(
            [array_values(array_filter([
                ['text' => $before, 'href' => null],
                ['text' => $name, 'href' => $url],
                ['text' => $after, 'href' => null],
            ], static fn (array $segment): bool => $segment['text'] !== ''))],
            NamedLinkText::lines("{$before}[{$name}]({$url}){$after}", self::MAX),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function namesThatTellTheirAddress(): iterable
    {
        yield 'the same address' => ['https://example.org/a?b=1', 'https://example.org/a?b=1'];
        yield 'the site of a page' => ['example.org', 'https://example.org/a/b'];
        yield 'without the www' => ['Example.org', 'https://www.example.org/'];
        yield 'with the www' => ['www.example.org.', 'https://example.org'];
        yield 'without the scheme' => ['example.org/bases', 'https://example.org/bases/'];
        yield 'a path of the site' => ['/ayuda', '/ayuda'];
        yield 'the usual port' => ['example.org', 'https://example.org:443/a'];
    }

    #[DataProvider('namesThatTellTheirAddress')]
    public function test_a_name_may_be_the_address_it_leads_to(string $name, string $url): void
    {
        $this->assertSame([[['text' => $name, 'href' => $url]]], NamedLinkText::lines("[{$name}]({$url})", self::MAX));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ordinaryNames(): iterable
    {
        yield 'a file' => ['estatutos.pdf'];
        yield 'an abbreviation' => ['S.A. y arts. 3.1 y 4.2'];
        yield 'an amount' => ['1.500,00 €'];
        yield 'an emoji of several characters' => ["Familias \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}"];
        yield 'a bar' => ['y/o cuotas'];
        yield 'markup' => ['<b>negrita</b>'];
    }

    #[DataProvider('ordinaryNames')]
    public function test_ordinary_names_are_not_taken_for_addresses(string $name): void
    {
        $this->assertSame([[['text' => $name, 'href' => 'https://example.org/a']]], NamedLinkText::lines("[{$name}](https://example.org/a)", self::MAX));
    }

    public function test_a_link_never_completes_an_address_written_around_it(): void
    {
        foreach ([
            'https://bank.example/[login](https://evil.example)',
            // Two links that together read as an address
            '[bank.](https://evil.example)[example](https://evil.example)',
            'https://bank.example/[login](/a)',
            'bank.example/[login](https://evil.example)',
            'bank.[example](https://evil.example)',
            '[bank](https://evil.example).example',
        ] as $written) {
            foreach (NamedLinkText::lines($written, self::MAX)[0] as $segment) {
                $this->assertContains($segment['href'], [null, $segment['text']], $written);
            }
        }
    }

    public function test_direction_marks_are_dropped_before_reading_the_link(): void
    {
        $this->assertSame(
            [[['text' => 'elpmaxe', 'href' => 'https://example.org']]],
            NamedLinkText::lines("[\u{202E}elpmaxe](https://exam\u{2066}ple.org)", self::MAX),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function textsWithoutNamedLinks(): iterable
    {
        yield 'loose addresses' => ["Ver https://example.org/a), http://example.com.\n\nY javascript:alert(1)"];
        yield 'brackets of a sentence' => ['El artículo [12] (ver https://example.org) y [13]'];
        yield 'an address with blanks' => ['[nombre](https://example.org "título")'];
        yield 'a link left open' => ['[nombre](https://example.org/a'];
        yield 'a name in two lines' => ["[nom\nbre](https://example.org)"];
        yield 'nothing' => [" \n "];
    }

    #[DataProvider('textsWithoutNamedLinks')]
    public function test_a_text_without_named_links_is_drawn_as_always(string $text): void
    {
        $this->assertSame(LinkedPlainText::lines($text, self::MAX), NamedLinkText::lines($text, self::MAX));
    }

    public function test_the_limit_never_cuts_a_link_through(): void
    {
        $this->assertSame('Ver', NamedLinkText::cut('Ver [las bases](https://example.org/bases)', 30));
        $this->assertSame('Ver', NamedLinkText::cut('Ver [las bases](/ayuda/bases)', 10));
        $this->assertSame('Ver', NamedLinkText::cut('Ver https://bank.example.evil.example/a', 24));
        $this->assertSame('Ver [las bases](/a)', NamedLinkText::cut('Ver [las bases](/a) y más', 19));
        $this->assertSame('ññ', NamedLinkText::cut('ñññ', 2));
        $this->assertSame('igual', NamedLinkText::cut('igual', 5));

        $this->assertSame([[['text' => 'Ver', 'href' => null]]], NamedLinkText::lines('Ver [las bases](https://example.org/bases)', 30));
    }

    public function test_the_introduction_and_the_purposes_take_named_links(): void
    {
        $lines = [[['text' => 'Bases', 'href' => '/bases']]];

        $this->assertSame($lines, Introduction::fromInput('[Bases](/bases)')->lines());
        $this->assertSame($lines, AssociationDetails::fromInput(null, null, '[Bases](/bases)', null)->purposeLines());

        // The text kept is what was written, and a link the limit splits is left out whole
        $this->assertSame('[Bases](/bases)', Introduction::fromInput('[Bases](/bases)')->text);
        $long = str_repeat('a', Introduction::MAX_LENGTH - 10);
        $this->assertSame($long, Introduction::fromInput($long.' [Bases](https://example.org)')->text);
    }

    public function test_a_hostile_text_is_read_in_no_time(): void
    {
        $start = hrtime(true);
        foreach (['[a](', '[', '](', '(', '[a](/b)', 'a.', '[a.](/b)', 'https://a.b/['] as $piece) {
            NamedLinkText::lines(mb_substr(str_repeat($piece, self::MAX), 0, self::MAX), self::MAX);
        }

        $this->assertLessThan(2.0, (hrtime(true) - $start) / 1e9);
    }

    public function test_a_line_that_cannot_be_read_has_no_links_with_a_name(): void
    {
        $text = '['.str_repeat('a.', 1000).'](https://example.org)';
        $this->assertSame('https://example.org', NamedLinkText::lines($text, self::MAX)[0][0]['href']);

        $jit = (string) ini_set('pcre.jit', '0');
        $limit = (string) ini_set('pcre.backtrack_limit', '500');

        try {
            $lines = NamedLinkText::lines($text, self::MAX);
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $limit);
        }

        $this->assertSame(LinkedPlainText::lines($text, self::MAX), $lines);
    }

    public function test_a_long_text_never_lets_a_deceiving_name_through(): void
    {
        $deceiving = '[https://bank.example/](https://evil.example)';

        foreach (['a.', 'a', '(', '[', '-', 'https://a.example/', "e\u{0301}", '1.', '[a](/b)', '[a.](https://a.example)'] as $piece) {
            foreach ([
                str_repeat($piece, intdiv(self::MAX - 100, mb_strlen($piece))).$deceiving,
                $deceiving.str_repeat($piece, intdiv(self::MAX - 100, mb_strlen($piece))),
                '['.str_repeat($piece, intdiv(self::MAX - 100, mb_strlen($piece))).' bank.example](https://evil.example)',
            ] as $text) {
                foreach (array_merge(...NamedLinkText::lines($text, self::MAX)) as $segment) {
                    if (str_contains((string) $segment['href'], 'evil.example')) {
                        $this->assertSame($segment['text'], $segment['href'], $piece);
                    }
                }
            }
        }

        $this->addToAssertionCount(1);
    }
}
