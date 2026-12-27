<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Calendar\DTOs\CalendarEntryDTO;
use App\Application\Calendar\Services\AddToCalendarLinksFactoryInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Calendar\Enums\CalendarSourceColor;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\HeldAssembliesDTO;
use Modules\Transparency\Application\DTOs\HeldAssemblyDTO;
use Modules\Transparency\Application\DTOs\PortalMinutesDTO;
use Modules\Transparency\Application\DTOs\UpcomingAssemblyDTO;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Support\SecondCallText;
use Modules\Transparency\Domain\AssemblyRules;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

final readonly class EloquentPortalAssemblies implements PortalAssembliesInterface
{
    /** Calendar entries of the module: never registered as a source of the public calendar */
    public const string SOURCE_TYPE = 'transparency.assembly';

    public function __construct(
        private TimezoneServiceInterface $timezone,
        private AddToCalendarLinksFactoryInterface $calendarLinks,
        private UpdateDay $updateDay,
        private SecondCallText $secondCall,
    ) {}

    public function stillToComeFrom(): DateTimeImmutable
    {
        [$startOfToday] = $this->timezone->displayDayRange($this->timezone->today());

        return $this->timezone->toStorage($startOfToday);
    }

    public function nextDay(): array
    {
        return array_values($this->ofNextDay()->load('noticeDocument')->map($this->toPortal(...))->all());
    }

    public function nextDayIds(): array
    {
        return array_values($this->ofNextDay()->map(static fn (AssemblyModel $assembly): string => $assembly->id)->all());
    }

    public function held(): ?HeldAssembliesDTO
    {
        $assemblies = AssemblyModel::query()
            ->where('status', AssemblyStatus::Held->value)
            // Drafts are not even read, so nothing here can tell that there is one
            ->with(['noticeDocument', 'minutes' => static fn (HasMany $minutes): HasMany => $minutes
                ->where('status', DocumentStatus::Published->value)
                // The minutes and then what was added to them later
                ->orderBy('document_date')
                ->orderBy('created_at')
                ->orderBy('title')])
            ->orderByDesc('held_at')
            ->orderByDesc('id')
            ->get()
            ->map($this->toHeld(...))
            ->all();

        $latest = array_shift($assemblies);

        return $latest instanceof HeldAssemblyDTO ? new HeldAssembliesDTO($latest, array_values($assemblies)) : null;
    }

    public function calendarEntry(string $id): ?CalendarEntryDTO
    {
        // PostgreSQL refuses a malformed uuid instead of finding nothing
        if (! Str::isUuid($id)) {
            return null;
        }

        $assembly = $this->called()->whereKey(strtolower($id))->first();

        return $assembly instanceof AssemblyModel ? $this->entry($assembly) : null;
    }

    /**
     * @return Collection<int, AssemblyModel>
     */
    private function ofNextDay(): Collection
    {
        $from = $this->stillToComeFrom();
        $assemblies = $this->called()->stillToCome($from)->orderBy('held_at')->orderBy('id')->get();

        // Of one whose first call was on a day gone by, the second is the one to come
        $next = $assemblies->map(static fn (AssemblyModel $assembly): Carbon => $assembly->held_at->gte($from)
            ? $assembly->held_at
            : ($assembly->second_call_at ?? $assembly->held_at))->min();

        if (! $next instanceof Carbon) {
            return new Collection;
        }

        // Every one called by the end of that display day: those of the day, and any still waiting for
        // its second call
        [, $end] = $this->timezone->displayDayRange($this->timezone->toDisplay($next));

        return $assemblies->filter(static fn (AssemblyModel $assembly): bool => $assembly->held_at->lt($end));
    }

    /**
     * @return Builder<AssemblyModel>
     */
    private function called(): Builder
    {
        return AssemblyModel::query()->where('status', AssemblyStatus::Called->value);
    }

    private function toPortal(AssemblyModel $assembly): UpcomingAssemblyDTO
    {
        $notice = $this->notice($assembly->noticeDocument);

        return new UpcomingAssemblyDTO(
            id: $assembly->id,
            kind: $assembly->kind->value,
            title: $assembly->kind->title(),
            startsAt: (string) $this->timezone->iso($assembly->held_at),
            secondCallAt: $this->timezone->iso($assembly->second_call_at),
            place: AssemblyRules::place($assembly->place),
            onlineUrl: AssemblyRules::onlineUrl($assembly->online_url),
            agenda: AssemblyRules::agenda($assembly->agenda),
            notice: $notice,
            calendarLinks: [
                ...$this->calendarLinks->for($this->entry($assembly))->toArray(),
                // The members' own file: the core's would ask the public calendar, which never has it
                'ics' => route('transparency.assemblies.calendar', ['assembly' => $assembly->id], absolute: false),
            ],
            updatedOn: $this->updateDay->of($assembly->visible_changed_at, $notice === null ? null : $assembly->noticeDocument?->visible_changed_at),
        );
    }

    private function toHeld(AssemblyModel $assembly): HeldAssemblyDTO
    {
        $notice = $this->notice($assembly->noticeDocument);
        $minutes = $assembly->minutes;
        $online = AssemblyRules::onlineUrl($assembly->online_url) !== null ? (string) __('transparency::messages.assemblies.online') : null;

        return new HeldAssemblyDTO(
            id: $assembly->id,
            kind: $assembly->kind->value,
            title: $assembly->kind->title(),
            heldAt: (string) $this->timezone->iso($assembly->held_at),
            year: (int) $this->timezone->toDisplay($assembly->held_at)->format('Y'),
            place: AssemblyRules::place($assembly->place) ?? $online,
            agenda: AssemblyRules::agenda($assembly->agenda),
            notice: $notice,
            minutes: array_values($minutes->map($this->toMinutes(...))->all()),
            updatedOn: $this->updateDay->of(
                $assembly->visible_changed_at,
                $notice === null ? null : $assembly->noticeDocument?->visible_changed_at,
                ...$minutes->map(static fn (TransparencyDocumentModel $document): ?Carbon => $document->visible_changed_at)->all(),
            ),
        );
    }

    private function toMinutes(TransparencyDocumentModel $document): PortalMinutesDTO
    {
        return new PortalMinutesDTO(
            id: $document->id,
            title: $document->title,
            kind: $document->file_kind->label(),
            bytes: $document->file_bytes,
            url: route('transparency.documents.download', ['document' => $document->id], absolute: false),
            approval: $document->approvalForMembers(),
        );
    }

    /**
     * Linked only while it is published, through the site's own download route
     *
     * @return array{title: string, url: string}|null
     */
    private function notice(?TransparencyDocumentModel $document): ?array
    {
        // Still a notice and published: a document changed to another kind since is not offered as one
        if (! $document instanceof TransparencyDocumentModel
            || $document->status !== DocumentStatus::Published
            || $document->type !== DocumentType::Notices->value) {
            return null;
        }

        return [
            'title' => $document->title,
            'url' => route('transparency.documents.download', ['document' => $document->id], absolute: false),
        ];
    }

    /**
     * The assembly as personal calendars get it: named by its kind, located at its place (its link
     * when it is online only) and described by its second call, if it has one, and its agenda. It starts
     * at the first call. The page it points to is the portal.
     */
    private function entry(AssemblyModel $assembly): CalendarEntryDTO
    {
        return new CalendarEntryDTO(
            id: $assembly->id,
            sourceType: self::SOURCE_TYPE,
            sourceLabel: (string) __('transparency::messages.title'),
            color: CalendarSourceColor::Info,
            title: $assembly->kind->title(),
            start: $assembly->held_at->toDateTimeImmutable(),
            end: null,
            url: route('transparency.index', absolute: false),
            details: [
                'location' => AssemblyRules::place($assembly->place) ?? AssemblyRules::onlineUrl($assembly->online_url),
                'description' => $this->description($assembly),
            ],
            sequence: $assembly->schedule_sequence,
            lastModified: $assembly->updated_at?->toDateTimeImmutable(),
        );
    }

    /**
     * Plain text written as the core's exporter reads a description (HTML it turns into text):
     * escaped, so what the board wrote reaches the calendar exactly as written.
     */
    private function description(AssemblyModel $assembly): string
    {
        $lines = [];

        // First, so the links that keep only the start of a long description never lose it
        if ($assembly->second_call_at instanceof Carbon) {
            $lines[] = (string) __('transparency::messages.assemblies.calendar.second_call', [
                'when' => $this->secondCall->write($assembly->second_call_at, $assembly->held_at),
            ]);
            $lines[] = '';
        }

        $lines[] = (string) __('transparency::messages.assemblies.calendar.agenda');

        foreach (AssemblyRules::agenda($assembly->agenda) as $index => $item) {
            $lines[] = ($index + 1).'. '.$item;
        }

        $place = AssemblyRules::place($assembly->place);
        $link = AssemblyRules::onlineUrl($assembly->online_url);

        if ($place !== null && $link !== null) {
            $lines[] = '';
            $lines[] = (string) __('transparency::messages.assemblies.calendar.online', ['url' => $link]);
        }

        return e(implode("\n", $lines));
    }
}
