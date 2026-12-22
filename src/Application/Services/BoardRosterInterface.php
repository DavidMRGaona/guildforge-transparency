<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Transparency\Application\DTOs\BoardEntryDTO;

interface BoardRosterInterface
{
    /**
     * The positions in force today (a calendar day in the display zone), in the order the board
     * wrote them. A linked account's profile is linked only when the core's profile card is shown
     * to this viewer; otherwise the entry carries the written name alone.
     *
     * @return list<BoardEntryDTO>
     */
    public function current(?Authenticatable $viewer): array;

    /**
     * The display-zone day (`Y-m-d`) the board last changed for the members: a position written,
     * corrected or started, and one that ended, from the day after its last one; null without any.
     */
    public function updatedOn(): ?string;
}
