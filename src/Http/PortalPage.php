<?php

declare(strict_types=1);

namespace Modules\Transparency\Http;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Modules\Transparency\Application\DTOs\AssociationFactsDTO;
use Modules\Transparency\Application\DTOs\BoardEntryDTO;
use Modules\Transparency\Application\DTOs\HeldAssembliesDTO;
use Modules\Transparency\Application\DTOs\MembershipFiguresDTO;
use Modules\Transparency\Application\DTOs\OwnAgendaProposalDTO;
use Modules\Transparency\Application\DTOs\OwnDocumentRequestDTO;
use Modules\Transparency\Application\DTOs\OwnListPageDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentGroupDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentsSummaryDTO;
use Modules\Transparency\Application\DTOs\PortalGrantYearDTO;
use Modules\Transparency\Application\DTOs\RuleBookSummaryDTO;
use Modules\Transparency\Application\DTOs\UpcomingAssemblyDTO;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Application\Services\AssociationFactsInterface;
use Modules\Transparency\Application\Services\BoardRosterInterface;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Application\Services\MembershipFiguresInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\LatestDay;
use Modules\Transparency\Domain\ProposalRules;
use Modules\Transparency\Domain\ValueObjects\RequestText;

/**
 * The blocks of `/transparencia` as the page gets them. A block hidden in the settings is neither
 * worked out nor sent; the rules always are, and the proposals for the agenda have a switch of
 * their own. `updates` holds, by block, the day of the last change
 * to what this member sees in it; the figures have none, since they are today's.
 */
final readonly class PortalPage
{
    private const string RULES = 'rules';

    private const string PROPOSALS = 'proposals';

    public function __construct(
        private PortalSettingsInterface $settings,
        private RuleBookReaderInterface $rules,
        private PortalAssembliesInterface $assemblies,
        private AssociationFactsInterface $association,
        private BoardRosterInterface $board,
        private MembershipFiguresInterface $figures,
        private PublishedGrantsInterface $grants,
        private PublishedDocumentsInterface $documents,
        private DocumentRequestServiceInterface $requests,
        private AgendaProposalServiceInterface $proposals,
        private TimezoneServiceInterface $timezone,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Request $request): array
    {
        $member = $request->user();
        $props = [];
        $updates = [];

        $summaries = $this->rules->summaries();
        $blocks = [
            self::RULES => $this->rules($summaries),
            ...$this->shownBlocks($request, $member),
            self::PROPOSALS => $this->proposals($request, $summaries),
        ];

        foreach ($blocks as $name => [$ofBlock, $updatedOn]) {
            $props = [...$props, ...$ofBlock];

            if ($updatedOn !== null) {
                $updates[$name] = $updatedOn;
            }
        }

        return [...$props, 'updates' => $updates];
    }

    /**
     * A page of one list alone, without working out anything else of the portal.
     *
     * @return array<string, array{items: list<array<string, mixed>>, page: int, pages: int}>
     */
    public function listProps(Request $request, OwnList $list): array
    {
        return [$list->value => $this->own($request, $list)->toArray()];
    }

    /**
     * What the signed-in member sent, never anybody else's: the account never comes from the request
     *
     * @return ($list is OwnList::Requests ? OwnListPageDTO<OwnDocumentRequestDTO> : OwnListPageDTO<OwnAgendaProposalDTO>)
     */
    private function own(Request $request, OwnList $list): OwnListPageDTO
    {
        $member = (string) $request->user()?->getAuthIdentifier();

        return match ($list) {
            OwnList::Requests => $this->requests->ownRequests($member, $list->page($request)),
            OwnList::Proposals => $this->proposals->ownProposals($member, $list->page($request)),
        };
    }

    /**
     * @return array<string, array{array<string, mixed>, string|null}> props and day of the last change, by block
     */
    private function shownBlocks(Request $request, ?Authenticatable $member): array
    {
        $blocks = [];

        foreach (PortalBlock::cases() as $block) {
            $blocks[$block->value] = match (true) {
                $block === PortalBlock::Requests => $this->requests($request, $this->settings->shows($block)),
                ! $this->settings->shows($block) => [[], null],
                $block === PortalBlock::Introduction => $this->introduction(),
                $block === PortalBlock::Assembly => $this->assemblies(),
                $block === PortalBlock::HeldAssemblies => $this->heldAssemblies(),
                $block === PortalBlock::Association => $this->association(),
                $block === PortalBlock::Board => $this->board($member),
                $block === PortalBlock::Figures => $this->figures(),
                $block === PortalBlock::Grants => $this->grants(),
                $block === PortalBlock::Documents => $this->documents(),
            };
        }

        return $blocks;
    }

    /**
     * @param  list<RuleBookSummaryDTO>  $summaries
     * @return array{array<string, mixed>, string|null}
     */
    private function rules(array $summaries): array
    {
        return [
            [
                'rules' => array_map(static fn (RuleBookSummaryDTO $summary): array => $summary->toArray(), $summaries),
                'rulesSearchUrl' => route('transparency.rules.search', absolute: false),
            ],
            LatestDay::of(...array_map(static fn (RuleBookSummaryDTO $summary): ?string => $summary->updatedOn, $summaries)),
        ];
    }

    /**
     * @return array{array<string, mixed>, string|null}
     */
    private function introduction(): array
    {
        $introduction = $this->settings->introduction();
        $changedAt = $introduction->isEmpty() ? null : $this->settings->introductionChangedAt();

        return [
            // Cut on the server into lines of text and links
            ['introduction' => $introduction->lines()],
            $changedAt instanceof DateTimeImmutable ? $this->timezone->toDisplay($changedAt)->format('Y-m-d') : null,
        ];
    }

    /**
     * «Próxima asamblea»: those of the next day with one still called, or none
     *
     * @return array{array<string, mixed>, string|null}
     */
    private function assemblies(): array
    {
        $next = $this->assemblies->nextDay();

        return [
            ['assemblies' => array_map(static fn (UpcomingAssemblyDTO $assembly): array => $assembly->toArray(), $next)],
            LatestDay::of(...array_map(static fn (UpcomingAssemblyDTO $assembly): ?string => $assembly->updatedOn, $next)),
        ];
    }

    /**
     * «Asambleas celebradas», with their published minutes; without any there is no block
     *
     * @return array{array<string, mixed>, string|null}
     */
    private function heldAssemblies(): array
    {
        $held = $this->assemblies->held();

        return $held instanceof HeldAssembliesDTO ? [['heldAssemblies' => $held->toArray()], $held->updatedOn()] : [[], null];
    }

    /**
     * @return array{array<string, mixed>, string|null}
     */
    private function association(): array
    {
        $facts = $this->association->forMembers();

        return $facts instanceof AssociationFactsDTO ? [['association' => $facts->toArray()], $facts->updatedOn] : [[], null];
    }

    /**
     * @return array{array<string, mixed>, string|null}
     */
    private function board(?Authenticatable $member): array
    {
        $entries = $this->board->current($member);

        return [
            ['board' => array_map(static fn (BoardEntryDTO $entry): array => $entry->toArray(), $entries)],
            // With nobody in force the block is not drawn
            $entries === [] ? null : $this->board->updatedOn(),
        ];
    }

    /**
     * @return array{array<string, mixed>, null}
     */
    private function figures(): array
    {
        $figures = $this->figures->today();

        return [$figures instanceof MembershipFiguresDTO ? ['figures' => $figures->toArray()] : [], null];
    }

    /**
     * @return array{array<string, mixed>, string|null}
     */
    private function grants(): array
    {
        $years = $this->grants->years();

        return [
            ['grants' => array_map(static fn (PortalGrantYearDTO $year): array => $year->toArray(), $years)],
            LatestDay::of(...array_map(static fn (PortalGrantYearDTO $year): ?string => $year->updatedOn(), $years)),
        ];
    }

    /**
     * «Documentos»: every one while they are few, or the latest ones and how many there are of each type
     *
     * @return array{array<string, mixed>, string|null}
     */
    private function documents(): array
    {
        $documents = $this->documents->overview();

        return [
            $documents->summary instanceof PortalDocumentsSummaryDTO
                ? ['documentsSummary' => $documents->summary->toArray(), 'documentsUrl' => route('transparency.documents.index', absolute: false)]
                : ['documents' => array_map(static fn (PortalDocumentGroupDTO $group): array => $group->toArray(), $documents->groups)],
            $documents->updatedOn,
        ];
    }

    /**
     * «Preguntar a la junta»: only the signed-in member's own requests, never anybody else's. Hidden,
     * nothing new can be asked, but a member who already asked still reads the board's answers.
     *
     * @return array{array<string, mixed>, string|null}
     */
    private function requests(Request $request, bool $taken): array
    {
        $own = $this->own($request, OwnList::Requests);

        if (! $taken && $own->isEmpty()) {
            return [[], null];
        }

        return [
            [
                OwnList::Requests->value => $own->toArray(),
                ...($taken ? [
                    'requestUrl' => route('transparency.requests.store', absolute: false),
                    'requestLimits' => [
                        'document' => RequestText::DOCUMENT_MAX_LENGTH,
                        'purpose' => RequestText::PURPOSE_MAX_LENGTH,
                    ],
                ] : []),
            ],
            $own->updatedOn,
        ];
    }

    /**
     * «Proponer un punto para el orden del día»: only the signed-in member's own, never anybody
     * else's. Not taken, nothing new can be sent, but whoever already proposed still reads the
     * board's answers.
     *
     * @param  list<RuleBookSummaryDTO>  $summaries
     * @return array{array<string, mixed>, string|null}
     */
    private function proposals(Request $request, array $summaries): array
    {
        $taken = $this->settings->takesAgendaProposals();
        $own = $this->own($request, OwnList::Proposals);

        if (! $taken && $own->isEmpty()) {
            return [[], null];
        }

        return [
            [
                OwnList::Proposals->value => $own->toArray(),
                ...($taken ? [
                    'proposalUrl' => route('transparency.proposals.store', absolute: false),
                    'proposalLimits' => [
                        'point' => ProposalRules::POINT_MAX_LENGTH,
                        'reason' => ProposalRules::REASON_MAX_LENGTH,
                    ],
                    'proposalAssembly' => $this->proposals->nextAssembly()?->toArray(),
                    'statutesUrl' => $this->statutesInForce($summaries),
                ] : []),
            ],
            $own->updatedOn,
        ];
    }

    /**
     * The page of the statutes, only with a version in force to read
     *
     * @param  list<RuleBookSummaryDTO>  $summaries
     */
    private function statutesInForce(array $summaries): ?string
    {
        foreach ($summaries as $summary) {
            if ($summary->kind === RuleKind::Statutes && $summary->inForceName !== null) {
                return $summary->url;
            }
        }

        return null;
    }
}
