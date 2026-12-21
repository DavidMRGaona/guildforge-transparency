<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\ValueObjects;

/**
 * An amount of money in euros, kept as whole cents. Written text is read digit by digit, never
 * through a float, so what a person types is exactly what is stored: «1234,56» is 123456 cents.
 */
final readonly class Euros
{
    /** Whole euros at most (ten digits): far above any grant, far below the integer limit */
    public const int MAX_WHOLE_DIGITS = 10;

    private function __construct(public int $cents) {}

    public static function ofCents(int $cents): self
    {
        if ($cents < 0) {
            throw new \InvalidArgumentException('An amount cannot be negative.');
        }

        return new self($cents);
    }

    /**
     * Digits with an optional decimal part of one or two digits, the comma or the point as
     * separator. No sign, no thousands separators, no currency symbol: null for anything else.
     */
    public static function tryFromText(string $text): ?self
    {
        $text = trim($text);

        if (preg_match('/^(\d{1,'.self::MAX_WHOLE_DIGITS.'})(?:[.,](\d{1,2}))?$/', $text, $parts) !== 1) {
            return null;
        }

        $decimals = str_pad($parts[2] ?? '', 2, '0');

        return new self(((int) $parts[1]) * 100 + (int) $decimals);
    }

    /**
     * «1.234,56 €» in Spanish, «€1,234.56» otherwise. Thousands are always grouped, whatever the
     * number of digits, so the panel and the portal write an amount the same way.
     */
    public function toDisplayText(string $locale): string
    {
        $whole = number_format(intdiv($this->cents, 100), 0, '', $this->isSpanish($locale) ? '.' : ',');
        $cents = str_pad((string) ($this->cents % 100), 2, '0', STR_PAD_LEFT);

        return $this->isSpanish($locale) ? $whole.','.$cents.' €' : '€'.$whole.'.'.$cents;
    }

    private function isSpanish(string $locale): bool
    {
        return str_starts_with(strtolower($locale), 'es');
    }

    /** «1234,50»: what the form shows when editing, always with two decimals */
    public function toFormText(): string
    {
        return intdiv($this->cents, 100).','.str_pad((string) ($this->cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
