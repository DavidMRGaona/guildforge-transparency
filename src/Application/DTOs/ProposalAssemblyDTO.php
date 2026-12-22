<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * The assembly a proposal was sent for, as its author reads it. `name` is its kind written to go
 * inside a sentence («asamblea general ordinaria»); `day` is its display-zone day, `Y-m-d`.
 */
final readonly class ProposalAssemblyDTO
{
    public function __construct(
        public string $name,
        public string $day,
        /** It is not going to be held: cancelled, or deleted without having been held */
        public bool $calledOff = false,
    ) {}

    /**
     * @return array{name: string, day: string, calledOff: bool}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'day' => $this->day, 'calledOff' => $this->calledOff];
    }
}
