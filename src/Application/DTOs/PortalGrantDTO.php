<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * A grant as the portal lists it. The resolution address is the site's own download route and
 * is only present when that document is published. Without id for whoever is not a member: it holds
 * the instant the grant was written.
 */
final readonly class PortalGrantDTO
{
    public function __construct(
        public ?string $id,
        public string $grantor,
        public string $purpose,
        public int $awardedCents,
        public ?int $receivedCents,
        public ?string $resolutionUrl,
        /** Null when nothing was given back, or nobody said: only what was is worth a line */
        public ?int $returnedCents = null,
        /** Display-zone day its amounts are of, `Y-m-d`, while the treasury they follow does not answer */
        public ?string $amountsAsOf = null,
        /** Whether what was received is not of that day, since somebody wrote it by hand */
        public bool $receivedApart = false,
        /** Display-zone day of the last change to what members see of it, `Y-m-d`; never sent with it */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array{id: string|null, grantor: string, purpose: string, awardedCents: int, receivedCents: int|null, returnedCents: int|null, amountsAsOf: string|null, receivedApart: bool, resolutionUrl: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'grantor' => $this->grantor,
            'purpose' => $this->purpose,
            'awardedCents' => $this->awardedCents,
            'receivedCents' => $this->receivedCents,
            'returnedCents' => $this->returnedCents,
            'amountsAsOf' => $this->amountsAsOf,
            'receivedApart' => $this->receivedApart,
            'resolutionUrl' => $this->resolutionUrl,
        ];
    }
}
