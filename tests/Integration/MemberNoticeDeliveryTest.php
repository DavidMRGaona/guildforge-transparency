<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\Mail\Services\MailPreferenceServiceInterface;
use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Application\SiteNotifications\DTOs\SiteNotificationItemDTO;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Application\SiteNotifications\SiteNotificationIcons;
use App\Domain\Authorization\Exceptions\AssociationMembersUnavailableException;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\Mail\Enums\MailDelivery;
use App\Domain\SiteNotifications\Repositories\SiteNotificationRepositoryInterface;
use App\Domain\SiteNotifications\ValueObjects\SiteNotice;
use App\Domain\ValueObjects\UserId;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\Services\AssemblyNoticesInterface;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\PublicationNoticesInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Notices\Jobs\DeliverMemberNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendAssemblyNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Models\AnnouncementModel;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeDeliveryModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Notifications\AssemblyNotification;
use Modules\Transparency\Notifications\MemberNotification;
use Modules\Transparency\Notifications\PublicationsNotification;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\RunsMemberNotices;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * The notices as members get them, through the real channels: the bell, the mail and the daily
 * digest, each asked again when it is delivered.
 */
final class MemberNoticeDeliveryTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use BuildsDocumentTypes;
    use CreatesAssemblies;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;
    use RunsMemberNotices;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    private bool $queueIsDown = false;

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
        $this->removePrivateFileFixtures();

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

    public function test_a_type_of_the_association_is_named_as_written_too(): void
    {
        $this->wantsMail(true);
        $this->publishDocument(['title' => 'Marzo', 'type' => $this->ownType('Acta [pincha](https://malo.example) *ya*', 'Actas')]);
        $this->publishDocument(['title' => 'Abril', 'type' => 'budget', 'fiscal_year' => 2027]);
        $this->after(10);

        [$mail] = $this->mails();
        $html = (string) $mail->getHtmlBody();
        $this->assertStringContainsString('Acta [pincha](https://malo.example) *ya*: Marzo', str_replace('**', '', (string) $mail->getTextBody()));
        $this->assertStringNotContainsString('href="https://malo.example', $html);
        $this->assertStringNotContainsString('<em>ya</em>', $html);
        $this->assertStringContainsString('Presupuesto', $html);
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

    /** Up to ten the portal shows them all, and from eleven on only the most recent */
    #[TestWith([10, '/transparencia'])]
    #[TestWith([11, '/transparencia/documentos?tipo=budget&anio=2019'])]
    public function test_the_notice_of_a_document_leads_to_where_it_is_seen(int $published, string $destination): void
    {
        $this->wantsMail(true);
        $this->archive($published - 1);
        $this->publishDocument(['title' => 'Presupuesto antiguo', 'type' => 'budget', 'document_date' => '2018-12-01', 'fiscal_year' => 2019]);
        $this->after(10);

        $this->assertSame([$destination], $this->bellUrls());
        $this->assertStringContainsString('href="'.e(url($destination)).'"', (string) $this->mails()[0]->getHtmlBody());
        // What the browser opens is the row of the bell
        $row = $this->bell()[0];
        $this->actingAs($this->member)->get('/avisos/'.$row->id)->assertRedirect($destination);

        if ($published > 10) {
            $this->get($destination)->assertInertia(fn (Assert $page): Assert => $page
                ->where('documents.total', 1)
                ->where('documents.years.0.documents.0.title', 'Presupuesto antiguo'));
        }
    }

    public function test_the_daily_digest_leads_there_too(): void
    {
        $this->wantsMail(MailDelivery::Digest);
        $this->archive(10);
        $key = $this->ownType();
        // Without a fiscal year, the one of its date
        $this->publishDocument(['title' => 'Acta antigua', 'type' => $key, 'document_date' => '2016-05-01']);
        $this->after(10);

        $this->assertDatabaseHas('user_mail_digest_items', [
            'user_id' => $this->member->id,
            'url' => route('transparency.documents.index', ['tipo' => $key, 'anio' => 2016]),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     */
    #[DataProvider('publishedTogether')]
    public function test_a_notice_of_several_leads_to_what_they_share(array $documents, bool $rules, string $destination): void
    {
        $this->archive(10);
        array_walk($documents, fn (array $document) => $this->publishDocument($document));

        if ($rules) {
            app(RuleVersionServiceInterface::class)->propose($this->draft(RuleKind::Statutes), new DateTimeImmutable('2027-03-01'));
        }

        $this->after(10);

        $this->assertSame([$destination], $this->bellUrls());
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, bool, string}>
     */
    public static function publishedTogether(): iterable
    {
        $minutes = ['type' => 'minutes', 'document_date' => '2016-05-01'];

        yield 'of the same type' => [[$minutes, [...$minutes, 'document_date' => '2015-05-01']], false, '/transparencia/documentos?tipo=minutes'];
        yield 'of the same type and year' => [[$minutes, [...$minutes, 'document_date' => '2016-02-01']], false, '/transparencia/documentos?tipo=minutes&anio=2016'];
        yield 'of several types' => [[$minutes, ['type' => 'notices']], false, '/transparencia'];
        yield 'with rules' => [[$minutes], true, '/transparencia'];
        yield 'only rules' => [[], true, '/transparencia'];
    }

    /** More of the same type and year than fit in a page, all newer than the one told */
    public function test_one_that_is_not_on_the_first_page_leads_to_its_own(): void
    {
        $this->wantsMail(true);
        $this->publishedMinutes(25, '2016-09-01');
        $this->publishDocument(['title' => 'Acta de mayo', 'type' => 'minutes', 'document_date' => '2016-05-01']);
        $this->after(10);

        $destination = '/transparencia/documentos?tipo=minutes&anio=2016&pagina=2';
        $this->assertSame([$destination], $this->bellUrls());
        $this->assertStringContainsString('Ver en el portal', (string) $this->mails()[0]->getHtmlBody());
        $this->assertStringContainsString('href="'.e(url($destination)).'"', (string) $this->mails()[0]->getHtmlBody());
        $this->actingAs($this->member)->get($destination)->assertInertia(fn (Assert $page): Assert => $page
            ->where('documents.page', 2)
            ->where('documents.years.0.documents.5.title', 'Acta de mayo'));
    }

    public function test_several_spread_over_the_pages_lead_to_the_first(): void
    {
        $this->publishedMinutes(25, '2016-09-01');
        $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-12-01']);
        $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-05-01']);
        $this->after(10);

        $this->assertSame(['/transparencia/documentos?tipo=minutes&anio=2016'], $this->bellUrls());
    }

    public function test_one_of_an_unknown_type_leads_to_the_other_documents(): void
    {
        $this->archive(10);
        $this->publishDocument(['title' => 'Huérfano', 'type' => 'own_gone', 'document_date' => '2016-05-01']);
        $this->after(10);

        [$destination] = $this->bellUrls();
        $this->assertSame('/transparencia/documentos?tipo=other&anio=2016', $destination);
        $this->actingAs($this->member)->get($destination)
            ->assertInertia(fn (Assert $page): Assert => $page->where('documents.years.0.documents.0.title', 'Huérfano'));
    }

    public function test_with_the_block_hidden_after_it_was_told_the_notice_opens_the_portal(): void
    {
        $this->archive(10);
        $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-05-01']);
        $this->after(10);
        config(['modules.settings.transparency.show_documents' => false]);

        $this->actingAs($this->member)->followingRedirects()->get('/avisos/'.$this->bell()[0]->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/Index', false));
    }

    public function test_one_taken_down_meanwhile_does_not_count_for_the_destination(): void
    {
        $this->archive(11);
        $minutes = $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-05-01']);
        $gone = $this->publishDocument(['type' => 'notices']);
        $gone->update(['status' => DocumentStatus::Draft]);
        $this->after(10);

        $this->assertSame(['/transparencia/documentos?tipo=minutes&anio=2016'], $this->bellUrls());
        $this->assertSame(DocumentStatus::Published, $minutes->refresh()->status);
    }

    /**
     * Unread, a second notice joins the first one's row, which leads to what both share
     *
     * @param  array<string, mixed>  $second
     */
    #[TestWith([['type' => 'minutes', 'document_date' => '2016-09-01'], '/transparencia/documentos?tipo=minutes&anio=2016'])]
    #[TestWith([['type' => 'minutes', 'document_date' => '2012-09-01'], '/transparencia/documentos?tipo=minutes'])]
    #[TestWith([['type' => 'notices', 'document_date' => '2016-09-01'], '/transparencia'])]
    public function test_the_row_that_gathers_several_notices_leads_to_what_they_share(array $second, string $destination): void
    {
        $this->archive(10);
        $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-05-01']);
        $this->after(10);
        $this->publishDocument($second);
        $this->after(10);
        $this->assertSame([$destination], $this->bellUrls());

        // A third one narrows nothing that was already wide
        $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-06-01']);
        $this->after(10);
        $this->assertSame([$destination], $this->bellUrls());

        // Read, the next one starts a row of its own
        app(SiteNotificationServiceInterface::class)->markAllRead($this->member);
        $this->publishDocument(['type' => 'budget', 'fiscal_year' => 2014]);
        $this->after(10);
        $this->assertSame('/transparencia/documentos?tipo=budget&anio=2014', $this->bellUrls()[0]);
    }

    public function test_a_row_from_before_that_led_to_the_portal_still_does(): void
    {
        $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-05-01']);
        $this->after(10);
        $this->archive(10);
        $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-05-02']);
        $this->after(10);

        $this->assertSame(['/transparencia'], $this->bellUrls());
    }

    /** The core still joins them, so the row could not say what only the newest one is about */
    #[TestWith([99, '/transparencia/documentos?tipo=notices&anio=2016'])]
    #[TestWith([100, '/transparencia'])]
    public function test_a_row_that_may_be_beyond_the_ones_looked_through_leads_to_the_portal(int $newer, string $destination): void
    {
        $this->archive(10);

        for ($i = 0; $i < $newer; $i++) {
            app(SiteNotificationRepositoryInterface::class)->deliver(UserId::fromString($this->member->id), new SiteNotice('core.site-news', 'Una novedad', '/eventos'));
        }

        $this->publishDocument(['type' => 'notices', 'document_date' => '2016-05-01']);
        $this->after(10);

        $this->assertSame($destination, $this->bellUrls()[0]);
    }

    public function test_the_bell_that_cannot_be_read_costs_no_notice(): void
    {
        $this->archive(10);
        $this->publishDocument(['type' => 'minutes', 'document_date' => '2016-05-01']);
        $bell = Mockery::mock(SiteNotificationServiceInterface::class);
        $bell->shouldReceive('latest')->andThrow(new RuntimeException('No bell'));
        $this->app->instance(SiteNotificationServiceInterface::class, $bell);
        $this->after(10);

        $this->assertDatabaseHas('site_notifications', ['user_id' => $this->member->id, 'url' => '/transparencia']);
    }

    public function test_a_destination_that_cannot_be_worked_out_is_the_portal_and_costs_no_notice(): void
    {
        $this->wantsMail(true);
        $this->archive(10);
        $this->publishDocument(['title' => 'Acta secreta', 'type' => 'minutes', 'document_date' => '2016-05-01']);
        $documents = Mockery::mock(PublishedDocumentsInterface::class);
        $documents->shouldReceive('searchFor')->andThrow(new RuntimeException('Acta secreta'));
        $this->app->instance(PublishedDocumentsInterface::class, $documents);
        $log = Log::spy();
        $this->after(10);

        $this->assertSame(['/transparencia'], $this->bellUrls());
        $this->assertStringContainsString('href="'.route('transparency.index').'"', (string) $this->mails()[0]->getHtmlBody());
        // Once a day, with the class of the exception and never what it says
        $log->shouldHaveReceived('warning')->once()->withArgs(static fn (string $message, array $context): bool => ($context['exception'] ?? null) === RuntimeException::class
            && ! str_contains($message.json_encode($context), 'secreta'));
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

    public function test_what_is_unpublished_or_withdrawn_leaves_the_bell_and_the_digest_and_tells_again_when_corrected(): void
    {
        $this->wantsMail(MailDelivery::Digest);
        $id = $this->createDocument();
        $this->after(10);
        $version = $this->proposed(RuleKind::Statutes, '2027-03-01');
        $this->after(10);
        $this->assertDatabaseCount('user_mail_digest_items', 2);

        $this->unpublish($id);
        $this->assertDatabaseCount('user_mail_digest_items', 1);
        app(RuleVersionServiceInterface::class)->withdraw($version);
        $this->assertDatabaseCount('user_mail_digest_items', 0);
        $this->assertSame([], $this->bell());
        $this->after(60);
        $this->assertSame([], $this->bell());

        app(DocumentServiceInterface::class)->update($id, $this->documentData(DocumentStatus::Published));
        app(RuleVersionServiceInterface::class)->propose($version, new DateTimeImmutable('2027-03-01'));
        $this->after(10);
        $this->assertSame(['2 novedades en el portal de transparencia'], $this->bellTitles());
        $this->assertDatabaseCount('user_mail_digest_items', 1);
    }

    #[DataProvider('waysToTakeOneAway')]
    public function test_taking_one_away_from_a_recent_notice_tells_again_of_the_others(bool $delete): void
    {
        $this->wantsMail(MailDelivery::Digest);
        app(PublicationNoticesInterface::class)->published(new Publication(AnnouncedThing::Document, $this->document(['title' => 'Sin avisar'])->id), silently: true);
        $id = $this->createDocument();
        $this->publishDocument(['title' => 'Acta de marzo']);
        $this->after(10);
        $this->assertSame(['2 novedades en el portal de transparencia'], $this->bellTitles());

        $this->after(48 * 60 - 1);
        $delete ? app(DocumentServiceInterface::class)->delete($id) : $this->unpublish($id);
        $this->assertSame([], $this->bell());
        $this->assertDatabaseCount('user_mail_digest_items', 0);

        $this->after(9);
        $this->assertSame([], $this->bell());
        $this->after(1);
        $this->assertSame(['Nuevo en el portal de transparencia: Acta de marzo'], $this->bellTitles());
        $this->assertDatabaseCount('user_mail_digest_items', 1);
    }

    #[DataProvider('waysToTakeOneAway')]
    public function test_taking_one_away_from_an_old_notice_tells_nothing_again(bool $delete): void
    {
        $id = $this->createDocument();
        $this->publishDocument(['title' => 'Acta de marzo']);
        $this->after(10);

        $this->after(48 * 60);
        $delete ? app(DocumentServiceInterface::class)->delete($id) : $this->unpublish($id);
        $this->assertSame([], $this->bell());

        if (! $delete) {
            app(DocumentServiceInterface::class)->update($id, $this->documentData(DocumentStatus::Published));
        }
        $this->after(60);
        $this->assertSame([], $this->bell());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function waysToTakeOneAway(): iterable
    {
        yield 'unpublished' => [false];
        yield 'deleted' => [true];
    }

    public function test_a_notice_taken_back_reaches_nobody_else(): void
    {
        $id = $this->createDocument();
        $other = $this->publishDocument(['title' => 'Acta de marzo']);
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        foreach ($this->pending(SendPublicationNoticeJob::class) as $job) {
            $this->runJob($job);
        }
        $delivery = NoticeDeliveryModel::query()->sole();
        // Queued for an account already, not delivered yet
        $queued = PublicationsNotification::fromContent($delivery->id, $delivery->content);
        $this->assertTrue($queued->shouldSend($this->member, 'mail'));

        $this->unpublish($id);

        $this->assertDatabaseCount('transparency_notice_deliveries', 0);
        $this->assertFalse($queued->shouldSend($this->member, 'mail'));
        $this->runDeliveries();
        $this->assertSame([], $this->bell());

        $this->after(10);
        $this->assertSame(['Nuevo en el portal de transparencia: Acta de marzo'], $this->bellTitles());
        app(DocumentServiceInterface::class)->delete($other->id);
        $this->assertSame([], $this->bell());
    }

    public function test_hiding_the_block_leaves_the_notices_already_delivered(): void
    {
        $this->publishDocument(['title' => 'Acta']);
        $this->after(10);

        config(['modules.settings.transparency.show_documents' => false]);

        $this->assertCount(1, $this->bell());
    }

    public function test_a_batch_that_could_not_be_queued_is_not_taken_as_delivered(): void
    {
        $this->publishDocument(['title' => 'Con corte']);
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        $this->runJob($this->pending(SendPublicationNoticeJob::class)[0]);
        [$job] = $this->pending(DeliverMemberNoticeJob::class);
        $this->queueIsDown = true;
        Event::listen(NotificationSending::class, function (NotificationSending $event): void {
            if ($this->queueIsDown && $event->notification instanceof MemberNotification) {
                throw new RuntimeException('the queue is down');
            }
        });

        try {
            $this->runJob($job);
            $this->fail('A batch nobody got was taken as delivered');
        } catch (RuntimeException $exception) {
            $this->assertSame('the queue is down', $exception->getMessage());
        }
        $this->assertDatabaseHas('transparency_notice_deliveries', ['id' => $job->noticeId, 'delivered_through' => null]);

        $this->queueIsDown = false;
        $this->runJob($job);
        $this->assertCount(1, $this->bell());
        $this->assertDatabaseCount('transparency_notice_deliveries', 0);
    }

    public function test_what_a_batch_queued_is_undone_with_its_cursor(): void
    {
        config(['queue.default' => 'database']);
        $this->publishDocument(['title' => 'Con corte']);
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        $this->runJob($this->pending(SendPublicationNoticeJob::class)[0]);
        [$job] = $this->pending(DeliverMemberNoticeJob::class);
        $queued = 0;
        $deliveries = DB::table('jobs')->where('payload', 'like', '%PublicationsNotification%');
        NoticeDeliveryModel::deleting(static function () use (&$queued, $deliveries): never {
            $queued = $deliveries->count();

            throw new RuntimeException('cut before moving on');
        });

        try {
            $this->runJob($job);
            $this->fail('The cut went unnoticed');
        } catch (RuntimeException $exception) {
            $this->assertSame('cut before moving on', $exception->getMessage());
        }

        $this->assertSame(2, $queued, 'The mail and the bell of the member');
        $this->assertSame(0, $deliveries->count());
        $this->assertDatabaseHas('transparency_notice_deliveries', ['id' => $job->noticeId, 'delivered_through' => null]);
    }

    public function test_a_late_notice_gives_the_assembly_as_it_is_now(): void
    {
        $assembly = $this->assembly();
        $late = new AssemblyNotification($assembly->id, AssemblyNoticeKind::Called);

        // Told by another notice, or by none: either way this one never gives the old date
        app(AssemblyNoticesInterface::class)->silently(fn (): bool => $assembly->update(['held_at' => '2027-03-08 18:00:00', 'place' => 'Biblioteca']));

        $this->assertTrue($late->shouldSend($this->member, 'mail'));
        $text = strip_tags((string) $late->toMail($this->member)->render());
        $this->assertStringContainsString('08/03/2027 19:00', $text);
        $this->assertStringContainsString('Biblioteca', $text);
        $this->assertStringNotContainsString('01/03/2027', $text);
    }

    public function test_a_late_change_counts_from_what_members_knew_to_what_it_is_now(): void
    {
        $assembly = $this->assembly();
        $late = new AssemblyNotification($assembly->id, AssemblyNoticeKind::Changed, $assembly->plan()->told());

        $assembly->update(['held_at' => '2027-03-08 18:00:00']);
        $assembly->update(['held_at' => '2027-03-15 18:00:00']);
        $this->assertTrue($late->shouldSend($this->member, 'mail'));
        $this->assertSame('Fecha y hora: 01/03/2027 19:00 → 15/03/2027 19:00', $late->toSiteNotification($this->member)?->body);

        // Put back as they knew it: there is nothing to tell
        $assembly->update(['held_at' => '2027-03-01 18:00:00']);
        $this->assertFalse($late->shouldSend($this->member, 'mail'));
    }

    public function test_the_link_to_attend_online_never_reaches_the_queue(): void
    {
        $assembly = $this->assembly(['online_url' => 'https://meet.example.org/uno']);
        $this->after(10);
        $assembly->update(['online_url' => 'https://meet.example.org/dos']);
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        foreach ($this->pending(SendAssemblyNoticeJob::class) as $job) {
            $this->assertStringNotContainsString('meet.example', serialize($job));
            $this->runJob($job);
        }

        $content = NoticeDeliveryModel::query()->sole()->content;
        $this->assertStringNotContainsString('meet.example', json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).serialize(AssemblyNotification::fromContent($content)));

        $this->runDeliveries();
        $this->assertSame('Enlace para asistir en línea: ha cambiado', $this->bell()[0]->body);
    }

    public function test_whoever_muted_an_assembly_hears_nothing_when_it_is_deleted(): void
    {
        $assembly = $this->assembly();
        $this->after(10);
        $this->assertCount(1, $this->mails());
        app(MailSubjectMuteServiceInterface::class)->mute($this->member, new MailSubjectDTO(AssemblyNotification::SUBJECT, $assembly->id, 'Asamblea'));

        $assembly->delete();
        $this->after(10);

        $this->assertCount(1, $this->mails());
        $this->assertSame([], $this->bell());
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

    public function test_the_mails_name_the_second_call_and_leave_no_empty_line_without_one(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-01 18:30:00']);
        $this->after(10);
        $assembly->update(['second_call_at' => null]);
        $this->after(10);
        $assembly->update(['place' => 'Biblioteca']);
        $this->after(10);

        [$called, $changed, $later] = array_map(static fn (Email $mail): string => (string) $mail->getTextBody(), $this->mails());
        $this->assertStringContainsString('Segunda convocatoria:** 19:30', $called);
        $this->assertLessThan(strpos($called, 'Lugar:'), strpos($called, 'Segunda convocatoria:'));
        $this->assertStringContainsString('Segunda convocatoria:** 19:30 → ninguna', $changed);
        $this->assertStringNotContainsString('Segunda convocatoria', $later);
    }

    public function test_a_late_change_is_delivered_until_the_last_call_starts(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $late = new AssemblyNotification($assembly->id, AssemblyNoticeKind::Changed, $assembly->plan()->told());
        $assembly->update(['second_call_at' => null]);

        Carbon::setTestNow(Carbon::parse('2027-03-02 17:59:00', 'UTC'));
        $this->assertTrue($late->shouldSend($this->member, 'mail'));
        Carbon::setTestNow(Carbon::parse('2027-03-02 18:00:00', 'UTC'));
        $this->assertFalse($late->shouldSend($this->member, 'mail'));
    }

    public function test_a_change_kept_before_there_were_second_calls_still_goes_out(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $content = (new AssemblyNotification($assembly->id, AssemblyNoticeKind::Changed, $assembly->plan()->told()))->content();
        $this->assertIsArray($content['known']);
        $this->assertEquals($assembly->plan()->told(), AssemblyNotification::fromContent($content)->known);

        unset($content['known']['second_call_at']);
        $notice = AssemblyNotification::fromContent($content);

        $this->assertNull($notice->known?->secondCallAt);
        $this->assertTrue($notice->stillStands());
        $this->assertSame('Segunda convocatoria: ninguna → 02/03/2027 19:00', $notice->toSiteNotification($this->member)?->body);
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

    public function test_a_block_shown_again_tells_the_next_change_from_what_members_read_there(): void
    {
        config(['modules.settings.transparency.show_assembly' => false]);
        $assembly = $this->assembly();
        $this->after(10);

        config(['modules.settings.transparency.show_assembly' => true]);
        $assembly->update(['place' => 'Biblioteca']);
        $this->after(10);

        $this->assertSame('Lugar: Local social → Biblioteca', $this->bell()[0]->body);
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
        $notice = AssemblyNotification::fromContent(NoticeDeliveryModel::query()->sole()->content);
        $this->assertTrue($notice->shouldSend($this->member, 'mail'));

        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->assertFalse($notice->shouldSend($this->member, 'mail'));

        $assembly->update(['status' => AssemblyStatus::Called]);
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:00:00', 'UTC'));
        $this->assertFalse($notice->shouldSend($this->member, 'mail'));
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

    /** Through the service, published */
    private function createDocument(): string
    {
        return app(DocumentServiceInterface::class)->create($this->documentData(DocumentStatus::Published), $this->pdfFixture());
    }

    private function unpublish(string $id): void
    {
        app(DocumentServiceInterface::class)->update($id, $this->documentData(DocumentStatus::Draft));
    }

    private function documentData(DocumentStatus $status): DocumentDataDTO
    {
        return DocumentDataDTO::fromInput('Presupuesto', self::platformType(DocumentType::Other), '2026-12-15', null, '', $status, 2027);
    }

    private function publicationNotice(TransparencyDocumentModel $document): PublicationsNotification
    {
        $announcement = AnnouncementModel::query()->create([
            'subject_type' => AnnouncedThing::Document,
            'subject_id' => $document->id,
            'notice_id' => '0195f0c8-0000-7000-8000-000000000001',
            'announced_at' => now(),
        ]);

        return new PublicationsNotification((string) $announcement->notice_id, [$announcement->publication()]);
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
    private function bellUrls(): array
    {
        return array_map(static fn (SiteNotificationItemDTO $row): string => $row->url, $this->bell());
    }

    /** Documents published without telling anybody, of this year and of other types than those told */
    private function archive(int $howMany): void
    {
        for ($i = 0; $i < $howMany; $i++) {
            $this->document(['type' => DocumentType::Other->value, 'document_date' => '2026-12-01']);
        }
    }

    private function publishedMinutes(int $howMany, string $date): void
    {
        for ($i = 0; $i < $howMany; $i++) {
            $this->document(['type' => 'minutes', 'document_date' => $date]);
        }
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
