<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Mail\Services\MailPauseServiceInterface;
use App\Application\Mail\Services\MailPreferenceServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\Mail\Enums\MailPauseDuration;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\SiteNotificationModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Notifications\AgendaProposalClosedNotification;
use Modules\Transparency\Notifications\DocumentRequestClosedNotification;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\Tests\Support\RunsMemberNotices;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The board's answer to a request for documentation or to a proposal for the agenda. Members read it
 * in the portal; whoever is no longer one when the notice is delivered cannot open it, so the mail
 * brings them the answer (#36).
 */
final class AnswerForFormerMembersTest extends ModuleTestCase
{
    use BuildsMembers;
    use RunsMemberNotices;

    private const string ANSWER = "Puedes pasar a verlas.\nLos martes.\n\n- Trae *tu* carné <b>ya</b>\n1. [Pulsa](https://evil.example)";

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    /** @var list<MessageSent> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Before the first mail: the mailer keeps the events it was made with
        Event::listen(MessageSent::class, function (MessageSent $event): void {
            $this->mails[] = $event;
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function kinds(): array
    {
        return ['a request for documentation' => ['request'], 'a proposal for the agenda' => ['proposal']];
    }

    #[DataProvider('kinds')]
    public function test_a_former_member_gets_the_whole_answer_by_mail_as_plain_text_and_no_link_to_the_portal(string $kind): void
    {
        $asker = $this->formerMember();

        $this->answer($kind, $asker);

        [$html, $text] = $this->onlyMailTo($asker);
        foreach (['Puedes pasar a verlas.', 'Los martes.', '- Trae *tu* carné <b>ya</b>', '1. [Pulsa](https://evil.example)'] as $line) {
            $this->assertMatchesRegularExpression('/^'.preg_quote($line, '/').'$/m', $text, 'Each line on its own, as written');
        }
        $this->assertStringContainsString('- Trae *tu* carné &lt;b&gt;ya&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('href="https://evil.example"', $html);
        $this->assertStringContainsString('Cuentas 2024', $text);
        $this->assertStringContainsString('ya no eres socio', $text);
        foreach ([$html, $text] as $part) {
            $this->assertStringNotContainsString(route('transparency.index'), $part);
        }
    }

    #[DataProvider('kinds')]
    public function test_a_member_gets_the_mail_without_the_answer_and_with_the_link(string $kind): void
    {
        $asker = $this->member();

        $this->answer($kind, $asker);

        [$html, $text] = $this->onlyMailTo($asker);
        foreach ([$html, $text] as $part) {
            $this->assertStringNotContainsString('Los martes', $part);
            $this->assertStringNotContainsString('ya no eres socio', $part);
            $this->assertStringContainsString(route('transparency.index'), $part);
        }
        $this->assertSame(['/transparencia', null], $this->bellOf($asker));
    }

    #[DataProvider('kinds')]
    public function test_the_bell_sends_a_former_member_to_the_mail_or_to_the_board_and_never_to_the_portal(string $kind): void
    {
        $asker = $this->formerMember();
        $this->answer($kind, $asker);
        $this->assertSame(['/avisos', 'Su respuesta va en el correo. Si no la encuentras, pídesela a la junta.'], $this->bellOf($asker));
        $this->actingAs($asker)->get('/avisos')->assertOk();

        $silent = $this->formerMember();
        // The switch is only there for whoever asked for something
        $id = $this->ask($kind, $silent);
        app(MailPreferenceServiceInterface::class)->update($silent, [$this->category($kind) => false]);
        $this->mails = [];
        $this->close($kind, $id);

        $this->assertSame([], $this->mails);
        $this->assertSame(['/avisos', 'Tienes este correo desactivado: pide la respuesta a la junta.'], $this->bellOf($silent));
    }

    #[DataProvider('kinds')]
    public function test_the_bell_sends_a_former_member_who_paused_every_mail_to_the_board(string $kind): void
    {
        $asker = $this->formerMember();
        app(MailPauseServiceInterface::class)->pause($asker, MailPauseDuration::Indefinite);

        $this->answer($kind, $asker);

        $this->assertSame([], $this->mails);
        $this->assertSame(['/avisos', 'Tienes este correo desactivado: pide la respuesta a la junta.'], $this->bellOf($asker));
    }

    /**
     * It goes under the title, where the bell shows a couple of lines
     */
    public function test_what_the_bell_says_to_a_former_member_is_short(): void
    {
        foreach (['es', 'en'] as $locale) {
            foreach (['bell', 'bell_without_mail'] as $key) {
                $this->assertLessThanOrEqual(80, mb_strlen(trans('transparency::messages.notices.former_member.'.$key, locale: $locale)));
            }
        }
    }

    #[DataProvider('kinds')]
    public function test_who_is_a_member_is_asked_when_it_is_delivered_and_the_answer_never_waits_in_the_queue(string $kind): void
    {
        $leaving = $this->member();
        $joining = $this->formerMember();
        config(['queue.default' => 'database']);
        $this->answer($kind, $leaving);
        $this->answer($kind, $joining);

        $this->assertStringNotContainsString('Los martes', serialize($this->notification($kind, $leaving)));

        $this->leave($leaving);
        $this->join($joining);
        $this->work();

        $this->assertCount(2, $this->mails);
        $this->assertStringContainsString('Los martes', $this->onlyMailTo($leaving)[1]);
        $this->assertStringNotContainsString('Los martes', $this->onlyMailTo($joining)[1]);
        $this->assertSame('/avisos', $this->bellOf($leaving)[0]);
        $this->assertSame('/transparencia', $this->bellOf($joining)[0]);
    }

    /**
     * The mail and the bell are two deliveries, and each one asks. Whoever leaves in between got a mail
     * without the answer: their bell points at the mail and, if it is not there, at the board.
     */
    #[DataProvider('kinds')]
    public function test_each_delivery_goes_by_who_is_a_member_then_when_it_changes_between_the_mail_and_the_bell(string $kind): void
    {
        $leaving = $this->member();
        $joining = $this->formerMember();
        config(['queue.default' => 'database']);

        $this->answer($kind, $leaving);
        $this->deliverNext();
        $this->assertStringNotContainsString('Los martes', $this->onlyMailTo($leaving)[1]);
        $this->assertDatabaseMissing('site_notifications', ['user_id' => $leaving->id]);
        $this->leave($leaving);
        $this->work();

        $this->answer($kind, $joining);
        $this->deliverNext();
        $this->assertStringContainsString('Los martes', $this->onlyMailTo($joining)[1]);
        $this->assertDatabaseMissing('site_notifications', ['user_id' => $joining->id]);
        $this->join($joining);
        $this->work();

        $this->assertCount(2, $this->mails);
        $this->assertSame(['/avisos', 'Su respuesta va en el correo. Si no la encuentras, pídesela a la junta.'], $this->bellOf($leaving));
        $this->assertSame(['/transparencia', null], $this->bellOf($joining));
    }

    /**
     * Neither sent blindly nor lost: both deliveries wait and go out once, when it can be known
     */
    #[DataProvider('kinds')]
    public function test_while_nobody_can_tell_who_is_a_member_nothing_goes_out_and_both_are_tried_again(string $kind): void
    {
        $asker = $this->formerMember();
        config(['queue.default' => 'database']);
        $this->answer($kind, $asker);
        $this->membersCannotBeRead();

        $this->work();

        $this->assertSame([], $this->mails);
        $this->assertDatabaseMissing('site_notifications', ['user_id' => $asker->id]);
        $this->assertSame(2, DB::table('jobs')->count());
        $this->assertDatabaseCount('failed_jobs', 0);

        $this->membersCanBeReadAgain();
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        $this->work();

        $this->assertStringContainsString('Los martes', $this->onlyMailTo($asker)[1]);
        $this->assertSame('/avisos', $this->bellOf($asker)[0]);
        $this->assertSame(0, DB::table('jobs')->count());
    }

    #[DataProvider('kinds')]
    public function test_nobody_is_told_once_the_account_is_gone_or_while_impersonating(string $kind): void
    {
        $asker = $this->formerMember();
        $this->close($kind, $this->ask($kind, $asker));
        $sends = fn (): bool => $this->notification($kind, $asker)->shouldSend($asker, 'mail');
        $this->assertTrue($sends());

        app(ImpersonationContext::class)->activate(UserModel::factory()->create(), $asker, ImpersonationMode::Simulate, 'log-id');
        $this->assertFalse($sends());
        app(ImpersonationContext::class)->clear();

        $asker->anonymized_at = Carbon::now();
        $this->assertFalse($sends(), 'anonymized');
        $asker->anonymized_at = null;

        $asker->delete();
        $this->assertFalse($sends(), 'deactivated');
    }

    private function formerMember(): UserModel
    {
        $account = $this->member();
        $this->leave($account);

        return $account;
    }

    private function leave(UserModel $account): void
    {
        app(AuthorizationServiceInterface::class)->removeRole($account, AssociationMembershipServiceInterface::DEFAULT_ROLE);
    }

    private function join(UserModel $account): void
    {
        app(AuthorizationServiceInterface::class)->assignRole($account, AssociationMembershipServiceInterface::DEFAULT_ROLE);
    }

    private function answer(string $kind, UserModel $asker): void
    {
        $this->close($kind, $this->ask($kind, $asker));
    }

    private function ask(string $kind, UserModel $asker): string
    {
        // Straight to the table: the board's own notice is not looked at here
        return $kind === 'request'
            ? DocumentRequestModel::query()->create(['user_id' => $asker->id, 'document' => 'Cuentas 2024', 'purpose' => 'Verlas', 'status' => RequestStatus::Pending])->id
            : AgendaProposalModel::query()->create(['user_id' => $asker->id, 'point' => 'Cuentas 2024', 'reason' => 'Verlas', 'status' => ProposalStatus::Pending])->id;
    }

    private function close(string $kind, string $id): void
    {
        $actor = UserModel::factory()->create();

        $this->assertTrue($kind === 'request'
            ? app(DocumentRequestServiceInterface::class)->close($id, $actor->id, RequestStatus::Granted, self::ANSWER)
            : app(AgendaProposalServiceInterface::class)->close($id, $actor->id, ProposalStatus::Accepted, self::ANSWER));
    }

    private function notification(string $kind, UserModel $asker): AgendaProposalClosedNotification|DocumentRequestClosedNotification
    {
        return $kind === 'request'
            ? DocumentRequestClosedNotification::forRequest(DocumentRequestModel::query()->where('user_id', $asker->id)->sole())
            : AgendaProposalClosedNotification::forProposal(AgendaProposalModel::query()->where('user_id', $asker->id)->sole());
    }

    private function category(string $kind): string
    {
        return $kind === 'request' ? TransparencyServiceProvider::MAIL_REQUESTS : TransparencyServiceProvider::MAIL_PROPOSALS;
    }

    /**
     * Every job whose time has come, once each. One by one: a worker that loops stops when the
     * modules changed since the application booted, and here the module is enabled after that.
     */
    private function work(): void
    {
        $due = DB::table('jobs')->where('available_at', '<=', Carbon::now()->getTimestamp())->count();

        for ($job = 0; $job < $due; $job++) {
            $this->workOnce();
        }
    }

    /**
     * Up to the next delivery of the answer, the mail or the bell: the core queues jobs of its own
     */
    private function deliverNext(): void
    {
        do {
            $payload = DB::table('jobs')->orderBy('id')->value('payload');
            $this->assertIsString($payload, 'No delivery is waiting');
            $this->workOnce();
        } while (! str_contains($payload, 'ClosedNotification'));
    }

    private function workOnce(): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0]);
    }

    /**
     * @return array{string, string} HTML and plain text
     */
    private function onlyMailTo(UserModel $account): array
    {
        $own = array_values(array_filter(
            $this->mails,
            static fn (MessageSent $mail): bool => $mail->message->getTo()[0]->getAddress() === $account->email,
        ));
        $this->assertCount(1, $own);
        $html = $own[0]->message->getHtmlBody();
        $text = $own[0]->message->getTextBody();
        $this->assertIsString($html);
        $this->assertIsString($text);

        return [$html, $text];
    }

    /**
     * @return array{string, string|null} Where the only notice of the account leads and what it says under its title
     */
    private function bellOf(UserModel $account): array
    {
        $notice = SiteNotificationModel::query()->where('user_id', $account->id)->sole();

        return [$notice->url, $notice->body];
    }
}
