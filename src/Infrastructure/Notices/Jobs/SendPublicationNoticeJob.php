<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Transparency\Infrastructure\Notices\PublicationNoticeDelivery;

/**
 * Sends what was published once its wait is over. Every publication queues one; only the job of the
 * last finds the wait due at its own time, the rest do nothing.
 */
final class SendPublicationNoticeJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use RetriesNotice;

    /**
     * @param  string  $dueAt  ISO 8601 instant the wait ended at when this job was queued
     */
    public function __construct(public readonly string $dueAt) {}

    public function handle(PublicationNoticeDelivery $delivery): void
    {
        $delivery->deliver($this->dueAt);
    }
}
