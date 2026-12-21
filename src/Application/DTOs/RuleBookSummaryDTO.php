<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Enums\RuleKind;

/**
 * One kind of rules as the portal's first block shows it: the version in force with its dates and
 * the address of its certified copy, and whether a new one is proposed. Dates are calendar days, `Y-m-d`.
 */
final readonly class RuleBookSummaryDTO
{
    public function __construct(
        public RuleKind $kind,
        public string $url,
        public ?string $inForceName,
        public ?string $approvedOn,
        public ?string $registeredOn,
        public ?string $proposedForAssemblyOn,
        public ?string $copyUrl = null,
        /** Display-zone day of the last change to what members see of either version, `Y-m-d`; never sent with them */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array{kind: string, url: string, inForce: array{name: string, approvedOn: string|null, registeredOn: string|null, copyUrl: string|null}|null, proposal: array{assemblyOn: string|null}|null}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'url' => $this->url,
            'inForce' => $this->inForceName === null ? null : [
                'name' => $this->inForceName,
                'approvedOn' => $this->approvedOn,
                'registeredOn' => $this->registeredOn,
                'copyUrl' => $this->copyUrl,
            ],
            'proposal' => $this->proposedForAssemblyOn === null ? null : ['assemblyOn' => $this->proposedForAssemblyOn],
        ];
    }
}
