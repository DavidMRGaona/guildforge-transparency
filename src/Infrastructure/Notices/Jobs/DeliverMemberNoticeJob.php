<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Transparency\Infrastructure\Notices\MemberNoticeDelivery;
use Modules\Transparency\Notifications\MemberNotification;

/**
 * Takes a notice to its next batch of accounts and queues the following one.
 */
final class DeliverMemberNoticeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use RetriesNotice;

    public function __construct(
        public readonly string $noticeId,
        public readonly MemberNotification $notification,
    ) {}

    public function handle(MemberNoticeDelivery $delivery): void
    {
        $delivery->deliverNextBatch($this->noticeId, $this->notification);
    }
}
