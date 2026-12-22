<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Transparency\Infrastructure\Notices\AssemblyNoticeDelivery;

/**
 * Sends the notice about an assembly once its wait is over. Every edit queues one; only the job of
 * the last finds its own wait, the rest do nothing.
 */
final class SendAssemblyNoticeJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use RetriesNotice;

    public function __construct(
        public readonly string $assemblyId,
        public readonly string $waitId,
    ) {}

    public function handle(AssemblyNoticeDelivery $delivery): void
    {
        $delivery->deliver($this->assemblyId, $this->waitId);
    }
}
