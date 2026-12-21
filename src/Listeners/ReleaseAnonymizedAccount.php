<?php

declare(strict_types=1);

namespace Modules\Transparency\Listeners;

use App\Domain\Events\UserAnonymized;
use Modules\Transparency\Infrastructure\Services\AnonymizedAccountsSweep;

/**
 * An anonymized account leaves the board's record (the link goes, the written name and the position
 * stay) and keeps no requests for documentation. Not queued: it happens when the account is
 * anonymized. Permanent deletion needs no listener: the foreign key sets the link to null. If the
 * module was off, or this failed, `transparency:sweep-anonymized` does the same later.
 */
final readonly class ReleaseAnonymizedAccount
{
    public function __construct(private AnonymizedAccountsSweep $sweep) {}

    public function handle(UserAnonymized $event): void
    {
        // Never throws: it runs after the commit, and a failure would cut the other listeners
        $this->sweep->forAccountQuietly($event->userId);
    }
}
