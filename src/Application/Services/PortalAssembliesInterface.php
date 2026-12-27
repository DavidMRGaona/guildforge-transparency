<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use App\Application\Calendar\DTOs\CalendarEntryDTO;
use DateTimeImmutable;
use Modules\Transparency\Application\DTOs\HeldAssembliesDTO;
use Modules\Transparency\Application\DTOs\UpcomingAssemblyDTO;

/**
 * Assemblies as members read them: the called ones still to come and those marked as held, never a
 * cancelled one nor one past that nobody has marked. Who may read is decided before asking
 * (EnsureAssociationMember). Nothing of this reaches the public calendar: the entries are built for
 * the «Añadir al calendario» links and the members' own calendar file only.
 */
interface PortalAssembliesInterface
{
    /**
     * Where «still to come» starts, as a storage-zone instant: the start of today in the display
     * zone, so an assembly already started stays until the day of its last call ends. The panel's
     * filter uses it too.
     */
    public function stillToComeFrom(): DateTimeImmutable;

    /**
     * The called assemblies of the first day (in the display zone) that has a call still to come, in
     * the order they are held: usually one, sometimes an ordinary and an extraordinary one right
     * after it. One whose first call has gone by goes with them until the day of its second one ends.
     * Empty when there is none.
     *
     * @return list<UpcomingAssemblyDTO>
     */
    public function nextDay(): array;

    /**
     * The ids of those same assemblies, for whoever only needs to know which ones are shown.
     *
     * @return list<string>
     */
    public function nextDayIds(): array;

    /**
     * The assemblies marked as held, newest first, with their published notice and minutes; null
     * when there is none.
     */
    public function held(): ?HeldAssembliesDTO;

    /**
     * The called assembly with that id as a calendar entry; null when there is none, it is held or
     * cancelled, or the id is malformed, all alike.
     */
    public function calendarEntry(string $id): ?CalendarEntryDTO;
}
