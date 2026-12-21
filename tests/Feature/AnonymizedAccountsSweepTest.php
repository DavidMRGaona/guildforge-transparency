<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\Events\UserAnonymized;
use App\Infrastructure\Mail\Preferences\MailSubjectMuteService;
use App\Infrastructure\Persistence\Eloquent\Models\SiteNotificationModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserMailDigestItemModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserMailSubjectMuteModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Infrastructure\Console\SweepAnonymizedAccountsCommand;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\TransparencyServiceProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An account anonymized while the module was off never reached its listeners: the sweep does later
 * what they would have done, and only for anonymized accounts.
 */
final class AnonymizedAccountsSweepTest extends ModuleTestCase
{
    use CreatesBoardMembers;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        // The module is enabled after the console application was built: in production the enabled
        // module's provider boots first and registers it
        Artisan::registerCommand($this->app->make(SweepAnonymizedAccountsCommand::class));
    }

    public function test_the_sweep_does_what_the_listeners_missed(): void
    {
        $account = UserModel::factory()->create();
        $other = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $untouched = $this->boardMember('Tesorería', 'Berto Escrito', ['user_id' => $other->id]);
        $gone = $this->request($account);
        $kept = $this->request($other);

        // The module was off: nobody heard the event
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($account->id);
        $this->assertSame($account->id, BoardMemberModel::query()->findOrFail($entry->id)->user_id);

        $this->sweep();

        $entry = BoardMemberModel::query()->findOrFail($entry->id);
        $this->assertNull($entry->user_id);
        $this->assertSame('Ana Escrita', $entry->display_name);
        $this->assertSame('Presidencia', $entry->position);
        $this->assertSame($other->id, BoardMemberModel::query()->findOrFail($untouched->id)->user_id);
        $this->assertNull(DocumentRequestModel::query()->find($gone->id));
        $this->assertNotNull(DocumentRequestModel::query()->find($kept->id));
    }

    public function test_running_it_twice_changes_nothing(): void
    {
        $account = UserModel::factory()->create();
        $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $this->request($account);
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($account->id);

        $this->sweep();
        $this->sweep();

        $this->assertSame(1, BoardMemberModel::query()->whereNull('user_id')->count());
        $this->assertSame(0, DocumentRequestModel::query()->count());
    }

    public function test_an_account_only_deactivated_is_not_touched(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $request = $this->request($account);
        $account->delete();

        $this->sweep();

        $this->assertSame($account->id, BoardMemberModel::query()->findOrFail($entry->id)->user_id);
        $this->assertNotNull(DocumentRequestModel::query()->find($request->id));
    }

    public function test_a_request_closed_by_an_anonymized_account_loses_the_closer(): void
    {
        $member = UserModel::factory()->create();
        $manager = UserModel::factory()->create();
        $request = $this->request($member);
        $request->update(['closed_by' => $manager->id, 'status' => RequestStatus::Pending]);
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($manager->id);

        $this->sweep();

        $this->assertNull(DocumentRequestModel::query()->findOrFail($request->id)->closed_by);
    }

    public function test_the_sweep_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'transparency:sweep-anonymized'));

        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertNotNull($event);
        $this->assertSame('0 3 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(
            app(TimezoneServiceInterface::class)->displayTimezone()->getName(),
            is_string($event->timezone) ? $event->timezone : $event->timezone?->getName(),
        );
    }

    public function test_the_notices_mutes_and_digest_lines_of_the_deleted_requests_are_forgotten(): void
    {
        $account = UserModel::factory()->create();
        $other = UserModel::factory()->create();
        $recipient = UserModel::factory()->create();
        $gone = $this->request($account);
        $kept = $this->request($other);
        $this->leaveTracesOf($gone, $recipient);
        $this->leaveTracesOf($kept, $recipient);
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($account->id);

        $this->sweep();

        $this->assertTracesOf($gone, 0);
        $this->assertTracesOf($kept, 1);
    }

    public function test_a_failure_forgetting_keeps_the_request_for_the_next_run(): void
    {
        $account = UserModel::factory()->create();
        $recipient = UserModel::factory()->create();
        $request = $this->request($account);
        $this->leaveTracesOf($request, $recipient);
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($account->id);

        $failing = $this->createStub(MailSubjectMuteServiceInterface::class);
        $failing->method('forgetSubject')->willThrowException(new \RuntimeException('down'));
        $this->app->instance(MailSubjectMuteServiceInterface::class, $failing);
        $this->assertSame(1, Artisan::call('transparency:sweep-anonymized'));

        $this->assertNotNull(DocumentRequestModel::query()->find($request->id));

        $this->restoreMutes();
        $this->sweep();

        $this->assertNull(DocumentRequestModel::query()->find($request->id));
        $this->assertTracesOf($request, 0);
    }

    public function test_the_listener_failing_does_not_stop_anonymizing_and_the_sweep_catches_up(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $request = $this->request($account);

        // Whatever fails inside the listener must never reach the person anonymizing
        $failing = $this->createStub(MailSubjectMuteServiceInterface::class);
        $failing->method('forgetSubject')->willThrowException(new \RuntimeException('down'));
        $this->app->instance(MailSubjectMuteServiceInterface::class, $failing);

        app(UserServiceInterface::class)->anonymize($account->id);

        $this->assertNotNull(DocumentRequestModel::query()->find($request->id));
        $this->assertNotNull(UserModel::query()->withTrashed()->findOrFail($account->id)->anonymized_at);

        $this->restoreMutes();
        $this->sweep();

        $this->assertNull(DocumentRequestModel::query()->find($request->id));
        $this->assertNull(BoardMemberModel::query()->findOrFail($entry->id)->user_id);
    }

    public function test_an_account_deactivated_before_it_was_anonymized_is_swept(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $request = $this->request($account);
        $account->delete();
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($account->id);

        $this->sweep();

        $this->assertNull(BoardMemberModel::query()->findOrFail($entry->id)->user_id);
        $this->assertNull(DocumentRequestModel::query()->find($request->id));
    }

    public function test_disabling_anonymizing_and_enabling_the_module_again_ends_in_the_sweep(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $request = $this->request($account);

        $this->disableModule('transparency');
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($account->id);
        $this->enableModule('transparency');

        // Enabling ran no hook: the old data is still there until the sweep
        $this->assertSame($account->id, BoardMemberModel::query()->findOrFail($entry->id)->user_id);

        $this->sweep();

        $this->assertNull(BoardMemberModel::query()->findOrFail($entry->id)->user_id);
        $this->assertSame('Ana Escrita', BoardMemberModel::query()->findOrFail($entry->id)->display_name);
        $this->assertNull(DocumentRequestModel::query()->find($request->id));
    }

    public function test_deleting_the_account_for_good_forgets_the_traces_of_its_requests(): void
    {
        $account = UserModel::factory()->create();
        $other = UserModel::factory()->create();
        $recipient = UserModel::factory()->create();
        $gone = $this->request($account);
        $kept = $this->request($other);
        $this->leaveTracesOf($gone, $recipient);
        $this->leaveTracesOf($kept, $recipient);

        $account->forceDelete();

        $this->assertNull(DocumentRequestModel::query()->find($gone->id));
        $this->assertTracesOf($gone, 0);
        $this->assertTracesOf($kept, 1);
    }

    private function restoreMutes(): void
    {
        $this->app->forgetInstance(MailSubjectMuteServiceInterface::class);
        $this->app->bind(MailSubjectMuteServiceInterface::class, MailSubjectMuteService::class);
    }

    private function leaveTracesOf(DocumentRequestModel $request, UserModel $recipient): void
    {
        SiteNotificationModel::query()->create([
            'user_id' => $recipient->id,
            'category' => TransparencyServiceProvider::MAIL_REQUESTS,
            'title' => 'Solicitud',
            'url' => '/admin',
            'icon' => 'bell',
            'group_key' => 'request-'.$request->id,
            'count' => 1,
            'subject_type' => TransparencyServiceProvider::SUBJECT_REQUEST,
            'subject_id' => (string) $request->id,
            'notified_at' => now(),
            'sort_key' => 1,
        ]);
        UserMailSubjectMuteModel::query()->create([
            'user_id' => $recipient->id,
            'subject_type' => TransparencyServiceProvider::SUBJECT_REQUEST,
            'subject_id' => (string) $request->id,
            'label' => 'Solicitud',
        ]);
        UserMailDigestItemModel::query()->create([
            'user_id' => $recipient->id,
            'category' => TransparencyServiceProvider::MAIL_REQUESTS,
            'line' => 'Solicitud',
            'subject_type' => TransparencyServiceProvider::SUBJECT_REQUEST,
            'subject_id' => (string) $request->id,
        ]);
    }

    private function assertTracesOf(DocumentRequestModel $request, int $expected): void
    {
        $id = (string) $request->id;

        $this->assertSame($expected, SiteNotificationModel::query()->where('subject_id', $id)->count());
        $this->assertSame($expected, UserMailSubjectMuteModel::query()->where('subject_id', $id)->count());
        $this->assertSame($expected, UserMailDigestItemModel::query()->where('subject_id', $id)->count());
    }

    private function sweep(): void
    {
        $this->assertSame(0, Artisan::call('transparency:sweep-anonymized'));
    }

    private function request(UserModel $member): DocumentRequestModel
    {
        return DocumentRequestModel::query()->create([
            'user_id' => $member->id,
            'document' => 'Cuentas',
            'purpose' => 'Verlo',
            'status' => RequestStatus::Pending,
        ]);
    }
}
