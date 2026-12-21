<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * The association's rules: its statutes and its internal rules («normas de régimen interno»).
 * Each kind has its own versions, at most one in force at a time, and its own page.
 */
enum RuleKind: string
{
    case Statutes = 'statutes';
    case InternalRules = 'internal_rules';

    public function label(): string
    {
        return (string) __('transparency::messages.rules.kinds.'.$this->value);
    }

    /** The portal page's route */
    public function routeName(): string
    {
        return match ($this) {
            self::Statutes => 'transparency.statutes',
            self::InternalRules => 'transparency.internal-rules',
        };
    }

    /** Only the statutes are inscribed in the register of associations */
    public function isRegistered(): bool
    {
        return $this === self::Statutes;
    }
}
