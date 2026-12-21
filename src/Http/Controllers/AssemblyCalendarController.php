<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Application\Calendar\DTOs\CalendarEntryDTO;
use App\Application\Calendar\Services\ICalendarWriterInterface;
use App\Application\Services\TimezoneServiceInterface;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;

/**
 * `/transparencia/asambleas/{assembly}/calendario.ics`, for association members only
 * (EnsureAssociationMember runs first): a called assembly as an iCalendar file, written by the
 * core's writer. Anything else (held, cancelled, unknown, malformed id) answers the same 404, and
 * the file is never kept by a cache.
 */
final class AssemblyCalendarController extends Controller
{
    public function __invoke(
        string $assembly,
        PortalAssembliesInterface $assemblies,
        ICalendarWriterInterface $writer,
        TimezoneServiceInterface $timezone,
    ): Response {
        $entry = $assemblies->calendarEntry($assembly);

        if (! $entry instanceof CalendarEntryDTO) {
            abort(404);
        }

        $name = Str::slug((string) __('transparency::messages.assemblies.calendar.file')).'-'.$timezone->format($entry->start, 'Y-m-d');

        return response($writer->write([$entry]), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename='.$name.'.ics',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
