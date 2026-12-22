<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Jobs;

/**
 * How the jobs of the notices, and each delivery to an account, are tried again: for about two hours, since nothing is sent while
 * the members or the settings cannot be read.
 */
trait RetriesNotice
{
    public int $tries = 6;

    /** @var list<int> seconds */
    public array $backoff = [60, 300, 900, 1800, 3600];
}
