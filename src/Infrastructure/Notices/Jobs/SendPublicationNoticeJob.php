<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Transparency\Infrastructure\Notices\PublicationNoticeDelivery;

/**
 * Sends what was published once its wait is over. Every publication queues one; only the job of the
 * last finds its own wait, the rest do nothing.
 */
final class SendPublicationNoticeJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use RetriesNotice;

    public function __construct(public readonly string $waitId) {}

    public function handle(PublicationNoticeDelivery $delivery): void
    {
        $delivery->deliver($this->waitId);
    }
}
