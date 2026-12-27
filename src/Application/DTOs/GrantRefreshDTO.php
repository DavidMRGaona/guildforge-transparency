<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use App\Application\Association\Grants\Enums\ReceivedGrantsOutcome;

/**
 * How reading the amounts again went. Without a Read outcome nothing was changed.
 */
final readonly class GrantRefreshDTO
{
    /**
     * @param  int  $changed  grants with other amounts than before, or that left the portal or came back to it
     */
    public function __construct(
        public ReceivedGrantsOutcome $outcome,
        public int $changed = 0,
    ) {}
}
