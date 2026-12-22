<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * The next assembly, for whoever is about to propose something: while it is `open`, a proposal sent
 * now is for it; with its last day gone, for a later one.
 */
final readonly class NextProposalAssemblyDTO
{
    public function __construct(
        public ProposalAssemblyDTO $assembly,
        /** Last display-zone day it takes proposals, included, `Y-m-d`; null when the board set none */
        public ?string $until,
        public bool $open,
    ) {}

    /**
     * @return array{name: string, day: string, until: string|null, open: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->assembly->name,
            'day' => $this->assembly->day,
            'until' => $this->until,
            'open' => $this->open,
        ];
    }
}
