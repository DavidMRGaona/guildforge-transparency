<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Ordinary (at least once a year, LO 1/2002, art. 11.4) or extraordinary general assembly.
 */
enum AssemblyKind: string
{
    case Ordinary = 'ordinary';
    case Extraordinary = 'extraordinary';

    /** «Ordinaria», for the panel's fields and filters */
    public function label(): string
    {
        return (string) __('transparency::messages.assemblies.kinds.'.$this->value);
    }

    /** «Asamblea general ordinaria»: how the portal and calendars name it */
    public function title(): string
    {
        return (string) __('transparency::messages.assemblies.titles.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Ordinary->value => self::Ordinary->label(),
            self::Extraordinary->value => self::Extraordinary->label(),
        ];
    }
}
