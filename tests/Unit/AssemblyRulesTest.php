<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use Modules\Transparency\Domain\AssemblyRules;
use Modules\Transparency\Domain\ProposalRules;
use Modules\Transparency\Domain\ValueObjects\OneLineText;
use Modules\Transparency\Domain\VisibleText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The link of an online assembly: an absolute https address only, and the agenda: short plain
 * lines, without blanks, in their order.
 */
final class AssemblyRulesTest extends TestCase
{
    public function test_an_https_address_is_kept_as_written_without_surrounding_spaces(): void
    {
        $this->assertSame('https://meet.example.org/asamblea?id=1', AssemblyRules::onlineUrl('  https://meet.example.org/asamblea?id=1 '));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function refusedLinks(): array
    {
        return [
            'plain http' => ['http://meet.example.org/a'],
            'a path of the site' => ['/transparencia'],
            'protocol-relative' => ['//meet.example.org/a'],
            'javascript' => ['javascript:alert(1)'],
            'with a user name' => ['https://ana@meet.example.org/a'],
            'with spaces inside' => ['https://meet.example.org/a b'],
            'no host' => ['https:///a'],
            'too long' => ['https://meet.example.org/'.str_repeat('a', AssemblyRules::ONLINE_URL_MAX_LENGTH)],
            'blank' => ['   '],
            'not a string' => [42],
        ];
    }

    #[DataProvider('refusedLinks')]
    public function test_anything_but_an_absolute_https_address_is_refused(mixed $link): void
    {
        $this->assertNull(AssemblyRules::onlineUrl($link));
    }

    public function test_the_agenda_keeps_its_order_and_drops_blank_items(): void
    {
        $this->assertSame(
            ['Lectura del acta', 'Cuentas del ejercicio', 'Ruegos y preguntas'],
            AssemblyRules::agenda(['  Lectura del acta ', '', '   ', "Cuentas\tdel ejercicio", null, 'Ruegos y preguntas']),
        );
    }

    public function test_the_agenda_drops_format_characters_and_cuts_long_items(): void
    {
        $items = AssemblyRules::agenda(["Cuentas\u{202E} del ejercicio", str_repeat('a', AssemblyRules::AGENDA_ITEM_MAX_LENGTH + 10)]);

        $this->assertSame('Cuentas del ejercicio', $items[0]);
        $this->assertSame(AssemblyRules::AGENDA_ITEM_MAX_LENGTH, mb_strlen($items[1]));
    }

    /**
     * Loose marks draw nothing: an item, or a place, made of them would be a blank line
     */
    public function test_an_item_or_a_place_with_nothing_to_see_is_dropped(): void
    {
        $this->assertSame(['Cuentas'], AssemblyRules::agenda(["\u{FE0F}", 'Cuentas', "\u{0301} \u{200B}"]));
        $this->assertNull(AssemblyRules::place("\u{FE0F}"));
        $this->assertSame('', ProposalRules::point("\u{FE0F}"));

        foreach (["\u{FE0F}", "\u{0301}", '   '] as $nothing) {
            $this->assertFalse(VisibleText::isIn($nothing));
        }
        $this->assertTrue(VisibleText::isIn('Elección de la junta'));
        $this->assertMatchesRegularExpression(OneLineText::PLAIN_PATTERN, 'Elección de la junta');
        $this->assertDoesNotMatchRegularExpression(OneLineText::PLAIN_PATTERN, "Elección\n");
        $this->assertDoesNotMatchRegularExpression(OneLineText::PLAIN_PATTERN, "Elección \u{202E}de la junta");
    }

    public function test_anything_but_a_list_is_an_empty_agenda(): void
    {
        $this->assertSame([], AssemblyRules::agenda('Lectura del acta'));
        $this->assertSame([], AssemblyRules::agenda(null));
    }
}
