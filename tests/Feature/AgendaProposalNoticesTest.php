<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Mail\Services\MailCategoryRegistryInterface;
use App\Application\Mail\Services\MailPreferenceServiceInterface;
use App\Application\Mail\Services\MailUnsubscribeLinksInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\SiteNotificationModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Filament\Resources\AgendaProposalResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Notifications\AgendaItemProposedNotification;
use Modules\Transparency\Notifications\AgendaProposalClosedNotification;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\Tests\Support\SuggestsAgendaItems;
use Modules\Transparency\TransparencyServiceProvider;
use RuntimeException;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Who is told of a proposal for the agenda: the board when it arrives and its author when it is
 * closed, in the bell and by mail, and nobody else.
 */
final class AgendaProposalNoticesTest extends ModuleTestCase
{
    use BuildsMembers;
    use InteractsWithModulePanel;
    use SuggestsAgendaItems;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        // The notice to the board links to the panel page
        $this->registerOnAdminPanel([AgendaProposalResource::class]);
        $this->takeProposals();
    }

    public function test_the_board_is_told_when_it_arrives_and_only_its_author_when_it_is_closed(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $other = $this->member();
        $author = $this->member();

        $id = $this->proposal($author)->id;
        Notification::assertSentTo($manager, AgendaItemProposedNotification::class);
        Notification::assertNotSentTo([$other, $author], AgendaItemProposedNotification::class);

        app(AgendaProposalServiceInterface::class)->close($id, $manager->id, ProposalStatus::Rejected, 'Ya se trató.');
        Notification::assertSentToTimes($author, AgendaProposalClosedNotification::class, 1);
        Notification::assertNotSentTo([$other, $manager], AgendaProposalClosedNotification::class);
    }

    /**
     * Neither the bell nor the mail tells somebody of the board of what they wrote themselves
     */
    public function test_whoever_manages_the_portal_is_not_told_of_their_own(): void
    {
        Notification::fake();
        $author = $this->manager();
        $other = $this->manager();

        $this->proposal($author);

        Notification::assertSentTo($other, AgendaItemProposedNotification::class);
        Notification::assertNotSentTo($author, AgendaItemProposedNotification::class);
    }

    /**
     * Told in the bell for real: the rest of the board have nothing left to do once somebody closes it
     */
    public function test_closing_it_leaves_the_boards_notices_read(): void
    {
        $first = $this->manager();
        $second = $this->manager();
        $id = $this->proposal($this->member())->id;
        $unread = static fn (): int => SiteNotificationModel::query()
            ->where('category', TransparencyServiceProvider::MAIL_PROPOSALS)
            ->where('subject_type', TransparencyServiceProvider::SUBJECT_PROPOSAL)
            ->where('subject_id', $id)
            ->whereIn('user_id', [$first->id, $second->id])
            ->whereNull('read_at')
            ->count();
        $this->assertSame(2, $unread());

        app(AgendaProposalServiceInterface::class)->close($id, $first->id, ProposalStatus::Accepted, 'Sí.');

        $this->assertSame(0, $unread());
    }

    public function test_a_failure_marking_them_read_never_undoes_the_closing_and_logs_no_text(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $id = $this->proposal($this->member(), 'Punto privado')->id;
        $notices = $this->createStub(SiteNotificationServiceInterface::class);
        $notices->method('resolveSubject')->willThrowException(new RuntimeException('Punto privado'));
        $this->app->instance(SiteNotificationServiceInterface::class, $notices);
        $log = Log::spy();

        $this->assertTrue(app(AgendaProposalServiceInterface::class)->close($id, $manager->id, ProposalStatus::Accepted, 'Sí.'));

        $log->shouldHaveReceived('warning')->withArgs(static fn (string $message, array $context): bool => $context === ['proposal_id' => $id, 'exception' => RuntimeException::class]);
    }

    public function test_the_boards_notice_names_the_author_in_public_and_escapes_what_they_wrote(): void
    {
        $manager = $this->manager();
        $author = $this->member(['display_name' => 'Ana', 'name' => 'Ana Cuenta', 'email' => 'ana-secret@example.org']);
        $notification = AgendaItemProposedNotification::forProposal($this->proposal($author, 'Mesas [click](https://evil.example)', 'Motivo privado'));

        $mail = $notification->toMail($manager);
        $text = $mail->subject.implode("\n", array_map(strval(...), $mail->introLines));
        $this->assertStringContainsString('Ana', $text);
        $this->assertStringContainsString('\\[click\\]', $text);
        foreach (['ana-secret@example.org', 'Ana Cuenta', 'Motivo privado'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
        $this->assertStringContainsString('/propuestas-para-el-orden-del-dia', (string) $mail->actionUrl);

        $notice = $notification->toSiteNotification($manager);
        $this->assertSame($author->id, $notice->actorId);
        $this->assertStringContainsString('Ana', $notice->title);
        $this->assertStringNotContainsString('Motivo privado', $notice->title.$notice->body);
        $this->assertStringEndsWith('/propuestas-para-el-orden-del-dia', $notice->url);
        $this->assertSame(TransparencyServiceProvider::SUBJECT_PROPOSAL, $notification->mailSubject()->type);
    }

    /**
     * A point as long as an item of the agenda may be still leaves the bell a whole sentence
     */
    public function test_a_long_point_is_shortened_in_the_bell_and_whole_in_the_mail(): void
    {
        $point = str_repeat('ñ', 300);
        $manager = $this->manager();
        $proposal = $this->proposal($author = $this->member(['display_name' => str_repeat('A', 50)]), $point);

        $board = AgendaItemProposedNotification::forProposal($proposal);
        $this->assertStringEndsWith('…»', $board->toSiteNotification($manager)->title);
        $this->assertStringContainsString($point, implode('', array_map(strval(...), $board->toMail($manager)->introLines)));

        app(AgendaProposalServiceInterface::class)->close($proposal->id, $manager->id, ProposalStatus::Accepted, 'Sí.');
        $closed = AgendaProposalClosedNotification::forProposal($proposal->refresh());
        $this->assertStringEndsWith('…»', $closed->toSiteNotification($author)->title);
    }

    public function test_the_authors_notice_says_how_it_ended_and_never_the_answer(): void
    {
        $author = $this->member();
        $manager = $this->manager();

        foreach ([[ProposalStatus::Accepted, 'aceptado'], [ProposalStatus::Rejected, 'rechazado']] as [$outcome, $word]) {
            $proposal = $this->proposal($author);
            app(AgendaProposalServiceInterface::class)->close($proposal->id, $manager->id, $outcome, 'Respuesta privada');
            $notification = AgendaProposalClosedNotification::forProposal($proposal->refresh());
            $mail = $notification->toMail($author);
            $text = $mail->subject.implode("\n", array_map(strval(...), $mail->introLines)).$notification->toSiteNotification($author)->title;

            $this->assertStringContainsString($word, $text);
            $this->assertStringContainsString('Comprar mesas nuevas', $text);
            $this->assertStringNotContainsString('Respuesta privada', $text);
            $this->assertStringEndsWith('/transparencia', (string) $mail->actionUrl);
            $this->assertSame('/transparencia', $notification->toSiteNotification($author)->url);
        }
    }

    public function test_a_notice_no_longer_needed_when_it_is_delivered_is_dropped(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $author = $this->member();
        $proposal = $this->proposal($author);
        $proposed = AgendaItemProposedNotification::forProposal($proposal);
        $closed = AgendaProposalClosedNotification::forProposal($proposal);

        $this->assertTrue($proposed->shouldSend($manager, 'mail'));
        $this->assertFalse($proposed->shouldSend($this->member(), 'site'), 'Who no longer manages the portal');
        $this->assertTrue($closed->shouldSend($author, 'mail'));

        app(ImpersonationContext::class)->activate(UserModel::factory()->create(), $author, ImpersonationMode::ReadOnly, 'log-id');
        $this->assertFalse($proposed->shouldSend($manager, 'site'));
        $this->assertFalse($closed->shouldSend($author, 'site'));
        app(ImpersonationContext::class)->clear();

        $proposal->forceFill(['status' => ProposalStatus::Accepted])->save();
        $this->assertFalse($proposed->shouldSend($manager, 'site'));

        AgendaProposalModel::query()->whereKey($proposal->id)->delete();
        $this->assertFalse($closed->shouldSend($author, 'mail'));
    }

    /**
     * A queued notice, and a failed one, are outside what erasing an account reaches
     */
    public function test_the_notices_wait_encrypted_in_the_queue(): void
    {
        foreach ([AgendaItemProposedNotification::class, AgendaProposalClosedNotification::class] as $class) {
            $this->assertContains(ShouldBeEncrypted::class, class_implements($class));
        }
    }

    public function test_they_have_their_own_switch_for_the_board_and_while_taken_for_members(): void
    {
        $category = app(MailCategoryRegistryInterface::class)->find(TransparencyServiceProvider::MAIL_PROPOSALS);
        $this->assertNotNull($category);
        $this->assertFalse($category->isMandatory());
        $this->assertTrue($category->site);
        $this->assertTrue($category->mail);

        $member = $this->member();
        $board = $this->manager();
        app(AuthorizationServiceInterface::class)->removeRole($board, AssociationMembershipServiceInterface::DEFAULT_ROLE);
        $this->assertTrue($this->seesTheSwitch($member));
        $this->assertTrue($this->seesTheSwitch($board->refresh()));
        $this->assertFalse($this->seesTheSwitch(UserModel::factory()->create()));

        // Off, a member who never proposed anything has nothing to be told of; the board still manages them
        $this->takeProposals(false);
        $this->assertFalse($this->seesTheSwitch($member));
        $this->assertTrue($this->seesTheSwitch($board));
    }

    /**
     * Somebody who proposed while a member is still told of the answer once they no longer are one
     * and the board takes no more, and the link of that mail still turns it off: it only works for
     * whoever sees the switch.
     */
    public function test_a_former_member_is_told_of_the_answer_and_can_unsubscribe_from_the_mail(): void
    {
        // Before the first mail, the board's: the mailer keeps the events it was made with
        Event::fake([MessageSent::class]);
        $member = $this->member();
        $manager = $this->manager();
        $proposal = $this->proposal($member);
        $this->takeProposals(false);
        app(AuthorizationServiceInterface::class)->removeRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);
        $this->assertTrue($this->seesTheSwitch($member->refresh()));

        $this->assertTrue(app(AgendaProposalServiceInterface::class)->close($proposal->id, $manager->id, ProposalStatus::Accepted, 'Sí.'));

        $this->assertDatabaseHas('site_notifications', ['user_id' => $member->id, 'category' => TransparencyServiceProvider::MAIL_PROPOSALS]);
        Event::assertDispatched(MessageSent::class, static fn (MessageSent $event): bool => $event->message->getTo()[0]->getAddress() === $member->email);

        // Answered already: the switch stays as long as the proposal does
        $this->assertTrue($this->seesTheSwitch($member));
        $links = app(MailUnsubscribeLinksInterface::class);
        $this->get($links->unsubscribeUrl($member->id, TransparencyServiceProvider::MAIL_PROPOSALS))->assertOk();
        $this->post($links->oneClickUrl($member->id, TransparencyServiceProvider::MAIL_PROPOSALS))->assertSuccessful();
        $category = app(MailCategoryRegistryInterface::class)->find(TransparencyServiceProvider::MAIL_PROPOSALS);
        $this->assertNotNull($category);
        $this->assertFalse(app(MailPreferenceServiceInterface::class)->receives($member, $category));
    }

    private function seesTheSwitch(UserModel $user): bool
    {
        foreach (app(MailPreferenceServiceInterface::class)->sectionsFor($user) as $section) {
            foreach ($section->categories as $category) {
                if ($category->key === TransparencyServiceProvider::MAIL_PROPOSALS) {
                    return true;
                }
            }
        }

        return false;
    }
}
