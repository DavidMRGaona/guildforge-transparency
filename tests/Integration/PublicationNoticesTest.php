<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Domain\Authorization\Exceptions\AssociationMembersUnavailableException;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Infrastructure\Notices\Jobs\DeliverMemberNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use Modules\Transparency\Infrastructure\Notices\MemberNoticeDelivery;
use Modules\Transparency\Notifications\PublicationsNotification;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\RunsMemberNotices;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * Members hear once of each document and version of the rules, ten minutes after the last one was
 * published, all in one notice.
 */
final class PublicationNoticesTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use BuildsDocumentTypes;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;
    use RunsMemberNotices;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->keepNoticeJobs();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->removePrivateFileFixtures();

        parent::tearDown();
    }

    public function test_a_document_created_published_is_told_once_ten_minutes_later(): void
    {
        $member = $this->member();
        $id = $this->publish('Cuentas claras');

        $this->after(9, 59);
        $this->assertSame([], $this->noticesTo($member, PublicationsNotification::class));

        $this->after(0, 1);
        $this->assertSame([['document', $id]], $this->told($member));

        $this->after(120);
        $this->assertCount(1, $this->noticesTo($member, PublicationsNotification::class));
    }

    public function test_a_draft_is_told_when_it_is_published_later(): void
    {
        $member = $this->member();
        $id = $this->publish('Borrador', DocumentStatus::Draft);
        $this->after(60);
        $this->assertSame([], $this->told($member));

        $this->documents()->update($id, $this->data('Borrador'));
        $this->after(10);

        $this->assertSame([['document', $id]], $this->told($member));
    }

    public function test_editing_or_publishing_again_what_was_told_says_nothing(): void
    {
        $member = $this->member();
        $id = $this->publish('Acta');
        $this->after(10);

        $this->documents()->update($id, $this->data('Acta corregida'));
        // Two days later it is no news any more; before that, taking it down lets it be told again
        $this->after(48 * 60);
        $this->documents()->update($id, $this->data('Acta corregida', DocumentStatus::Draft));
        $this->documents()->update($id, $this->data('Acta corregida'));
        $this->after(120);

        $this->assertCount(1, $this->noticesTo($member, PublicationsNotification::class));
    }

    public function test_what_is_published_in_a_row_goes_in_one_notice_after_the_last_one(): void
    {
        $member = $this->member();
        $first = $this->publish('Uno');
        $this->after(6);
        $second = $this->publish('Dos');
        $proposal = $this->draft(RuleKind::Statutes);
        $this->rules()->propose($proposal, new DateTimeImmutable('2027-03-01'));

        $this->after(9);
        $this->assertSame([], $this->told($member));

        $this->after(1);
        $this->assertCount(1, $this->noticesTo($member, PublicationsNotification::class));
        $this->assertSame([['document', $first], ['document', $second], ['rule_proposal', $proposal]], $this->told($member));
    }

    public function test_publishing_without_a_pause_is_told_within_the_hour(): void
    {
        $member = $this->member();

        for ($minute = 0; $minute < 60; $minute += 6) {
            $this->publish('Documento '.$minute);
            $this->after(6);
        }

        $this->assertCount(1, $this->noticesTo($member, PublicationsNotification::class));
        $this->assertCount(10, $this->told($member));
    }

    public function test_what_was_taken_down_or_deleted_meanwhile_is_left_out(): void
    {
        $member = $this->member();
        $kept = $this->publish('Se queda');
        $takenDown = $this->publish('Se despublica');
        $deleted = $this->publish('Se borra');
        $withdrawn = $this->draft(RuleKind::Statutes);
        $this->rules()->propose($withdrawn, new DateTimeImmutable('2027-03-01'));

        $this->documents()->update($takenDown, $this->data('Se despublica', DocumentStatus::Draft));
        $this->documents()->delete($deleted);
        $this->rules()->withdraw($withdrawn);
        $this->after(10);

        $this->assertSame([['document', $kept]], $this->told($member));
    }

    public function test_with_nothing_left_there_is_no_notice(): void
    {
        $this->member();
        $id = $this->publish('Se despublica');
        $this->documents()->update($id, $this->data('Se despublica', DocumentStatus::Draft));

        $this->after(10);

        Notification::assertNothingSent();
        $this->assertSame([], $this->pending(DeliverMemberNoticeJob::class));
    }

    public function test_one_left_out_before_anybody_heard_is_told_when_it_is_published_again(): void
    {
        $member = $this->member();
        $id = $this->publish('Fichero equivocado');
        $this->documents()->update($id, $this->data('Fichero equivocado', DocumentStatus::Draft));
        $this->after(10);

        $this->documents()->update($id, $this->data('Fichero bueno'));
        $this->after(10);

        $this->assertSame([['document', $id]], $this->told($member));
    }

    public function test_a_version_of_the_rules_is_told_as_a_proposal_and_when_it_comes_into_force(): void
    {
        $member = $this->member();
        $id = $this->draft(RuleKind::InternalRules);
        $this->rules()->propose($id, new DateTimeImmutable('2027-01-20'));
        $this->after(10);
        $this->rules()->bringIntoForce($id, new DateTimeImmutable('2027-01-20'));
        $this->after(10);

        $this->assertSame([['rule_proposal', $id], ['rule_in_force', $id]], $this->told($member));
    }

    public function test_a_proposal_that_came_into_force_meanwhile_is_told_only_as_in_force(): void
    {
        $member = $this->member();
        $id = $this->draft(RuleKind::Statutes);
        $this->rules()->propose($id, new DateTimeImmutable('2027-01-20'));
        $this->rules()->bringIntoForce($id, new DateTimeImmutable('2027-01-20'));
        $this->after(10);

        $this->assertSame([['rule_in_force', $id]], $this->told($member));
    }

    public function test_recording_a_repealed_version_says_nothing(): void
    {
        $this->member();
        $this->repealed(RuleKind::Statutes, '2010-01-01', '2015-01-01');

        $this->after(120);

        Notification::assertNothingSent();
    }

    public function test_what_is_published_silently_counts_as_told_and_is_logged_with_ids_only(): void
    {
        $log = Log::spy();
        $member = $this->member();
        $actor = $this->member();
        $this->actingAs($actor);

        $silent = $this->documents()->create($this->data('En silencio'), $this->pdfFixture(), silently: true);
        $version = $this->draft(RuleKind::Statutes);
        $this->rules()->propose($version, new DateTimeImmutable('2027-03-01'), silently: true);
        $this->documents()->update($silent, $this->data('En silencio', DocumentStatus::Draft));
        $this->documents()->update($silent, $this->data('En silencio'));
        $this->after(120);

        $this->assertSame([], $this->told($member));
        $log->shouldHaveReceived('info')->with('Transparency publication not announced to the members', [
            'actor_id' => $actor->id,
            'subject_type' => 'document',
            'subject_id' => $silent,
        ])->once();
        $log->shouldHaveReceived('info')->with('Transparency publication not announced to the members', [
            'actor_id' => $actor->id,
            'subject_type' => 'rule_proposal',
            'subject_id' => $version,
        ])->once();
    }

    public function test_bringing_into_force_silently_says_nothing(): void
    {
        $this->member();
        $id = $this->draft(RuleKind::Statutes);

        $this->rules()->bringIntoForce($id, new DateTimeImmutable('2027-01-20'), silently: true);
        $this->after(120);

        Notification::assertNothingSent();
    }

    public function test_a_save_that_is_rolled_back_leaves_no_notice(): void
    {
        $this->member();

        try {
            DB::transaction(function (): never {
                $this->publish('No llega');

                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame([], $this->pending(SendPublicationNoticeJob::class));
        $this->assertDatabaseCount('transparency_announcements', 0);
    }

    public function test_only_who_is_a_member_when_it_is_sent_gets_it(): void
    {
        $member = $this->member();
        $stranger = UserModel::factory()->create();
        $deactivated = $this->member();
        $anonymized = $this->member();
        $this->publish('Para socios');
        $deactivated->delete();
        $anonymized->forceFill(['anonymized_at' => now()])->save();
        $joined = $this->member();

        $this->after(10);

        $this->assertCount(1, $this->told($member));
        $this->assertCount(1, $this->told($joined));
        foreach ([$stranger, $deactivated, $anonymized] as $account) {
            Notification::assertNotSentTo($account, PublicationsNotification::class);
        }
    }

    public function test_without_a_member_role_nobody_gets_it(): void
    {
        $this->member();
        DB::table('user_role')->delete();
        DB::table('roles')->where('name', 'socio')->delete();
        $this->publish('Sin rol');

        $this->after(10);

        Notification::assertNothingSent();
    }

    public function test_while_members_cannot_be_read_nothing_goes_out_and_the_retry_sends_it_once(): void
    {
        $member = $this->member();
        $this->publish('Con reintento');
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        foreach ($this->pending(SendPublicationNoticeJob::class) as $job) {
            $this->runJob($job);
        }
        [$delivery] = $this->pending(DeliverMemberNoticeJob::class);

        $this->membersCannotBeRead();
        try {
            $this->runJob($delivery);
            $this->fail('A failed check was taken for an answer');
        } catch (AssociationMembersUnavailableException) {
        }
        Notification::assertNothingSent();

        $this->membersCanBeReadAgain();
        $this->runJob($delivery);
        $this->runJob($delivery);
        $this->runDeliveries();

        $this->assertCount(1, $this->noticesTo($member, PublicationsNotification::class));
    }

    public function test_the_same_job_run_twice_sends_it_once(): void
    {
        $member = $this->member();
        $this->publish('Dos veces');
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        [$job] = $this->pending(SendPublicationNoticeJob::class);

        $this->runJob($job);
        $this->runJob($job);
        $this->runDeliveries();

        $this->assertCount(1, $this->noticesTo($member, PublicationsNotification::class));
    }

    public function test_accounts_are_taken_in_batches_and_a_job_run_twice_reaches_nobody_twice(): void
    {
        $members = [];
        for ($index = 0; $index < 5; $index++) {
            $members[] = $this->member();
        }
        $this->app->when(MemberNoticeDelivery::class)->needs('$batchSize')->give(static fn (): int => 2);
        $this->publish('Por lotes');
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        foreach ($this->pending(SendPublicationNoticeJob::class) as $job) {
            $this->runJob($job);
        }

        $batches = 0;
        while (($jobs = $this->pending(DeliverMemberNoticeJob::class)) !== []) {
            foreach ($jobs as $job) {
                $this->runJob($job);
                // Run twice, it takes the next batch, never the same one
                $this->runJob($job);
                $batches++;
            }
        }

        $this->assertGreaterThan(1, $batches);
        foreach ($members as $member) {
            $this->assertCount(1, $this->noticesTo($member, PublicationsNotification::class));
        }
        $this->assertDatabaseCount('transparency_notice_deliveries', 0);
    }

    public function test_deleting_what_was_told_forgets_that_it_was(): void
    {
        $this->member();
        $id = $this->publish('Se borrará');
        $this->after(10);
        $this->assertDatabaseCount('transparency_announcements', 1);

        $this->documents()->delete($id);

        $this->assertDatabaseCount('transparency_announcements', 0);
    }

    private function publish(string $title, DocumentStatus $status = DocumentStatus::Published): string
    {
        return $this->documents()->create($this->data($title, $status), $this->pdfFixture());
    }

    /**
     * What an account was told of, in order, over all its notices.
     *
     * @return list<array{string, string}>
     */
    private function told(UserModel $account): array
    {
        $told = [];

        foreach ($this->noticesTo($account, PublicationsNotification::class) as $notice) {
            foreach ($notice->publications as $publication) {
                $told[] = [$publication->thing->value, $publication->id];
            }
        }

        return $told;
    }

    private function data(string $title, DocumentStatus $status = DocumentStatus::Published): DocumentDataDTO
    {
        return DocumentDataDTO::fromInput(
            title: $title,
            type: self::platformType(DocumentType::Other),
            documentDate: '2026-12-15',
            fiscalYear: null,
            description: '',
            status: $status,
            currentYear: 2027,
        );
    }

    private function documents(): DocumentServiceInterface
    {
        return app(DocumentServiceInterface::class);
    }

    private function rules(): RuleVersionServiceInterface
    {
        return app(RuleVersionServiceInterface::class);
    }
}
