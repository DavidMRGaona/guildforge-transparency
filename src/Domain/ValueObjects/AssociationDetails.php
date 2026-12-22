<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\ValueObjects;

use DateTimeImmutable;
use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\NamedLinkText;

/**
 * What the board writes about the association in the portal's settings: the day it was founded, its
 * territorial scope, its purposes and whether the board is paid. Plain text, never HTML; the links in
 * the purposes may have a name (NamedLinkText). Anything that cannot be read (a day that does not
 * exist, a value of another type) is empty.
 */
final readonly class AssociationDetails
{
    /** Keys in the module's settings */
    public const string FOUNDED_ON = 'association_founded_on';

    public const string SCOPE = 'association_scope';

    public const string PURPOSES = 'association_purposes';

    public const string BOARD_PAY = 'association_board_pay';

    /** Characters (code points) at most */
    public const int SCOPE_MAX_LENGTH = 120;

    public const int PURPOSES_MAX_LENGTH = 1000;

    private function __construct(
        /** Calendar day, `Y-m-d` */
        public ?string $foundedOn,
        public string $scope,
        public string $purposes,
        public ?BoardPay $boardPay,
    ) {}

    public static function fromInput(?string $foundedOn, ?string $scope, ?string $purposes, ?BoardPay $boardPay): self
    {
        return new self(
            self::day($foundedOn),
            OneLineText::clean($scope, self::SCOPE_MAX_LENGTH),
            ParagraphText::clean($purposes, self::PURPOSES_MAX_LENGTH),
            $boardPay,
        );
    }

    /**
     * @param  array<array-key, mixed>  $settings
     */
    public static function fromSettings(array $settings): self
    {
        $text = static function (string $key) use ($settings): ?string {
            $value = $settings[$key] ?? null;

            return is_string($value) ? $value : null;
        };

        return self::fromInput(
            $text(self::FOUNDED_ON),
            $text(self::SCOPE),
            $text(self::PURPOSES),
            BoardPay::tryFrom($text(self::BOARD_PAY) ?? ''),
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toSettings(): array
    {
        return [
            self::FOUNDED_ON => $this->foundedOn,
            self::SCOPE => $this->scope,
            self::PURPOSES => $this->purposes,
            self::BOARD_PAY => $this->boardPay?->value,
        ];
    }

    public function isEmpty(): bool
    {
        return $this->foundedOn === null && $this->scope === '' && $this->purposes === '' && ! $this->boardPay instanceof BoardPay;
    }

    /**
     * @return list<list<array{text: string, href: string|null}>>
     */
    public function purposeLines(): array
    {
        return NamedLinkText::lines($this->purposes, self::PURPOSES_MAX_LENGTH);
    }

    private static function day(?string $value): ?string
    {
        // A date picker may hand over a time as well
        $day = substr(trim($value ?? ''), 0, 10);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        return $date !== false && $date->format('Y-m-d') === $day ? $day : null;
    }
}
