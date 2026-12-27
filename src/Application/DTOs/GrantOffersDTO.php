<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use App\Application\Association\Grants\DTOs\ReceivedGrantDTO;
use App\Application\Association\Grants\Enums\ReceivedGrantsOutcome;

/**
 * The grants of the treasury that are not in the portal. Without a Read outcome there are none
 * because nobody can tell, not because there are none.
 */
final readonly class GrantOffersDTO
{
    /**
     * @param  list<ReceivedGrantDTO>  $grants  the latest awarded first
     */
    public function __construct(
        public ReceivedGrantsOutcome $outcome,
        public array $grants,
    ) {}

    public function find(string $grantId): ?ReceivedGrantDTO
    {
        return array_find($this->grants, static fn (ReceivedGrantDTO $grant): bool => $grant->id === $grantId);
    }
}
