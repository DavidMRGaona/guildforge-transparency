<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use Filament\Forms\Components\Checkbox;

/**
 * The box to publish, call, change or cancel without telling the members. It is for that one save:
 * never stored, and unticked every time.
 */
final class SilentNotice
{
    public const string FIELD = 'without_notice';

    /**
     * @param  string  $text  what the box is about: `publish`, `assembly`, `cancel` or `delete`
     */
    public static function box(string $text): Checkbox
    {
        return Checkbox::make(self::FIELD)
            ->label(__('transparency::messages.notices.silent.'.$text.'.label'))
            ->helperText(__('transparency::messages.notices.silent.'.$text.'.helper'))
            ->default(false);
    }

    /** The same box in a record's form, whose values are the record's */
    public static function boxInForm(string $text): Checkbox
    {
        return self::box($text)->dehydrated(false)->columnSpanFull();
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function isTicked(?array $data): bool
    {
        return ($data[self::FIELD] ?? false) === true;
    }
}
