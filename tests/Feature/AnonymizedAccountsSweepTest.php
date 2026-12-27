<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\PersonalData\Exceptions\PersonalDataErasureFailedException;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Infrastructure\Mail\Preferences\MailSubjectMuteService;
use App\Infrastructure\Persistence\Eloquent\Models\SiteNotificationModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserMailDigestItemModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserMailSubjectMuteModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Infrastructure\Console\SweepAnonymizedAccountsCommand;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\TransparencyServiceProvider;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

/**
 * An account anonymized while the module was off never reached its personal data sources: the sweep
 * runs them later, only for anonymized accounts. It also erases the names of the board whose period
 * is over.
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

    public function test_the_sweep_erases_what_the_module_missed_while_it_was_off(): void
    {
        $account = UserModel::factory()->create();
        $other = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $untouched = $this->boardMember('Tesorería', 'Berto Escrito', ['user_id' => $other->id]);
        $gone = $this->request($account);
        $kept = $this->request($other);
        $this->anonymizedWhileOff($account);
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
        $this->anonymizedWhileOff($account);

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
        $this->anonymizedWhileOff($manager);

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
        $this->anonymizedWhileOff($account);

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
        $this->anonymizedWhileOff($account);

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

    public function test_a_failure_stops_anonymizing_and_nothing_is_lost(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $request = $this->request($account);

        $failing = $this->createStub(MailSubjectMuteServiceInterface::class);
        $failing->method('forgetSubject')->willThrowException(new \RuntimeException('down'));
        $this->app->instance(MailSubjectMuteServiceInterface::class, $failing);

        try {
            app(UserServiceInterface::class)->anonymize($account->id);
            $this->fail('An erasure is never half done.');
        } catch (PersonalDataErasureFailedException $exception) {
            $this->assertContains('transparency.document-requests', $exception->failedSources);
        }

        $this->assertNull($account->refresh()->anonymized_at);
        $this->assertNotNull(DocumentRequestModel::query()->find($request->id));
        $this->assertSame($account->id, $entry->refresh()->user_id);
    }

    public function test_one_account_that_fails_does_not_stop_the_others(): void
    {
        $failingAccount = UserModel::factory()->create();
        $account = UserModel::factory()->create();
        $request = $this->request($failingAccount);
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $this->anonymizedWhileOff($failingAccount);
        $this->anonymizedWhileOff($account);
        $failing = $this->createStub(MailSubjectMuteServiceInterface::class);
        $failing->method('forgetSubject')->willThrowException(new \RuntimeException('down'));
        $this->app->instance(MailSubjectMuteServiceInterface::class, $failing);

        $this->assertSame(1, Artisan::call('transparency:sweep-anonymized'));

        $this->assertNotNull(DocumentRequestModel::query()->find($request->id));
        $this->assertNull($entry->refresh()->user_id);
        $this->assertTrue($entry->name_erasure_pending);
    }

    public function test_a_kept_name_goes_when_its_period_is_over_and_the_position_and_dates_stay(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $entry = $this->erasedPosition(['ends_on' => '2024-02-29']);
        $visibleChange = $entry->visible_changed_at;

        $this->travelTo(Carbon::parse('2030-02-27 23:30:00', 'Europe/Madrid'));
        $this->sweep();
        $this->assertSame('Ana Escrita', $entry->refresh()->display_name);

        // The day in the display zone, though it is still the 27th in UTC
        $this->travelTo(Carbon::parse('2030-02-28 00:30:00', 'Europe/Madrid'));
        $this->sweep();

        $entry->refresh();
        $this->assertNull($entry->display_name);
        $this->assertFalse($entry->name_erasure_pending);
        $this->assertSame('Presidencia', $entry->position);
        $this->assertSame('2024-02-29', $entry->ends_on?->format('Y-m-d'));
        $this->assertEquals($visibleChange, $entry->visible_changed_at);
    }

    public function test_a_kept_name_without_an_end_date_waits_until_it_has_one(): void
    {
        $entry = $this->erasedPosition();
        $this->travel(20)->years();

        $this->sweep();
        $this->assertSame('Ana Escrita', $entry->refresh()->display_name);

        $entry->update(['ends_on' => now()->subYears(19)->format('Y-m-d')]);
        $this->sweep();
        $this->assertNull($entry->refresh()->display_name);
    }

    public function test_the_period_in_force_on_each_run_counts(): void
    {
        $entry = $this->erasedPosition(['ends_on' => now()->subYears(2)->format('Y-m-d')]);
        $this->sweep();
        $this->assertSame('Ana Escrita', $entry->refresh()->display_name);

        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 1));
        $this->sweep();

        $this->assertNull($entry->refresh()->display_name);
    }

    public function test_only_names_of_erased_accounts_ever_expire(): void
    {
        $long = ['starts_on' => '1990-01-01', 'ends_on' => '1995-01-01'];
        $account = UserModel::factory()->create();
        $neverLinked = $this->boardMember('Presidencia', 'Sin Cuenta', $long);
        $linked = $this->boardMember('Tesorería', 'Con Cuenta', [...$long, 'user_id' => $account->id]);
        // Kept after an erasure and linked again from the panel: it follows that account now
        $relinked = $this->erasedPosition(['starts_on' => '1990-01-01']);
        $relinked->update(['user_id' => $account->id, 'ends_on' => '1995-01-01']);

        $this->sweep();

        $this->assertSame('Sin Cuenta', $neverLinked->refresh()->display_name);
        $this->assertSame('Con Cuenta', $linked->refresh()->display_name);
        $this->assertSame('Ana Escrita', $relinked->refresh()->display_name);
    }

    public function test_an_unreadable_period_erases_nothing_in_that_run(): void
    {
        $due = $this->erasedPosition();
        $due->update(['ends_on' => '1995-01-01', 'starts_on' => '1990-01-01']);
        $missed = UserModel::factory()->create();
        $request = $this->request($missed);
        $this->anonymizedWhileOff($missed);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        // Not a failure of the command: the core already warns once a day
        $this->sweep();

        $this->assertSame('Ana Escrita', $due->refresh()->display_name);
        $this->assertNotNull(DocumentRequestModel::query()->find($request->id));

        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults());
        $this->sweep();

        $this->assertNull($due->refresh()->display_name);
        $this->assertNull(DocumentRequestModel::query()->find($request->id));
    }

    /**
     * Off on purpose: only the names stay, and the rest of an account missed while the module was off goes
     */
    public function test_a_period_switched_off_erases_no_name_and_everything_else(): void
    {
        $due = $this->erasedPosition();
        $due->update(['ends_on' => '1995-01-01', 'starts_on' => '1990-01-01']);
        $missed = UserModel::factory()->create();
        $entry = $this->boardMember('Vocalía', 'Berto Escrito', ['user_id' => $missed->id, 'starts_on' => '1990-01-01', 'ends_on' => '1995-01-01']);
        $request = $this->request($missed);
        $this->anonymizedWhileOff($missed);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));

        $this->sweep();

        $this->assertStringContainsString('Anonymized accounts swept.', Artisan::output());
        $this->assertSame('Ana Escrita', $due->refresh()->display_name);
        $this->assertSame(['Berto Escrito', null, true], [$entry->refresh()->display_name, $entry->user_id, $entry->name_erasure_pending]);
        $this->assertNull(DocumentRequestModel::query()->find($request->id));

        // Switched back on, it applies to every name already past it
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults());
        $this->sweep();

        $this->assertNull($due->refresh()->display_name);
        $this->assertNull($entry->refresh()->display_name);
    }

    public function test_an_account_deactivated_before_it_was_anonymized_is_swept(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $request = $this->request($account);
        $account->delete();
        $this->anonymizedWhileOff($account);

        $this->sweep();

        $this->assertNull(BoardMemberModel::query()->findOrFail($entry->id)->user_id);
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

    /**
     * The proposals for the agenda are covered like the requests, with the module off or on
     */
    public function test_the_sweep_and_a_permanent_deletion_reach_the_proposals_for_the_agenda(): void
    {
        $manager = UserModel::factory()->create();
        $recipient = UserModel::factory()->create();
        $missed = UserModel::factory()->create();
        $deleted = UserModel::factory()->create();
        $kept = $this->proposal(UserModel::factory()->create());
        $kept->update(['closed_by' => $manager->id, 'status' => ProposalStatus::Accepted]);
        $ofMissed = $this->proposal($missed);
        $ofDeleted = $this->proposal($deleted);
        foreach ([$kept, $ofMissed, $ofDeleted] as $proposal) {
            $this->leaveNoticeOf($proposal, $recipient);
        }

        $deleted->forceDelete();
        $this->assertNull(AgendaProposalModel::query()->find($ofDeleted->id));
        $this->assertSame(0, SiteNotificationModel::query()->where('subject_id', $ofDeleted->id)->count());

        $this->anonymizedWhileOff($missed);
        $this->anonymizedWhileOff($manager);
        $this->sweep();

        $this->assertNull(AgendaProposalModel::query()->find($ofMissed->id));
        $this->assertSame(0, SiteNotificationModel::query()->where('subject_id', $ofMissed->id)->count());
        $this->assertNull($kept->refresh()->closed_by);
        $this->assertSame(1, SiteNotificationModel::query()->where('subject_id', $kept->id)->count());
    }

    private function proposal(UserModel $member): AgendaProposalModel
    {
        return AgendaProposalModel::query()->create([
            'user_id' => $member->id,
            'point' => 'Mesas nuevas',
            'reason' => 'Cojean',
            'status' => ProposalStatus::Pending,
        ]);
    }

    private function leaveNoticeOf(AgendaProposalModel $proposal, UserModel $recipient): void
    {
        SiteNotificationModel::query()->create([
            'user_id' => $recipient->id,
            'category' => TransparencyServiceProvider::MAIL_PROPOSALS,
            'title' => 'Propuesta',
            'url' => '/admin',
            'icon' => 'bell',
            'group_key' => 'proposal-'.$proposal->id,
            'count' => 1,
            'subject_type' => TransparencyServiceProvider::SUBJECT_PROPOSAL,
            'subject_id' => $proposal->id,
            'notified_at' => now(),
            'sort_key' => 1,
        ]);
    }

    /**
     * No source of the module ran: only the account itself was anonymized
     */
    private function anonymizedWhileOff(UserModel $account): void
    {
        $account->forceFill(['anonymized_at' => now()])->save();
    }

    /**
     * A position whose account was erased with the module on
     *
     * @param  array<string, mixed>  $attributes
     */
    private function erasedPosition(array $attributes = []): BoardMemberModel
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', [...$attributes, 'user_id' => $account->id]);
        app(UserServiceInterface::class)->anonymize($account->id);

        return $entry->refresh();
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
