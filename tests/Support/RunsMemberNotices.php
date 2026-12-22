<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Authorization\Services\AssociationMembersAmongInterface;
use App\Domain\Authorization\Exceptions\AssociationMembersUnavailableException;
use App\Infrastructure\Authorization\Services\AssociationMembersAmong;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeInterface;
use Illuminate\Notifications\Notification as LaravelNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Transparency\Infrastructure\Notices\Jobs\DeliverMemberNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendAssemblyNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use PHPUnit\Framework\Assert;

/**
 * The notices to the members, with their queued jobs kept and run by hand: each one once, as a
 * worker would, and only when its time has come.
 */
trait RunsMemberNotices
{
    /** @var array<int, true> */
    private array $ranJobs = [];

    protected function keepNoticeJobs(string $now = '2027-02-01 10:00:00', bool $fakeNotifications = true): void
    {
        Carbon::setTestNow(Carbon::parse($now, 'UTC'));

        if ($fakeNotifications) {
            Notification::fake();
        }

        Queue::fake([SendPublicationNoticeJob::class, SendAssemblyNoticeJob::class, DeliverMemberNoticeJob::class]);
    }

    protected function after(int $minutes, int $seconds = 0): void
    {
        Carbon::setTestNow(Carbon::now()->addMinutes($minutes)->addSeconds($seconds));
        $this->runNoticeJobs();
    }

    protected function runNoticeJobs(): void
    {
        foreach ([SendPublicationNoticeJob::class, SendAssemblyNoticeJob::class] as $class) {
            foreach ($this->pending($class) as $job) {
                if ($job->delay instanceof DateTimeInterface && Carbon::instance($job->delay)->isFuture()) {
                    unset($this->ranJobs[spl_object_id($job)]);

                    continue;
                }

                $this->runJob($job);
            }
        }

        $this->runDeliveries();
    }

    protected function runDeliveries(): void
    {
        while (($jobs = $this->pending(DeliverMemberNoticeJob::class)) !== []) {
            foreach ($jobs as $job) {
                $this->runJob($job);
            }
        }
    }

    /** As a worker gets it: written to the queue and read back */
    protected function runJob(object $job): void
    {
        $copy = unserialize(serialize($job));
        $handle = [$copy, 'handle'];
        Assert::assertIsCallable($handle);
        app()->call($handle);
    }

    /**
     * The jobs of a class not taken before by these helpers; they count as taken from now on.
     *
     * @phpstan-impure
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return list<T>
     */
    protected function pending(string $class): array
    {
        $jobs = [];

        foreach (Queue::pushed($class) as $job) {
            if (! isset($this->ranJobs[spl_object_id($job)])) {
                $this->ranJobs[spl_object_id($job)] = true;
                $jobs[] = $job;
            }
        }

        return $jobs;
    }

    /**
     * The notices of a class an account got, each once however many channels it went through.
     *
     * @template T of LaravelNotification
     *
     * @param  class-string<T>  $class
     * @return list<T>
     */
    protected function noticesTo(UserModel $account, string $class): array
    {
        return array_values(Notification::sent($account, $class)->unique('id')->all());
    }

    protected function membersCannotBeRead(): void
    {
        $this->app->bind(AssociationMembersAmongInterface::class, static fn (): AssociationMembersAmongInterface => new class implements AssociationMembersAmongInterface
        {
            public function among(array $userIds): array
            {
                throw AssociationMembersUnavailableException::twoFactorUnreadable();
            }
        });
    }

    protected function membersCanBeReadAgain(): void
    {
        $this->app->bind(AssociationMembersAmongInterface::class, AssociationMembersAmong::class);
    }
}
