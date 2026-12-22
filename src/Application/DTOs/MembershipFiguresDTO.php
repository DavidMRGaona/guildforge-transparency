<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use App\Application\Association\Fees\DTOs\CurrentFeeDTO;
use App\Domain\Authorization\Enums\AssociationMemberCountSource;

/**
 * «Socios en cifras» as of a day: how many members there are, with where the figure comes from,
 * and the fees in force. A figure that could not be told is null, never a zero.
 */
final readonly class MembershipFiguresDTO
{
    /**
     * @param  string  $asOf  calendar day in the display zone, `Y-m-d`
     * @param  list<CurrentFeeDTO>  $fees
     */
    public function __construct(
        public string $asOf,
        public ?int $members,
        public ?AssociationMemberCountSource $source,
        public array $fees,
    ) {}

    /**
     * @return array{asOf: string, members: array{count: int, source: string}|null, fees: list<array{label: string, amountCents: int, currency: string, period: string, memberType: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'asOf' => $this->asOf,
            'members' => $this->members === null || ! $this->source instanceof AssociationMemberCountSource
                ? null
                : ['count' => $this->members, 'source' => $this->source->value],
            'fees' => array_map(static fn (CurrentFeeDTO $fee): array => [
                'label' => $fee->label,
                'amountCents' => $fee->amountCents,
                'currency' => $fee->currency,
                'period' => $fee->period->label(),
                'memberType' => $fee->memberType,
            ], $this->fees),
        ];
    }
}
