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
        /** Display-zone day of the last change to what members see of it, `Y-m-d`; never sent with it */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array{id: string|null, grantor: string, purpose: string, awardedCents: int, receivedCents: int|null, resolutionUrl: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'grantor' => $this->grantor,
            'purpose' => $this->purpose,
            'awardedCents' => $this->awardedCents,
            'receivedCents' => $this->receivedCents,
            'resolutionUrl' => $this->resolutionUrl,
        ];
    }
}
