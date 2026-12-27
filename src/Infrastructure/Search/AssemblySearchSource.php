<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Search\Contracts\ChecksSearchHits;
use App\Application\Search\Contracts\IndexedSearchSourceInterface;
use App\Application\Search\DTOs\SearchDocumentDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Search\Enums\SearchAudience;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Domain\AssemblyRules;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

/**
 * The assemblies the portal shows: the called ones still to come and the held ones, each for whoever
 * reads its block. Cancelled ones, and those past that nobody marked as held, are not even stored.
 * Each opens the portal at its card.
 *
 * Every hit is checked again when read, for whoever is searching and as the portal is now: of the
 * called ones only those of the next day with one are shown there, which also changes by itself as
 * days go by. The link to attend online never leaves the page: a document only says that there is
 * one when there is no place.
 */
final readonly class AssemblySearchSource implements ChecksSearchHits, IndexedSearchSourceInterface
{
    public const string TYPE = 'transparency.assemblies';

    /** AssemblyCard.vue gives it to the heading of each one */
    private const string ANCHOR = '#transparency-assembly-';

    private const string SEPARATOR = ' · ';

    public function __construct(
        private PortalAccessInterface $access,
        private PortalAssembliesInterface $assemblies,
        private TimezoneServiceInterface $timezone,
        private BlockSearchAudience $audience,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return (string) __('transparency::messages.assemblies.search.label');
    }

    public function itemLabel(): string
    {
        return (string) __('transparency::messages.assemblies.search.item');
    }

    public function pastLabel(): string
    {
        return AssemblyStatus::Held->label();
    }

    public function document(string $id): ?SearchDocumentDTO
    {
        // PostgreSQL refuses a malformed uuid instead of finding nothing
        $assembly = Str::isUuid($id) ? $this->searchable()->whereKey(strtolower($id))->first() : null;

        return $assembly instanceof AssemblyModel ? $this->toDocument($assembly) : null;
    }

    public function documents(): iterable
    {
        foreach ($this->searchable()->orderBy('id')->get() as $assembly) {
            $document = $this->toDocument($assembly);

            if ($document instanceof SearchDocumentDTO) {
                yield $document;
            }
        }
    }

    public function visibleSearchHits(array $ids, ?object $user): array
    {
        $reader = $this->access->readerOf($user);
        $asked = array_values(array_filter($ids, Str::isUuid(...)));
        $shown = [];

        if ($asked !== [] && $this->access->reads($reader, PortalBlock::Assembly)) {
            $shown = $this->assemblies->nextDayIds();
        }

        if ($asked !== [] && $this->access->reads($reader, PortalBlock::HeldAssemblies)) {
            $shown = [...$shown, ...AssemblyModel::query()->where('status', AssemblyStatus::Held->value)->whereKey($asked)->pluck('id')->all()];
        }

        return array_values(array_filter($ids, static fn (string $id): bool => in_array(strtolower($id), $shown, true)));
    }

    /**
     * @return Builder<AssemblyModel>
     */
    private function searchable(): Builder
    {
        $from = $this->assemblies->stillToComeFrom();

        return AssemblyModel::query()->where(static fn (Builder $shown): Builder => $shown
            ->where('status', AssemblyStatus::Held->value)
            ->orWhere(static fn (Builder $called): Builder => $called->where('status', AssemblyStatus::Called->value)->stillToCome($from)));
    }

    private function toDocument(AssemblyModel $assembly): ?SearchDocumentDTO
    {
        $held = $assembly->status === AssemblyStatus::Held;
        $audience = $this->audience->of($held ? PortalBlock::HeldAssemblies : PortalBlock::Assembly);

        if (! $audience instanceof SearchAudience) {
            return null;
        }

        $day = CarbonImmutable::instance($this->timezone->toDisplay($assembly->held_at))->settings(['locale' => app()->getLocale()]);

        return new SearchDocumentDTO(
            id: $assembly->id,
            title: (string) __('transparency::messages.assemblies.record_title', [
                'title' => $assembly->kind->title(),
                // With its year: most share the title, and a result shows its day without it
                'date' => $day->isoFormat('LL'),
            ]),
            body: $this->body($assembly, $held),
            url: route('transparency.index', absolute: false).self::ANCHOR.$assembly->id,
            // With its year next to the word, as people ask for one: in the title they are far apart
            keywords: (string) __('transparency::messages.assemblies.search.'.($held ? 'keywords_held' : 'keywords_called'), ['year' => $day->year]),
            meta: AssemblyRules::place($assembly->place)
                ?? (AssemblyRules::onlineUrl($assembly->online_url) !== null ? (string) __('transparency::messages.assemblies.online') : null),
            startsAt: $assembly->held_at->toDateTimeImmutable(),
            endsAt: $held ? null : $this->endOfItsLastDay($assembly),
            finished: $held,
            audience: $audience,
        );
    }

    /** Written to be read: the search shows the part of it with the words looked for */
    private function body(AssemblyModel $assembly, bool $held): string
    {
        $items = array_map(static fn (string $item): string => rtrim($item, '. '), AssemblyRules::agenda($assembly->agenda));
        $what = (string) __('transparency::messages.assemblies.search.'.($held ? 'held' : 'called'));

        return $items === [] ? $what : $what.' '.__('transparency::messages.assemblies.search.agenda', ['items' => implode(self::SEPARATOR, $items)]);
    }

    /** The portal shows a called one until the day of its last call ends: it is not over before */
    private function endOfItsLastDay(AssemblyModel $assembly): DateTimeImmutable
    {
        [, $end] = $this->timezone->displayDayRange($this->timezone->toDisplay($assembly->second_call_at ?? $assembly->held_at));

        return $this->timezone->toStorage($end);
    }
}
