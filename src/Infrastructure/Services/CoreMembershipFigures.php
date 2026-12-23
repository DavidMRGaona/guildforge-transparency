<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Association\Fees\DTOs\CurrentFeeDTO;
use App\Application\Association\Fees\Services\FeeScheduleInterface;
use App\Application\Authorization\DTOs\AssociationMemberCountDTO;
use App\Application\Authorization\Services\AssociationMemberCountInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Authorization\Exceptions\AssociationMemberCountUnavailableException;
use Modules\Transparency\Application\DTOs\MembershipFiguresDTO;
use Modules\Transparency\Application\Services\MembershipFiguresInterface;

final readonly class CoreMembershipFigures implements MembershipFiguresInterface
{
    public function __construct(
        private AssociationMemberCountInterface $members,
        private FeeScheduleInterface $feeSchedule,
        private TimezoneServiceInterface $timezone,
    ) {}

    public function today(bool $memberCount, bool $fees): ?MembershipFiguresDTO
    {
        $count = $memberCount ? $this->count() : null;
        $inForce = $fees ? $this->fees() : [];

        if (! $count instanceof AssociationMemberCountDTO && $inForce === []) {
            return null;
        }

        return new MembershipFiguresDTO(
            asOf: $this->timezone->today()->format('Y-m-d'),
            members: $count?->count,
            source: $count?->source,
            fees: $inForce,
        );
    }

    /**
     * Null when nobody can tell: the core already logs why, and a failure is never a zero.
     */
    private function count(): ?AssociationMemberCountDTO
    {
        try {
            $count = $this->members->current();
        } catch (AssociationMemberCountUnavailableException) {
            return null;
        }

        return $count->isCounted() ? $count : null;
    }

    /**
     * @return list<CurrentFeeDTO>
     */
    private function fees(): array
    {
        // Never throws: anything that went wrong is a result that was not read
        $schedule = $this->feeSchedule->currentFees();

        return $schedule->isRead() ? $schedule->fees : [];
    }
}
