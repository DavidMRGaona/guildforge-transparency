<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use DateTimeInterface;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendAssemblyNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use Throwable;

/**
 * Queues the job of a wait once its save commits. The save stands whatever happens to the queue:
 * a job that could not be queued is logged, and the next publication carries what it left behind.
 */
final readonly class NoticeQueue
{
    public function __construct(private Dispatcher $jobs) {}

    public function afterCommit(SendAssemblyNoticeJob|SendPublicationNoticeJob $job, DateTimeInterface $dueAt): void
    {
        DB::afterCommit(function () use ($job, $dueAt): void {
            try {
                $this->jobs->dispatch($job->delay($dueAt));
            } catch (Throwable $exception) {
                Log::warning('Transparency notice could not be queued', ['job' => $job::class, 'exception' => $exception::class]);
            }
        });
    }
}
