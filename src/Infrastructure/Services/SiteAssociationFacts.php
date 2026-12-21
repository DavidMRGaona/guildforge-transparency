<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use Modules\Transparency\Domain\LatestDay;
use App\Application\Services\SettingsServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\SettingModel;
use Modules\Transparency\Application\DTOs\AssociationFactsDTO;
use Modules\Transparency\Application\DTOs\LegalFactDTO;
use Modules\Transparency\Application\Services\AssociationFactsInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\LegalFact;
use Modules\Transparency\Domain\ValueObjects\OneLineText;

final readonly class SiteAssociationFacts implements AssociationFactsInterface
{
    /** As long as the core's longest field («Domicilio social», «Registro») */
    private const int MAX_LENGTH = 500;

    public function __construct(
        private SettingsServiceInterface $site,
        private PortalSettingsInterface $portal,
        private UpdateDay $updateDay,
    ) {}

    public function forMembers(): ?AssociationFactsDTO
    {
        $shown = [];

        foreach ($this->legalFacts() as $legal) {
            if ($legal->shown() !== null) {
                $shown[$legal->fact->value] = $legal;
            }
        }

        $details = $this->portal->association();

        if ($shown === [] && $details->isEmpty()) {
            return null;
        }

        return new AssociationFactsDTO(
            name: ($shown[LegalFact::Name->value] ?? null)?->value,
            taxId: ($shown[LegalFact::TaxId->value] ?? null)?->value,
            registry: ($shown[LegalFact::Registry->value] ?? null)?->value,
            address: ($shown[LegalFact::Address->value] ?? null)?->value,
            details: $details,
            updatedOn: LatestDay::of(
                $details->isEmpty() ? null : $this->updateDay->of($this->portal->associationChangedAt()),
                $this->legalFactsChangedOn(array_values($shown)),
            ),
        );
    }

    public function legalFacts(): array
    {
        return array_map(function (LegalFact $fact): LegalFactDTO {
            $value = $this->site->get($fact->settingKey());

            return new LegalFactDTO($fact, OneLineText::clean(is_string($value) ? $value : null, self::MAX_LENGTH));
        }, LegalFact::cases());
    }

    /**
     * The settings service gives values without their dates, so the rows of the facts shown are read
     *
     * @param  list<LegalFactDTO>  $shown
     */
    private function legalFactsChangedOn(array $shown): ?string
    {
        if ($shown === []) {
            return null;
        }

        $rows = SettingModel::query()
            ->whereIn('key', array_map(static fn (LegalFactDTO $legal): string => $legal->fact->settingKey(), $shown))
            ->get(['id', 'key', 'updated_at']);

        return $this->updateDay->of(...array_values($rows->map(static fn (SettingModel $row) => $row->updated_at)->all()));
    }
}
