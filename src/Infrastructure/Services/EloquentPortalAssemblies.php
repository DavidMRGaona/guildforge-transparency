<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Calendar\DTOs\CalendarEntryDTO;
use App\Application\Calendar\Services\AddToCalendarLinksFactoryInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Calendar\Enums\CalendarSourceColor;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\UpcomingAssemblyDTO;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Domain\AssemblyRules;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

final readonly class EloquentPortalAssemblies implements PortalAssembliesInterface
{
    /** Calendar entries of the module: never registered as a source of the public calendar */
    public const string SOURCE_TYPE = 'transparency.assembly';

    public function __construct(
        private TimezoneServiceInterface $timezone,
        private AddToCalendarLinksFactoryInterface $calendarLinks,
    ) {}

    public function next(): ?UpcomingAssemblyDTO
    {
        [$startOfToday] = $this->timezone->displayDayRange($this->timezone->today());

        $assembly = AssemblyModel::query()
            ->with('noticeDocument')
            ->where('status', AssemblyStatus::Called->value)
            ->heldFrom($startOfToday)
            ->orderBy('held_at')
            ->orderBy('id')
            ->first();

        if (! $assembly instanceof AssemblyModel) {
            return null;
        }

        return new UpcomingAssemblyDTO(
            id: $assembly->id,
            kind: $assembly->kind->value,
            title: $assembly->kind->title(),
            startsAt: (string) $this->timezone->iso($assembly->held_at),
            place: $assembly->place,
            onlineUrl: $assembly->online_url,
            agenda: AssemblyRules::agenda($assembly->agenda),
            notice: $this->notice($assembly->noticeDocument),
            calendarLinks: [
                ...$this->calendarLinks->for($this->entry($assembly))->toArray(),
                // The members' own file: the core's would ask the public calendar, which never has it
                'ics' => route('transparency.assemblies.calendar', ['assembly' => $assembly->id], absolute: false),
            ],
        );
    }

    public function calendarEntry(string $id): ?CalendarEntryDTO
    {
        // PostgreSQL refuses a malformed uuid instead of finding nothing
        if (! Str::isUuid($id)) {
            return null;
        }

        $assembly = AssemblyModel::query()
            ->whereKey(strtolower($id))
            ->where('status', AssemblyStatus::Called->value)
            ->first();

        return $assembly instanceof AssemblyModel ? $this->entry($assembly) : null;
    }

    /**
     * Linked only while it is published, through the site's own download route
     *
     * @return array{title: string, url: string}|null
     */
    private function notice(?TransparencyDocumentModel $document): ?array
    {
        if (! $document instanceof TransparencyDocumentModel || $document->status !== DocumentStatus::Published) {
            return null;
        }

        return [
            'title' => $document->title,
            'url' => route('transparency.documents.download', ['document' => $document->id], absolute: false),
        ];
    }

    /**
     * The assembly as personal calendars get it: named by its kind, located at its place (its link
     * when it is online only) and described by its agenda. The page it points to is the portal.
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
                'location' => $assembly->place ?? $assembly->online_url,
                'description' => $this->description($assembly),
            ],
        );
    }

    /**
     * Plain text written as the core's exporter reads a description (HTML it turns into text):
     * escaped, so what the board wrote reaches the calendar exactly as written.
     */
    private function description(AssemblyModel $assembly): string
    {
        $lines = [(string) __('transparency::messages.assemblies.calendar.agenda')];

        foreach (AssemblyRules::agenda($assembly->agenda) as $index => $item) {
            $lines[] = ($index + 1).'. '.$item;
        }

        if ($assembly->place !== null && $assembly->online_url !== null) {
            $lines[] = '';
            $lines[] = (string) __('transparency::messages.assemblies.calendar.online', ['url' => $assembly->online_url]);
        }

        return e(implode("\n", $lines));
    }
}
