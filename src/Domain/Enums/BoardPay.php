<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Whether the board's positions are paid (LO 1/2002, art. 11.5). Not saying is no case: null.
 */
enum BoardPay: string
{
    case Unpaid = 'unpaid';

    case Paid = 'paid';

    public function label(): string
    {
        return (string) __('transparency::messages.settings.board_pay.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Unpaid->value => self::Unpaid->label(),
            self::Paid->value => self::Paid->label(),
        ];
    }
}
