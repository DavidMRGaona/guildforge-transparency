<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\ValueObjects\AssociationDetails;

/**
 * «Datos de la asociación» as the portal shows them; a fact nobody wrote is null (no lines for the
 * purposes) and is not drawn.
 */
final readonly class AssociationFactsDTO
{
    public function __construct(
        public ?string $name,
        public ?string $taxId,
        public ?string $registry,
        public ?string $address,
        public AssociationDetails $details,
        /** Display-zone day of the last change to a fact shown, `Y-m-d`; never sent with the facts */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array{name: string|null, taxId: string|null, registry: string|null, address: string|null, foundedOn: string|null, scope: string|null, purposes: list<list<array{text: string, href: string|null}>>, boardPay: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'taxId' => $this->taxId,
            'registry' => $this->registry,
            'address' => $this->address,
            'foundedOn' => $this->details->foundedOn,
            'scope' => $this->details->scope === '' ? null : $this->details->scope,
            'purposes' => $this->details->purposes === '' ? [] : $this->details->purposeLines(),
            'boardPay' => $this->details->boardPay?->value,
        ];
    }
}
