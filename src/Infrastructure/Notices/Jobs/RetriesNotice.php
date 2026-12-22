<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Jobs;

/**
 * How the jobs of the notices are tried again when the members or the settings cannot be read. Past
 * these tries, some six minutes, NoticeRecovery takes the notice up: it leaves them time to end
 * (NoticeLimits).
 */
trait RetriesNotice
{
    public int $tries = 3;

    /** @var list<int> seconds */
    public array $backoff = [60, 300];
}
