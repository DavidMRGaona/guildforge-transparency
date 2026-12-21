<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use Modules\Transparency\Domain\ValueObjects\Euros;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EurosTest extends TestCase
{
    /**
     * @return array<string, array{string, int}>
     */
    public static function acceptedTexts(): array
    {
        return [
            'whole euros' => ['1234', 123400],
            'comma decimals' => ['1234,56', 123456],
            'point decimals' => ['1234.56', 123456],
            'one decimal is tens of cents' => ['12,5', 1250],
            'zero' => ['0', 0],
            'cents only' => ['0,07', 7],
            'trailing point decimals zero' => ['10,00', 1000],
            // 19.99 * 100 is 1998.9999999999998 as a float: digits are read, never multiplied
            'a float trap' => ['19,99', 1999],
            'another float trap' => ['0,29', 29],
            'surrounding blanks' => ['  250,10 ', 25010],
            'the largest whole amount' => ['9999999999,99', 999999999999],
        ];
    }

    #[DataProvider('acceptedTexts')]
    public function test_it_reads_euros_into_exact_cents(string $text, int $cents): void
    {
        $this->assertSame($cents, Euros::tryFromText($text)?->cents);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedTexts(): array
    {
        return [
            'empty' => [''],
            'blank' => ['   '],
            'negative' => ['-5'],
            'positive sign' => ['+5'],
            'three decimals' => ['1,234'],
            'thousands separators' => ['1.234,56'],
            'both separators' => ['1,234.56'],
            'currency symbol' => ['12 €'],
            'letters' => ['abc'],
            'exponent' => ['1e3'],
            'no digits before the comma' => [',50'],
            'a lone separator' => ['12,'],
            'too many digits' => ['12345678901'],
            'a line break' => ["12\n3"],
        ];
    }

    #[DataProvider('refusedTexts')]
    public function test_it_refuses_what_is_not_a_plain_amount(string $text): void
    {
        $this->assertNull(Euros::tryFromText($text));
    }

    public function test_it_writes_cents_back_for_the_form_with_two_decimals(): void
    {
        $this->assertSame('1234,56', Euros::ofCents(123456)->toFormText());
        $this->assertSame('12,50', Euros::ofCents(1250)->toFormText());
        $this->assertSame('0,07', Euros::ofCents(7)->toFormText());
        $this->assertSame('0,00', Euros::ofCents(0)->toFormText());
    }

    public function test_what_the_form_writes_reads_back_the_same(): void
    {
        foreach ([0, 1, 99, 100, 1999, 123456, 999999999999] as $cents) {
            $this->assertSame($cents, Euros::tryFromText(Euros::ofCents($cents)->toFormText())?->cents);
        }
    }

    public function test_negative_cents_are_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Euros::ofCents(-1);
    }

    public function test_it_groups_thousands_whatever_the_number_of_digits(): void
    {
        $this->assertSame('1.234,56 €', Euros::ofCents(123456)->toDisplayText('es'));
        $this->assertSame('999,99 €', Euros::ofCents(99999)->toDisplayText('es_ES'));
        $this->assertSame('1.234.567,00 €', Euros::ofCents(123456700)->toDisplayText('es'));
        $this->assertSame('0,05 €', Euros::ofCents(5)->toDisplayText('es'));
        $this->assertSame('€1,234.56', Euros::ofCents(123456)->toDisplayText('en'));
    }
}
