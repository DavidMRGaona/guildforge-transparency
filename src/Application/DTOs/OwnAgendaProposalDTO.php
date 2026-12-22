<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * One of a member's own proposals for the agenda, as the portal shows it: never anybody else's,
 * never an account id nor who answered.
 */
final readonly class OwnAgendaProposalDTO
{
    public function __construct(
        public string $id,
        public string $point,
        public string $reason,
        public string $status,
        public ?string $response,
        /** Null when it was sent for no assembly in particular */
        public ?ProposalAssemblyDTO $assembly,
        /** Display-zone day, written out */
        public string $createdOn,
        /** Display-zone day of the last change to it (sent or closed), `Y-m-d`; never sent with it */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array{id: string, point: string, reason: string, status: string, response: string|null, assembly: array{name: string, day: string}|null, createdOn: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'point' => $this->point,
            'reason' => $this->reason,
            'status' => $this->status,
            'response' => $this->response,
            'assembly' => $this->assembly?->toArray(),
            'createdOn' => $this->createdOn,
        ];
    }
}
