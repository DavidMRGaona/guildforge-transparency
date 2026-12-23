<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Enums\RuleVersionStatus;

/**
 * A published version of the rules, as the portal names it in its version selector. Dates are
 * calendar days, `Y-m-d`; `copyUrl` opens the PDF of its certified copy, when it has one. Without id
 * for whoever is not a member: it holds the instant the version was written.
 */
final readonly class RuleVersionSummaryDTO
{
    public function __construct(
        public ?string $id,
        public string $name,
        public RuleVersionStatus $status,
        public ?string $assemblyOn,
        public ?string $approvedOn,
        public ?string $registeredOn,
        public ?string $repealedOn,
        public ?string $copyUrl = null,
    ) {}

    /**
     * @return array{id: string|null, name: string, status: string, assemblyOn: string|null, approvedOn: string|null, registeredOn: string|null, repealedOn: string|null, copyUrl: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status->value,
            'assemblyOn' => $this->assemblyOn,
            'approvedOn' => $this->approvedOn,
            'registeredOn' => $this->registeredOn,
            'repealedOn' => $this->repealedOn,
            'copyUrl' => $this->copyUrl,
        ];
    }
}
