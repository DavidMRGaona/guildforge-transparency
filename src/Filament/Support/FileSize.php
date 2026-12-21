<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use Illuminate\Support\Number;

/**
 * The size of a private file as the panel shows it, in the panel's language: «15 B», «12,5 kB»,
 * «1,2 MB». Shared by the archive's documents and the copies of the rules.
 */
final class FileSize
{
    public static function format(int $bytes): string
    {
        $locale = app()->getLocale();

        return match (true) {
            $bytes < 1024 => Number::format($bytes, locale: $locale).' B',
            $bytes < 1024 * 1024 => Number::format($bytes / 1024, maxPrecision: 1, locale: $locale).' kB',
            default => Number::format($bytes / (1024 * 1024), maxPrecision: 1, locale: $locale).' MB',
        };
    }
}
