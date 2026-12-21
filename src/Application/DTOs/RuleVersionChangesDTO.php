<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use DateTimeImmutable;

/**
 * What the panel's form sends when a version of the rules is saved. Each date only counts for the
 * statuses that have it: the assembly's for a proposal, approval and registration for a version in
 * force or repealed, the repeal's for a repealed one. The text, when given, only while it is a
 * draft or a proposal.
 */
final readonly class RuleVersionChangesDTO
{
    public function __construct(
        public string $name,
        public ?string $text = null,
        public ?DateTimeImmutable $assemblyOn = null,
        public ?DateTimeImmutable $approvedOn = null,
        public ?DateTimeImmutable $registeredOn = null,
        public ?DateTimeImmutable $repealedOn = null,
    ) {}
}
