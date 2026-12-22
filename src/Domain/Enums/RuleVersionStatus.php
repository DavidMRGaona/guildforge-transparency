<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Where a version of the rules stands. A draft is only seen in the panel; a proposal is read by the
 * members before the assembly votes it («Propuesta para la asamblea del …»); one version of each
 * kind is in force at a time; repealed versions stay readable on their page.
 */
enum RuleVersionStatus: string
{
    case Draft = 'draft';
    case Proposed = 'proposed';
    case InForce = 'in_force';
    case Repealed = 'repealed';

    public function label(): string
    {
        return (string) __('transparency::messages.rules.statuses.'.$this->value);
    }

    /** In the panel; a draft has the same colour as a draft document */
    public function colour(): string
    {
        return match ($this) {
            self::Draft => DocumentStatus::Draft->colour(),
            self::Proposed => 'info',
            self::InForce => 'success',
            self::Repealed => 'danger',
        };
    }

    /** Members read it on the portal */
    public function isPublished(): bool
    {
        return $this !== self::Draft;
    }

    /** Its text can still change: once approved, only its dates may be corrected */
    public function allowsTextChanges(): bool
    {
        return $this === self::Draft || $this === self::Proposed;
    }

    /** It never was in force: deleting it loses no part of the association's history */
    public function isDeletable(): bool
    {
        return $this === self::Draft || $this === self::Proposed;
    }

    /**
     * Its articles are found by the search: the version in force and the proposal. Repealed ones
     * are read on their page only, drafts never leave the panel.
     */
    public function isSearchable(): bool
    {
        return $this === self::InForce || $this === self::Proposed;
    }

    /**
     * @return list<string>
     */
    public static function searchableValues(): array
    {
        return [self::Proposed->value, self::InForce->value];
    }

    /**
     * @return list<string>
     */
    public static function publishedValues(): array
    {
        return [self::Proposed->value, self::InForce->value, self::Repealed->value];
    }
}
