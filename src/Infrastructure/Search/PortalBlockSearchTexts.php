<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Services\TimezoneServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\Transparency\Application\DTOs\AssociationFactsDTO;
use Modules\Transparency\Application\DTOs\MembershipFiguresDTO;
use Modules\Transparency\Application\DTOs\PortalGrantDTO;
use Modules\Transparency\Application\DTOs\PortalGrantYearDTO;
use Modules\Transparency\Application\Services\AssociationFactsInterface;
use Modules\Transparency\Application\Services\MembershipFiguresInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Domain\Enums\LegalFact;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;

/**
 * What a block of the portal is found by in the site's search. Never the names of the board: they
 * are erased from the page when their time comes, and no copy may stay behind. Nor the number of
 * members, a fee or an amount: other modules change them and nobody tells the index.
 */
final readonly class PortalBlockSearchTexts
{
    private const string SEPARATOR = ' · ';

    public function __construct(
        private AssociationFactsInterface $association,
        private MembershipFiguresInterface $figures,
        private PublishedGrantsInterface $grants,
        private TimezoneServiceInterface $timezone,
    ) {}

    /** Null when the block has nothing to say; for the figures only hasSomethingToShow() can tell */
    public function of(PortalBlock $block): ?string
    {
        return match ($block) {
            PortalBlock::Association => $this->facts(),
            PortalBlock::Board => $this->positions(),
            PortalBlock::MemberCount, PortalBlock::Fees => $this->text($block->value),
            PortalBlock::Grants => $this->received(),
            default => null,
        };
    }

    /** Whether the page draws the block now */
    public function hasSomethingToShow(PortalBlock $block): bool
    {
        return match ($block) {
            PortalBlock::Association => $this->association->forMembers() instanceof AssociationFactsDTO,
            PortalBlock::Board => $this->boardInForce()->exists(),
            PortalBlock::MemberCount => $this->figures->today(memberCount: true, fees: false) instanceof MembershipFiguresDTO,
            PortalBlock::Fees => $this->figures->today(memberCount: false, fees: true) instanceof MembershipFiguresDTO,
            PortalBlock::Grants => $this->grants->publicYears() !== [],
            default => false,
        };
    }

    private function facts(): ?string
    {
        $facts = $this->association->forMembers();

        if (! $facts instanceof AssociationFactsDTO) {
            return null;
        }

        $purposes = array_map(
            static fn (array $line): string => implode('', array_column($line, 'text')),
            $facts->details->purposeLines(),
        );
        $told = [
            LegalFact::Name->label() => $facts->name,
            LegalFact::TaxId->label() => $facts->taxId,
            LegalFact::Registry->label() => $facts->registry,
            LegalFact::Address->label() => $facts->address,
            (string) __('transparency::messages.settings.fields.scope') => $facts->details->scope,
            (string) __('transparency::messages.settings.fields.purposes') => trim(implode(' ', $purposes)),
        ];
        $told = array_filter($told, static fn (?string $value): bool => $value !== null && $value !== '');

        return implode(self::SEPARATOR, array_map(
            static fn (string $label, string $value): string => $label.': '.$value,
            array_keys($told),
            array_values($told),
        ));
    }

    private function positions(): ?string
    {
        $positions = $this->boardInForce()->orderBy('sort')->orderBy('starts_on')->orderBy('id')->pluck('position')->all();

        return $positions === [] ? null : $this->text('board', ['positions' => implode(self::SEPARATOR, array_unique($positions))]);
    }

    private function received(): ?string
    {
        $years = array_map(
            static fn (PortalGrantYearDTO $year): string => $year->year.': '.implode(self::SEPARATOR, array_map(
                static fn (PortalGrantDTO $grant): string => $grant->grantor.', '.$grant->purpose,
                $year->grants,
            )),
            $this->grants->publicYears(),
        );

        return $years === [] ? null : implode(self::SEPARATOR, $years);
    }

    /**
     * @return Builder<BoardMemberModel>
     */
    private function boardInForce(): Builder
    {
        return BoardMemberModel::query()->inForceOn($this->timezone->today()->format('Y-m-d'));
    }

    /**
     * @param  array<string, string>  $values
     */
    private function text(string $key, array $values = []): string
    {
        return (string) __('transparency::messages.portal.search.texts.'.$key, $values);
    }
}
