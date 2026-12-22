<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * The next assembly as the portal shows it: the instant in the display zone (ISO 8601 with its
 * offset), its second call the same way when it has one, where it is held, its agenda, its notice only when that document is published (the
 * site's own download route) and links to add it to a calendar.
 */
final readonly class UpcomingAssemblyDTO
{
    /**
     * @param  list<string>  $agenda
     * @param  array{title: string, url: string}|null  $notice
     * @param  array{google: string, outlook: string, ics: string}  $calendarLinks
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $title,
        public string $startsAt,
        public ?string $secondCallAt,
        public ?string $place,
        public ?string $onlineUrl,
        public array $agenda,
        public ?array $notice,
        public array $calendarLinks,
        /** Display-zone day of the last change to what members see of it, `Y-m-d`; never sent with it */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array{id: string, kind: string, title: string, startsAt: string, secondCallAt: string|null, place: string|null, onlineUrl: string|null, agenda: list<string>, notice: array{title: string, url: string}|null, calendarLinks: array{google: string, outlook: string, ics: string}}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'title' => $this->title,
            'startsAt' => $this->startsAt,
            'secondCallAt' => $this->secondCallAt,
            'place' => $this->place,
            'onlineUrl' => $this->onlineUrl,
            'agenda' => $this->agenda,
            'notice' => $this->notice,
            'calendarLinks' => $this->calendarLinks,
        ];
    }
}
