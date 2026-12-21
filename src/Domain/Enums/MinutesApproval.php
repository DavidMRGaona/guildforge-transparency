<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Where minutes stand: members read them before the assembly that votes them, marked as pending.
 * Once approved, their file no longer changes.
 */
enum MinutesApproval: string
{
    case Pending = 'pending';
    case Approved = 'approved';

    public function label(): string
    {
        return (string) __('transparency::messages.documents.approval.statuses.'.$this->value);
    }

    public function colour(): string
    {
        return $this === self::Approved ? 'success' : 'warning';
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Pending->value => self::Pending->label(),
            self::Approved->value => self::Approved->label(),
        ];
    }
}
