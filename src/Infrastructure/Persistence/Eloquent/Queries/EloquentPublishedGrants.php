<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Queries;

use Closure;
use Illuminate\Database\Eloquent\Builder;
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
        return $this->byYear(GrantModel::query()->with('resolution'), $this->toPortal(...));
    }

    public function publicYears(): array
    {
        return $this->byYear(GrantModel::query(), static fn (GrantModel $grant): PortalGrantDTO => new PortalGrantDTO(
            id: null,
            grantor: $grant->grantor,
            purpose: $grant->purpose,
            awardedCents: $grant->awarded_cents,
            receivedCents: $grant->received_cents,
            resolutionUrl: null,
            returnedCents: self::returned($grant),
            amountsAsOf: $grant->amountsAsOf(),
            receivedApart: self::receivedApart($grant),
        ));
    }

    /**
     * @param  Builder<GrantModel>  $query
     * @param  Closure(GrantModel): PortalGrantDTO  $toPortal
     * @return list<PortalGrantYearDTO>
     */
    private function byYear(Builder $query, Closure $toPortal): array
    {
        $grants = $query
            // Not awarded any more, says the treasury it follows: kept in the panel, for the board to decide
            ->whereNull('source_withdrawn_at')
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
                grants: array_values($ofYear->map($toPortal)->all()),
            );
        }

        return $years;
    }

    private static function receivedApart(GrantModel $grant): bool
    {
        return $grant->received_by_hand && $grant->received_cents !== null && $grant->amountsAsOf() !== null;
    }

    private static function returned(GrantModel $grant): ?int
    {
        return $grant->returned_cents > 0 ? $grant->returned_cents : null;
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
            returnedCents: self::returned($grant),
            amountsAsOf: $grant->amountsAsOf(),
            receivedApart: self::receivedApart($grant),
            updatedOn: $this->updateDay->of($grant->visible_changed_at, $published ? $resolution->visible_changed_at : null),
        );
    }
}
