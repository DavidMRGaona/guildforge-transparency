<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use App\Application\Calendar\DTOs\CalendarEntryDTO;
use Modules\Transparency\Application\DTOs\UpcomingAssemblyDTO;

/**
 * Assemblies as members read them: only called ones. Who may read is decided before asking
 * (EnsureAssociationMember). Nothing of this reaches the public calendar: the entries are built for
 * the «Añadir al calendario» links and the members' own calendar file only.
 */
interface PortalAssembliesInterface
{
    /**
     * The earliest called assembly held from the start of today (a day of the display zone) on,
     * so one already started stays in the portal until the day ends; null when there is none.
     */
    public function next(): ?UpcomingAssemblyDTO;

    /**
     * The called assembly with that id as a calendar entry; null when there is none, it is held or
     * cancelled, or the id is malformed, all alike.
     */
    public function calendarEntry(string $id): ?CalendarEntryDTO;
}
