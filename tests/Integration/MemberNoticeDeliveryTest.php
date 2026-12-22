<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Mail\Services\MailPreferenceServiceInterface;
use App\Application\SiteNotifications\DTOs\SiteNotificationItemDTO;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Application\SiteNotifications\SiteNotificationIcons;
use App\Domain\Authorization\Exceptions\AssociationMembersUnavailableException;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\Mail\Enums\MailDelivery;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Modules\Transparency\Application\Services\AssemblyNoticesInterface;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\PublicationNoticesInterface;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Notices\Jobs\DeliverMemberNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendAssemblyNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Notifications\MemberNotification;
use Modules\Transparency\Notifications\PublicationsNotification;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\RunsMemberNotices;
use Modules\Transparency\TransparencyServiceProvider;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The notices as members get them, through the real channels: the bell, the mail and the daily
 * digest, each asked again when it is delivered.
 */
final class MemberNoticeDeliveryTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use RunsMemberNotices;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Madrid']);
        $this->keepNoticeJobs(fakeNotifications: false);
        $this->member = $this->member(['name' => 'Ana']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_document_reaches_the_bell_and_no_mail_until_the_person_turns_it_on(): void
    {
        $this->publishDocument(['title' => 'Cuentas de 2026', 'type' => DocumentType::AnnualAccounts->value, 'fiscal_year' => 2026]);
        $this->after(10);

        [$row] = $this->bell();
        $this->assertSame('Nuevo en el portal de transparencia: Cuentas de 2026', $row->title);
        $this->assertSame('Cuentas anuales', $row->body);
        $this->assertTrue(SiteNotificationIcons::isKnown((string) $row->icon));
        $this->assertSame([], $this->mails());

        $this->wantsMail(true);
        $this->publishDocument(['title' => 'Otro']);
        $this->after(10);
        $this->assertCount(1, $this->mails());
    }

    public function test_the_mail_names_each_thing_as_written_and_links_only_to_the_portal(): void
    {
        $this->wantsMail(true);
        $document = $this->publishDocument(['title' => 'Acta [pincha](https://malo.example) *ya*']);
        $proposal = $this->draft(RuleKind::Statutes, name: 'Versión 2027');
        app(RuleVersionServiceInterface::class)->propose($proposal, new DateTimeImmutable('2027-03-01'));
        $this->after(10);

        [$mail] = $this->mails();
        $text = (string) $mail->getTextBody();
        $html = (string) $mail->getHtmlBody();
        $this->assertSame('2 novedades en el portal de transparencia', $mail->getSubject());
        $this->assertStringContainsString('Acta [pincha](https://malo.example) *ya*', $text);
        $this->assertStringContainsString('Versión 2027', $text);
        $this->assertStringContainsString('Propuesta de estatutos', $text);
        $this->assertStringNotContainsString('href="https://malo.example', $html);
        $this->assertStringContainsString('href="'.route('transparency.index').'"', $html);
        $this->assertStringNotContainsString($document->id, $html.$text);
        $this->assertStringNotContainsString($document->file_path, $html.$text);
        $this->assertSame([], $mail->getAttachments());
    }

    public function test_it_waits_for_the_daily_digest_of_whoever_chose_it(): void
    {
        $this->wantsMail(MailDelivery::Digest);
        $this->publishDocument(['title' => 'Presupuesto', 'type' => DocumentType::Other->value]);
        $this->after(10);

        $this->assertSame([], $this->mails());
        $this->assertDatabaseHas('user_mail_digest_items', [
            'user_id' => $this->member->id,
            'line' => 'Otro documento: Presupuesto',
            'url' => route('transparency.index'),
        ]);
    }

    public function test_unread_notices_of_publications_become_one_row(): void
    {
        $this->publishDocument(['title' => 'Uno']);
        $this->after(10);
        $this->publishDocument(['title' => 'Dos']);
        $this->after(10);

        $rows = $this->bell();
        $this->assertCount(1, $rows);
        $this->assertSame('2 avisos de novedades en el portal de transparencia', $rows[0]->title);
    }

    public function test_deleting_a_document_takes_its_notices_and_digest_lines_away(): void
    {
        $this->wantsMail(MailDelivery::Digest);
        $document = $this->publishDocument(['title' => 'Se borrará']);
        $this->after(10);
        $this->assertCount(1, $this->bell());

        app(DocumentServiceInterface::class)->delete($document->id);

        $this->assertSame([], $this->bell());
        $this->assertDatabaseCount('user_mail_digest_items', 0);
    }

    public function test_an_assembly_goes_by_mail_and_bell_with_its_time_in_the_display_zone(): void
    {
        $this->assembly(['place' => 'Local *social*', 'online_url' => 'https://meet.example.org/secreto']);
        $this->after(10);

        [$row] = $this->bell();
        $this->assertSame('Convocada: asamblea general ordinaria del 01/03/2027 19:00', $row->title);
        $this->assertSame('Fecha y hora: 01/03/2027 19:00 · Lugar: Local *social*, y también en línea', $row->body);

        [$mail] = $this->mails();
        $text = (string) $mail->getTextBody();
        $this->assertSame('Convocada: asamblea general ordinaria del 01/03/2027 19:00', $mail->getSubject());
        $this->assertStringContainsString('Local *social*, y también en línea', $text);
        $this->assertStringContainsString('Asamblea general ordinaria', $text);
        $this->assertStringContainsString('Este aviso no sustituye a la convocatoria que marquen los estatutos.', $text);
        $this->assertStringNotContainsString('meet.example.org', $text.$mail->getHtmlBody());
    }

    public function test_a_changed_assembly_says_what_it_was_and_what_it_is(): void
    {
        $assembly = $this->assembly();
        $this->after(10);
        $assembly->update(['held_at' => '2027-03-08 18:30:00', 'place' => null, 'online_url' => 'https://meet.example.org/a']);
        $this->after(10);

        $rows = $this->bell();
        $this->assertCount(1, $rows);
        $this->assertSame('Cambia la asamblea general ordinaria del 08/03/2027 19:30', $rows[0]->title);
        $this->assertSame(
            'Fecha y hora: 01/03/2027 19:00 → 08/03/2027 19:30 · Lugar: Local social → En línea · Enlace para asistir en línea: ahora también se puede asistir en línea',
            $rows[0]->body,
        );
        $this->assertStringContainsString('01/03/2027 19:00 → 08/03/2027 19:30', (string) $this->mails()[1]->getTextBody());
    }

    public function test_the_mail_of_a_change_also_says_what_stays_as_it_was(): void
    {
        $assembly = $this->assembly();
        $this->after(10);
        $assembly->update(['place' => 'Biblioteca']);
        $this->after(10);

        $this->assertSame('Lugar: Local social → Biblioteca', $this->bell()[0]->body);
        $html = strip_tags((string) $this->mails()[1]->getHtmlBody());
        $this->assertStringContainsString('Fecha y hora: 01/03/2027 19:00', $html);
        $this->assertStringContainsString('Lugar: Local social → Biblioteca', $html);
        $this->assertStringNotContainsString('Enlace para asistir en línea:', $html);
    }

    public function test_deleting_an_assembly_leaves_only_the_notice_of_its_cancellation(): void
    {
        $assembly = $this->assembly();
        $this->after(10);

        $assembly->delete();
        $this->assertSame([], $this->bell());

        $this->after(10);
        $this->assertSame(['Desconvocada: asamblea general ordinaria del 01/03/2027 19:00'], $this->bellTitles());
    }

    public function test_deleting_one_already_told_as_cancelled_keeps_that_notice(): void
    {
        $assembly = $this->assembly();
        $this->after(10);
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(10);

        $assembly->delete();
        $this->after(10);

        $this->assertSame(['Desconvocada: asamblea general ordinaria del 01/03/2027 19:00'], $this->bellTitles());
        $this->assertCount(2, $this->mails());
    }

    public function test_deleting_one_cancelled_silently_forgets_its_call(): void
    {
        $assembly = $this->assembly();
        $this->after(10);
        app(AssemblyNoticesInterface::class)->silently(fn (): bool => $assembly->update(['status' => AssemblyStatus::Cancelled]));

        $assembly->delete();
        $this->after(10);

        $this->assertSame([], $this->bellTitles());
    }

    public function test_hidden_blocks_give_no_notices_and_the_rules_always_do(): void
    {
        config(['modules.settings.transparency.show_documents' => false, 'modules.settings.transparency.show_assembly' => false]);
        $this->publishDocument(['title' => 'Escondido']);
        $this->assembly();
        $this->inForce(RuleKind::Statutes, '2027-01-20', name: 'Versión 2027');
        $this->after(10);

        $this->assertSame(['Nuevo en el portal de transparencia: Versión 2027'], $this->bellTitles());
        $this->assertSame([], $this->mails());
    }

    public function test_a_block_shown_again_tells_the_next_change_of_an_assembly_as_a_call(): void
    {
        config(['modules.settings.transparency.show_assembly' => false]);
        $assembly = $this->assembly();
        $this->after(10);

        config(['modules.settings.transparency.show_assembly' => true]);
        $assembly->update(['place' => 'Biblioteca']);
        $this->after(10);

        $this->assertStringStartsWith('Convocada', $this->bell()[0]->title);
    }

    public function test_each_delivery_asks_again(): void
    {
        $document = $this->document(['title' => 'Acta']);
        $notice = $this->publicationNotice($document);
        $this->assertTrue($notice->shouldSend($this->member, 'mail'));

        $document->update(['status' => DocumentStatus::Draft]);
        $this->assertFalse($notice->shouldSend($this->member, 'mail'), 'taken down');
        $document->update(['status' => DocumentStatus::Published]);

        config(['modules.settings.transparency.show_documents' => false]);
        $this->assertFalse($notice->shouldSend($this->member, 'mail'), 'hidden block');
        config(['modules.settings.transparency.show_documents' => true]);

        $this->assertFalse($notice->shouldSend(UserModel::factory()->create(), 'mail'), 'not a member');
        $formerMember = $this->member();
        $this->assertTrue($notice->shouldSend($formerMember, 'mail'));
        DB::table('user_role')->where('user_id', $formerMember->id)->delete();
        $this->assertFalse($notice->shouldSend($formerMember, 'mail'), 'a member no more');

        $this->impersonate();
        $this->assertFalse($notice->shouldSend($this->member, 'mail'), 'impersonating');
    }

    public function test_a_delivery_that_cannot_tell_who_is_a_member_fails_so_it_is_tried_again(): void
    {
        $notice = $this->publicationNotice($this->document());
        $this->assertGreaterThan(1, $notice->tries);
        $this->membersCannotBeRead();

        $this->expectException(AssociationMembersUnavailableException::class);
        $notice->shouldSend($this->member, 'mail');
    }

    public function test_an_assembly_cancelled_or_started_meanwhile_is_not_delivered(): void
    {
        $assembly = $this->assembly();
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        foreach ($this->pending(SendAssemblyNoticeJob::class) as $job) {
            $this->runJob($job);
        }
        [$delivery] = $this->pending(DeliverMemberNoticeJob::class);
        $this->assertTrue($delivery->notification->shouldSend($this->member, 'mail'));

        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->assertFalse($delivery->notification->shouldSend($this->member, 'mail'));

        $assembly->update(['status' => AssemblyStatus::Called]);
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:00:00', 'UTC'));
        $this->assertFalse($delivery->notification->shouldSend($this->member, 'mail'));
    }

    public function test_nothing_is_kept_nor_queued_while_impersonating(): void
    {
        $this->impersonate();

        $this->publishDocument(['title' => 'Impersonando']);
        $this->assembly();

        $this->assertSame([], $this->pending(SendPublicationNoticeJob::class));
        $this->assertSame([], $this->pending(SendAssemblyNoticeJob::class));
        $this->assertDatabaseCount('transparency_announcements', 0);
        $this->assertDatabaseCount('transparency_assembly_notices', 0);
    }

    /**
     * Two workers running the same job at once: the second waits for the first's row and finds
     * nothing left (PublicationNoticesTest and AssemblyNoticesTest run each job twice). The lock is
     * what makes it wait, and a module's test cannot open a second connection: ModuleTestCase
     * installs the module inside the transaction of each test.
     */
    public function test_every_job_locks_its_row_before_reading_anything_else(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $this->publishDocument(['title' => 'Acta']);
        $this->assembly();
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        $jobs = [
            'transparency_notice_waits' => $this->pending(SendPublicationNoticeJob::class)[0],
            'transparency_assembly_notices' => $this->pending(SendAssemblyNoticeJob::class)[0],
        ];
        foreach ($jobs as $table => $job) {
            $this->assertStringContainsString('from "'.$table.'"', $this->firstSelectOf($job));
        }
        $this->assertStringContainsString('from "transparency_notice_deliveries"', $this->firstSelectOf($this->pending(DeliverMemberNoticeJob::class)[0]));
    }

    public function test_an_account_that_fails_does_not_leave_the_rest_without_it(): void
    {
        $others = [$this->member(), $this->member()];
        Event::listen(NotificationSending::class, function (NotificationSending $event): void {
            if ($event->notification instanceof MemberNotification && $event->notifiable->id === $this->member->id) {
                throw new RuntimeException('unreachable');
            }
        });
        $this->publishDocument(['title' => 'Para todos']);
        $this->after(10);

        $this->assertSame([], $this->bell());
        foreach ($others as $account) {
            $this->assertCount(1, $this->bell($account));
        }
    }

    public function test_the_switches_are_shown_to_members_only(): void
    {
        $this->assertContains(TransparencyServiceProvider::MAIL_DOCUMENTS, $this->categoriesOf($this->member));
        $this->assertContains(TransparencyServiceProvider::MAIL_ASSEMBLIES, $this->categoriesOf($this->member));

        $stranger = $this->categoriesOf(UserModel::factory()->create());
        $this->assertNotContains(TransparencyServiceProvider::MAIL_DOCUMENTS, $stranger);
        $this->assertNotContains(TransparencyServiceProvider::MAIL_ASSEMBLIES, $stranger);
    }

    /** The first query a job reads with, which has to lock */
    private function firstSelectOf(object $job): string
    {
        $selects = [];
        DB::listen(static function (QueryExecuted $query) use (&$selects): void {
            if (str_starts_with($query->sql, 'select')) {
                $selects[] = $query->sql;
            }
        });
        $this->runJob($job);

        $this->assertStringEndsWith('for update', $selects[0] ?? '');

        return $selects[0];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function publishDocument(array $attributes): TransparencyDocumentModel
    {
        $document = $this->document(['type' => DocumentType::Other->value, ...$attributes]);
        app(PublicationNoticesInterface::class)->published(new Publication(AnnouncedThing::Document, $document->id));

        return $document;
    }

    private function publicationNotice(TransparencyDocumentModel $document): PublicationsNotification
    {
        return new PublicationsNotification('0195f0c8-0000-7000-8000-000000000001', [new Publication(AnnouncedThing::Document, $document->id)]);
    }

    private function wantsMail(bool|MailDelivery $delivery): void
    {
        app(MailPreferenceServiceInterface::class)->update($this->member, [TransparencyServiceProvider::MAIL_DOCUMENTS => $delivery]);
    }

    /**
     * @return list<string>
     */
    private function categoriesOf(UserModel $account): array
    {
        $keys = [];

        foreach (app(MailPreferenceServiceInterface::class)->sectionsFor($account) as $section) {
            foreach ($section->categories as $category) {
                $keys[] = $category->key;
            }
        }

        return $keys;
    }

    /**
     * @return list<SiteNotificationItemDTO>
     */
    private function bell(?UserModel $account = null): array
    {
        return app(SiteNotificationServiceInterface::class)->latest($account ?? $this->member, 10);
    }

    /**
     * @return list<string>
     */
    private function bellTitles(): array
    {
        return array_map(static fn (SiteNotificationItemDTO $row): string => $row->title, $this->bell());
    }

    /**
     * @return list<Email>
     */
    private function mails(): array
    {
        $mails = [];

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        foreach ($transport->messages() as $message) {
            $email = $message->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $email);

            if ($email->getTo()[0]->getAddress() === $this->member->email) {
                $mails[] = $email;
            }
        }

        return $mails;
    }

    private function impersonate(): void
    {
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $this->member, ImpersonationMode::Simulate, 'log-id');
    }
}
