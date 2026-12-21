<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Queries;

use Modules\Transparency\Application\DTOs\PortalGrantDTO;
use Modules\Transparency\Application\DTOs\PortalGrantYearDTO;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Infrastructure\Services\UpdateDay;

final readonly class EloquentPublishedGrants implements PublishedGrantsInterface
{
    public function __construct(private UpdateDay $updateDay) {}

    public function years(): array
    {
        $grants = GrantModel::query()
            ->with('resolution')
            ->orderByDesc('year')
            ->orderByDesc('awarded_cents')
            ->orderBy('grantor')
            ->orderBy('id')
            ->get();

        $years = [];

        foreach ($grants->groupBy('year') as $year => $ofYear) {
            $received = $ofYear->whereNotNull('received_cents');

            $years[] = new PortalGrantYearDTO(
                year: (int) $year,
                awardedCents: (int) $ofYear->sum('awarded_cents'),
                receivedCents: $received->isEmpty() ? null : (int) $received->sum('received_cents'),
                grants: array_values($ofYear->map($this->toPortal(...))->all()),
            );
        }

        return $years;
    }

    private function toPortal(GrantModel $grant): PortalGrantDTO
    {
        // A draft resolution is never linked: the download route would answer 404 anyway
        $resolution = $grant->resolution;
        $published = $resolution !== null && $resolution->status === DocumentStatus::Published;

        return new PortalGrantDTO(
            id: $grant->id,
            grantor: $grant->grantor,
            purpose: $grant->purpose,
            awardedCents: $grant->awarded_cents,
            receivedCents: $grant->received_cents,
            resolutionUrl: $published ? route('transparency.documents.download', ['document' => $resolution->id], absolute: false) : null,
            updatedOn: $this->updateDay->of($grant->visible_changed_at, $published ? $resolution->visible_changed_at : null),
        );
    }
}
