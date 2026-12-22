<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeInterface;
use Illuminate\Console\Scheduling\Event as SchedulingEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Transparency\Application\Services\PublicationNoticesInterface;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Console\ResumeNoticesCommand;
use Modules\Transparency\Infrastructure\Notices\Jobs\DeliverMemberNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendAssemblyNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Models\AssemblyNoticeModel;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeWaitModel;
use Modules\Transparency\Notifications\AssemblyNotification;
use Modules\Transparency\Notifications\PublicationsNotification;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\RunsMemberNotices;
use Modules\Transparency\Tests\Support\StoresDatesInAZone;
use Tests\Support\Modules\ModuleTestCase;

/**
 * `transparency:resume-notices`: what a lost job left behind goes out all the same, once, until it is
 * too old to be worth it; and the waits on the night the clocks go back.
 */
final class NoticeRecoveryTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;
    use RunsMemberNotices;
    use StoresDatesInAZone;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        // The module is enabled once the console exists, so its commands are not registered yet
        Artisan::registerCommand($this->app->make(ResumeNoticesCommand::class));
        $this->keepNoticeJobs();
        $this->member = $this->member();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_waits_whose_job_was_lost_are_sent_once(): void
    {
        $this->publish();
        $this->assembly();
        $this->loseJobs();

        $this->resumeAfter(19);
        Notification::assertNothingSent();

        $this->resumeAfter(1);
        $this->resumeAfter(20);
        $this->assertCount(1, $this->noticesTo($this->member, PublicationsNotification::class));
        $this->assertCount(1, $this->noticesTo($this->member, AssemblyNotification::class));
    }

    public function test_it_runs_every_five_minutes(): void
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            static fn (SchedulingEvent $event): bool => str_contains((string) $event->command, 'transparency:resume-notices'),
        ));

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events[0]->expression);
    }

    public function test_a_job_still_alive_finds_its_wait_already_taken(): void
    {
        $this->publish();
        [$late] = $this->pending(SendPublicationNoticeJob::class);
        $this->resumeAfter(20);

        $this->runJob($late);
        $this->runDeliveries();

        $this->assertCount(1, $this->noticesTo($this->member, PublicationsNotification::class));
    }

    public function test_a_delivery_that_stopped_is_queued_again_from_what_it_kept(): void
    {
        $this->publish();
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        $this->runJob($this->pending(SendPublicationNoticeJob::class)[0]);
        $this->loseJobs();

        $this->resume();
        $this->assertSame([], $this->pending(DeliverMemberNoticeJob::class), 'Not stopped yet');

        Carbon::setTestNow(Carbon::now()->addMinutes(15));
        $this->resume();
        $this->resume();
        $jobs = $this->pending(DeliverMemberNoticeJob::class);
        $this->assertCount(1, $jobs, 'Queued once, however often the command runs');
        $this->runJob($jobs[0]);

        $this->assertCount(1, $this->noticesTo($this->member, PublicationsNotification::class));
    }

    public function test_after_two_days_publications_are_given_up_and_publishing_them_again_tells(): void
    {
        $id = $this->publish();
        $this->loseJobs();

        $this->resumeAfter(48 * 60 + 11);
        Notification::assertNothingSent();
        $this->assertDatabaseCount('transparency_announcements', 0);

        app(PublicationNoticesInterface::class)->published(new Publication(AnnouncedThing::Document, $id));
        $this->after(10);
        $this->assertCount(1, $this->noticesTo($this->member, PublicationsNotification::class));
    }

    public function test_after_two_days_a_delivery_and_the_account_it_got_to_are_dropped(): void
    {
        DB::table('transparency_notice_deliveries')->insert([
            'id' => (string) Str::uuid7(), 'kind' => 'publications', 'content' => '{"publications":[]}',
            'delivered_through' => $this->member->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->resumeAfter(48 * 60);

        $this->assertDatabaseCount('transparency_notice_deliveries', 0);
        Notification::assertNothingSent();
    }

    public function test_an_assembly_is_told_however_late_until_it_starts(): void
    {
        $this->assembly();
        $this->assembly(['held_at' => '2027-02-03 18:00:00']);
        $this->loseJobs();

        // 11 February: the first is still to come, the second is past
        $this->resumeAfter(10 * 24 * 60);

        $this->assertCount(1, $this->noticesTo($this->member, AssemblyNotification::class));
        $this->assertSame(0, AssemblyNoticeModel::query()->whereNotNull('wait_id')->count());
    }

    public function test_a_deleted_assembly_is_forgotten_on_its_date(): void
    {
        $assembly = $this->assembly();
        $this->after(10);
        app(MailSubjectMuteServiceInterface::class)->mute($this->member, new MailSubjectDTO(AssemblyNotification::SUBJECT, $assembly->id, 'Asamblea'));
        $assembly->delete();
        $this->after(10);

        $this->resumeAfter(60);
        $this->assertDatabaseCount('transparency_assembly_notices', 1);
        $this->assertDatabaseHas('user_mail_subject_mutes', ['subject_id' => $assembly->id]);

        Carbon::setTestNow(Carbon::parse('2027-03-01 18:00:00', 'UTC'));
        $this->resumeAfter(0);
        $this->assertDatabaseCount('transparency_assembly_notices', 0);
        $this->assertDatabaseMissing('user_mail_subject_mutes', ['subject_id' => $assembly->id]);
    }

    public function test_a_deleted_assembly_with_a_second_call_is_forgotten_when_that_one_starts(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $this->after(10);
        $assembly->delete();
        $this->after(10);

        foreach (['2027-03-01 18:00:00' => 1, '2027-03-02 17:59:00' => 1, '2027-03-02 18:00:00' => 0] as $now => $rows) {
            Carbon::setTestNow(Carbon::parse($now, 'UTC'));
            $this->resume();
            $this->assertSame($rows, AssemblyNoticeModel::query()->count(), $now);
        }
    }

    public function test_a_wait_that_ends_in_the_repeated_hour_is_sent_with_dates_kept_in_madrid(): void
    {
        $this->storeDatesIn('Europe/Madrid');
        // 01:55; it ends at the first 02:05, which is read back as the second one, after the clocks went back
        Carbon::setTestNow(Carbon::parse('2027-10-30 23:55:00', 'UTC')->setTimezone('Europe/Madrid'));
        $this->publish();
        $this->assembly(['held_at' => '2027-12-01 18:00:00']);
        $delay = Queue::pushed(SendPublicationNoticeJob::class)->sole()->delay;
        $this->assertInstanceOf(DateTimeInterface::class, $delay);
        $this->assertSame(3600, NoticeWaitModel::query()->sole()->due_at?->getTimestamp() - $delay->getTimestamp(), 'Read back an hour later');

        $this->after(10);

        $this->assertCount(1, $this->noticesTo($this->member, PublicationsNotification::class));
        $this->assertCount(1, $this->noticesTo($this->member, AssemblyNotification::class));
    }

    private function publish(): string
    {
        $document = $this->document();
        app(PublicationNoticesInterface::class)->published(new Publication(AnnouncedThing::Document, $document->id));

        return $document->id;
    }

    /** Every job queued so far never runs */
    private function loseJobs(): void
    {
        foreach ([SendPublicationNoticeJob::class, SendAssemblyNoticeJob::class, DeliverMemberNoticeJob::class] as $class) {
            $this->pending($class);
        }
    }

    private function resume(): void
    {
        $this->assertSame(0, Artisan::call('transparency:resume-notices'));
    }

    private function resumeAfter(int $minutes): void
    {
        Carbon::setTestNow(Carbon::now()->addMinutes($minutes));
        $this->resume();
        $this->runDeliveries();
    }
}
