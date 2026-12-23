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
        /** Null when it was sent for none in particular, or while the portal does not show the next assembly */
        public ?ProposalAssemblyDTO $assembly,
        /** It was sent for a coming assembly, none called then, and the portal may say so */
        public bool $forComing,
        /** Display-zone day, `Y-m-d` */
        public string $createdOn,
        /** Display-zone day the board answered, `Y-m-d`; null while it is pending */
        public ?string $answeredOn,
    ) {}

    /**
     * @return array{id: string, point: string, reason: string, status: string, response: string|null, assembly: array{name: string, day: string, calledOff: bool}|null, forComing: bool, createdOn: string, answeredOn: string|null}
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
            'forComing' => $this->forComing,
            'createdOn' => $this->createdOn,
            'answeredOn' => $this->answeredOn,
        ];
    }
}
