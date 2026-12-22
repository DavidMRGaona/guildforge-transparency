<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Concerns;

use Illuminate\Support\Str;

/**
 * The plural label is written in lower case, for the panel's sentences; as the heading and the
 * breadcrumb of the list it starts with a capital.
 */
trait CapitalisesListHeading
{
    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
