<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Where a proposal for the agenda stands: waiting for the board, accepted or refused, always with a
 * written answer. Only a pending one can be closed, once. Accepting it writes nothing in any
 * agenda: the board does it by hand.
 */
enum ProposalStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function isClosed(): bool
    {
        return $this !== self::Pending;
    }

    public function label(): string
    {
        return (string) __('transparency::messages.proposals.statuses.'.$this->value);
    }

    public function colour(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Accepted => 'success',
            self::Rejected => 'danger',
        };
    }
}
