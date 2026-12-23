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
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\PortalReader;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\LatestDay;
use Modules\Transparency\Domain\ProposalRules;
use Modules\Transparency\Domain\ValueObjects\RequestText;

/**
 * The blocks of `/transparencia` as the page gets them. A block the person does not read
 * (PortalAccessInterface) is neither worked out nor sent. Whoever is not a member gets instead, in
 * `membersOnly`, the names of what the board keeps for members, taken from the settings alone: never
 * whether there is anything in it. The proposals for the agenda have a switch of their own.
 * `updates` holds, by block, the day of the last change to what the person sees in it; the figures
 * have none, since they are today's, and what is public of the rules and the grants neither, since
 * theirs also moves with what only members read.
 */
final readonly class PortalPage
{
    private const string RULES = 'rules';

    private const string PROPOSALS = 'proposals';

    /** The two figures of «Socios en cifras», each with its audience, are drawn as one block */
    private const string FIGURES = 'figures';

    /** A block that sends nothing: no props and no day */
    private const array NOTHING = [[], null];

    public function __construct(
        private PortalSettingsInterface $settings,
        private PortalAccessInterface $access,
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
    public function props(Request $request, PortalReader $reader): array
    {
        $props = [];
        $updates = [];

        foreach ($this->blocks($request, $reader) as $name => [$ofBlock, $updatedOn]) {
            $props = [...$props, ...$ofBlock];

            if ($updatedOn !== null) {
                $updates[$name] = $updatedOn;
            }
        }

        return [
            ...$props,
            'updates' => $updates,
            ...($reader->isMember() ? [] : ['membersOnly' => $this->membersOnly($reader)]),
        ];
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
    private function blocks(Request $request, PortalReader $reader): array
    {
        $reads = fn (PortalBlock $block): bool => $this->access->reads($reader, $block);
        $summaries = $this->summaries($reader);

        return [
            self::RULES => $this->rules($summaries),
            PortalBlock::Introduction->value => $reads(PortalBlock::Introduction) ? $this->introduction() : self::NOTHING,
            PortalBlock::Assembly->value => $reads(PortalBlock::Assembly) ? $this->assemblies() : self::NOTHING,
            PortalBlock::HeldAssemblies->value => $reads(PortalBlock::HeldAssemblies) ? $this->heldAssemblies() : self::NOTHING,
            PortalBlock::Association->value => $reads(PortalBlock::Association) ? $this->association() : self::NOTHING,
            // An account with its email to verify looks as nobody, also at the profiles linked
            PortalBlock::Board->value => $reads(PortalBlock::Board) ? $this->board($reader === PortalReader::Unverified ? null : $request->user()) : self::NOTHING,
            self::FIGURES => $this->figures($reads(PortalBlock::MemberCount), $reads(PortalBlock::Fees)),
            PortalBlock::Grants->value => $reads(PortalBlock::Grants) ? $this->grants($reader) : self::NOTHING,
            PortalBlock::Documents->value => $reads(PortalBlock::Documents) ? $this->documents() : self::NOTHING,
            // What a member sent stays theirs to read with the block hidden
            PortalBlock::Requests->value => $reader->isMember() ? $this->requests($request, $reads(PortalBlock::Requests)) : self::NOTHING,
            self::PROPOSALS => $reader->isMember() ? $this->proposals($request, $summaries) : self::NOTHING,
        ];
    }

    /**
     * «Solo para socios»: what members have besides, by name and in the page's order, and how this
     * person gets in. The introduction is left out: it greets, it is not something to come in for.
     *
     * @return array{parts: list<string>, reader: string, url: string|null}
     */
    private function membersOnly(PortalReader $reader): array
    {
        $parts = array_filter(
            PortalBlock::cases(),
            fn (PortalBlock $block): bool => $block !== PortalBlock::Introduction && $this->settings->audienceOf($block) === PortalAudience::Members,
        );

        return [
            'parts' => [...array_column($parts, 'value'), ...($this->settings->takesAgendaProposals() ? [self::PROPOSALS] : [])],
            'reader' => $reader->value,
            'url' => match ($reader) {
                PortalReader::Visitor => route('transparency.sign-in', absolute: false),
                PortalReader::Unverified => route('verification.notice', absolute: false),
                default => null,
            },
        ];
    }

    /**
     * @return list<RuleBookSummaryDTO>
     */
    private function summaries(PortalReader $reader): array
    {
        if ($reader->isMember()) {
            return $this->rules->summaries();
        }

        $public = array_filter(RuleKind::cases(), fn (RuleKind $kind): bool => $this->access->reads($reader, PortalBlock::ofRules($kind)));

        return $public === [] ? [] : $this->rules->publicSummaries(...$public);
    }

    /**
     * @param  list<RuleBookSummaryDTO>  $summaries
     * @return array{array<string, mixed>, string|null}
     */
    private function rules(array $summaries): array
    {
        if ($summaries === []) {
            return self::NOTHING;
        }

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
    private function board(?Authenticatable $viewer): array
    {
        $entries = $this->board->current($viewer);

        return [
            ['board' => array_map(static fn (BoardEntryDTO $entry): array => $entry->toArray(), $entries)],
            // With nobody in force the block is not drawn
            $entries === [] ? null : $this->board->updatedOn(),
        ];
    }

    /**
     * @return array{array<string, mixed>, null}
     */
    private function figures(bool $memberCount, bool $fees): array
    {
        $figures = $memberCount || $fees ? $this->figures->today($memberCount, $fees) : null;

        return [$figures instanceof MembershipFiguresDTO ? ['figures' => $figures->toArray()] : [], null];
    }

    /**
     * @return array{array<string, mixed>, string|null}
     */
    private function grants(PortalReader $reader): array
    {
        $years = $reader->isMember() ? $this->grants->years() : $this->grants->publicYears();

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
