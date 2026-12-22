<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Impersonation\Services\ImpersonationServiceInterface;
use App\Application\Mail\Services\MailCategoryRegistryInterface;
use App\Application\Mail\Services\MailPreferenceServiceInterface;
use App\Application\Mail\Services\MailUnsubscribeLinksInterface;
use App\Application\Services\UserServiceInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Filament\Resources\DocumentRequestResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Notifications\DocumentRequestClosedNotification;
use Modules\Transparency\Notifications\DocumentRequestedNotification;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Preguntar a la junta» (LO 1/2002, arts. 14.2 and 21): members ask the board for a document that is
 * not published or for information, see only their own requests, and the board and the member are told.
 */
final class DocumentRequestsTest extends ModuleTestCase
{
    use BuildsMembers;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        // The notice to the board links to the panel page
        $this->registerOnAdminPanel([DocumentRequestResource::class]);
    }

    /**
     * @return array<string, string>
     */
    private function valid(): array
    {
        return ['document' => 'Acta de la asamblea de 2024', 'purpose' => 'Quiero leer lo que se acordó.'];
    }

    public function test_a_member_asks_and_sees_it_pending_in_the_portal(): void
    {
        Notification::fake();
        $member = $this->member();

        $this->actingAs($member)->post('/transparencia/solicitudes', $this->valid())
            ->assertRedirect(route('transparency.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('transparency_document_requests', [
            'user_id' => $member->id,
            'document' => 'Acta de la asamblea de 2024',
            'status' => 'pending',
        ]);

        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->component('Transparency/Index', false)
            ->has('documentRequests', 1)
            ->where('documentRequests.0.document', 'Acta de la asamblea de 2024')
            ->where('documentRequests.0.status', 'pending')
            ->where('documentRequests.0.response', null)
            ->missing('documentRequests.0.user_id')
            ->where('requestLimits', ['document' => 200, 'purpose' => 1000]));
    }

    public function test_a_signed_in_account_that_is_not_a_member_gets_the_403_and_nothing_is_saved(): void
    {
        $response = $this->actingAs(UserModel::factory()->create())->post('/transparencia/solicitudes', $this->valid());

        $response->assertForbidden();
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $this->assertSame(0, DocumentRequestModel::query()->count());
    }

    public function test_a_visitor_is_sent_to_sign_in(): void
    {
        $this->post('/transparencia/solicitudes', $this->valid())->assertRedirect(route('login'));
        $this->assertSame(0, DocumentRequestModel::query()->count());
    }

    public function test_what_is_needed_is_required_and_both_texts_are_limited(): void
    {
        $member = $this->member();

        $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => '', 'purpose' => ''])
            ->assertSessionHasErrors(['document'])
            ->assertSessionDoesntHaveErrors(['purpose']);
        $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => str_repeat('a', 201), 'purpose' => str_repeat('b', 1001)])
            ->assertSessionHasErrors(['document', 'purpose']);
        // Only invisible characters is empty
        $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => "\u{202E}\u{0007}", 'purpose' => 'x'])
            ->assertSessionHasErrors(['document']);
        $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => "\u{200B}", 'purpose' => "\u{200B}\u{2060}"])
            ->assertSessionHasErrors(['document']);
        $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => "\u{3164}", 'purpose' => "\u{2800}"])
            ->assertSessionHasErrors(['document']);

        $this->assertSame(0, DocumentRequestModel::query()->count());
    }

    /**
     * @return iterable<string, array{array<string, string|null>}>
     */
    public static function withoutDetails(): iterable
    {
        yield 'not sent' => [[]];
        yield 'empty' => [['purpose' => '']];
        yield 'null' => [['purpose' => null]];
        yield 'blanks' => [['purpose' => " \n\t "]];
        yield 'only characters nobody sees' => [['purpose' => "\u{200B}\u{2060}\u{2800}"]];
    }

    /**
     * @param  array<string, string|null>  $details
     */
    #[DataProvider('withoutDetails')]
    public function test_the_details_are_optional(array $details): void
    {
        $manager = $this->manager();
        $member = $this->member(['display_name' => 'Ana']);

        $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => 'Cuánto se gastó en el local', ...$details])
            ->assertRedirect(route('transparency.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $request = DocumentRequestModel::query()->sole();
        $this->assertSame('', $request->purpose);

        $this->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('documentRequests.0.document', 'Cuánto se gastó en el local')
            ->where('documentRequests.0.purpose', null));

        // Neither the mail nor the bell speak of details that are not there
        $notification = DocumentRequestedNotification::forRequest($request);
        $this->assertSame([
            'Ana ha hecho una solicitud a la junta: "Cuánto se gastó en el local".',
            'Puedes leerla y responder por escrito desde el panel.',
        ], array_map(strval(...), $notification->toMail($manager)->introLines));
        $this->assertSame('Ana ha hecho una solicitud a la junta: "Cuánto se gastó en el local"', $notification->toSiteNotification($manager)->title);
    }

    public function test_the_error_of_the_details_names_them_as_the_form_does(): void
    {
        $response = $this->actingAs($this->member())->post('/transparencia/solicitudes', ['document' => 'Acta', 'purpose' => str_repeat('b', 1001)]);

        $response->assertSessionHasErrors(['purpose'])->assertSessionDoesntHaveErrors(['document']);
        $this->assertStringContainsStringIgnoringCase('más detalles', (string) session('errors')?->first('purpose'));
        $this->assertSame(0, DocumentRequestModel::query()->count());
    }

    public function test_the_service_takes_a_request_without_details_and_refuses_one_that_asks_for_nothing(): void
    {
        Notification::fake();
        $service = app(DocumentRequestServiceInterface::class);
        $member = $this->member();

        $id = $service->submit($member->id, 'Presupuesto', null);
        $this->assertNull($service->ownRequests($member->id)[0]->purpose);
        $this->assertSame('', DocumentRequestModel::query()->findOrFail($id)->purpose);

        $this->expectException(\InvalidArgumentException::class);
        $service->submit($member->id, " \u{200B} ", 'Verlo');
    }

    public function test_the_texts_speak_of_requests_to_the_board_not_of_documents_alone(): void
    {
        $member = $this->member();
        $request = $this->pending($member, 'Cuánto se gastó en el local');
        $request->forceFill(['status' => RequestStatus::Granted, 'response' => 'Unos 300 euros.'])->save();
        $closed = DocumentRequestClosedNotification::forRequest($request);

        $this->assertSame('La junta ha atendido tu solicitud "Cuánto se gastó en el local"', $closed->toSiteNotification($member)->title);
        $this->assertSame('La junta ha atendido tu solicitud "Cuánto se gastó en el local".', (string) $closed->toMail($member)->introLines[0]);
        $this->assertSame('Solicitudes a la junta', __('transparency::messages.requests.mail_category.label'));
        $this->assertSame('Solicitud a la junta', __('transparency::messages.requests.subject_type'));
        $this->assertSame('Preguntar a la junta', __('transparency::messages.settings.blocks.requests'));
    }

    public function test_texts_are_stored_as_plain_text_without_controls_or_bidi_marks(): void
    {
        Notification::fake();
        $member = $this->member();

        $this->actingAs($member)->post('/transparencia/solicitudes', [
            'document' => "  <b>Cuentas</b>\u{202E}\n de 2025 ",
            'purpose' => "Revisar\u{0007} las cuentas\r\n\r\n\r\n\r\ncon calma.\u{200F}",
        ])->assertSessionHasNoErrors();

        $stored = DocumentRequestModel::query()->firstOrFail();
        $this->assertSame('<b>Cuentas</b> de 2025', $stored->document);
        $this->assertSame("Revisar las cuentas\n\ncon calma.", $stored->purpose);
    }

    public function test_an_account_is_limited_per_hour_with_the_message_in_the_form_and_the_limit_is_its_own(): void
    {
        Notification::fake();
        $member = $this->member();
        $other = $this->member();

        // Forms sent with errors count for nothing
        for ($i = 0; $i < TransparencyServiceProvider::REQUESTS_PER_HOUR + 2; $i++) {
            $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => '', 'purpose' => ''])
                ->assertSessionHasErrors(['document']);
        }

        for ($i = 0; $i < TransparencyServiceProvider::REQUESTS_PER_HOUR; $i++) {
            $this->actingAs($member)->post('/transparencia/solicitudes', $this->valid())->assertSessionHas('success');
        }

        $this->actingAs($member)->post('/transparencia/solicitudes', $this->valid())
            ->assertRedirect()
            ->assertSessionHasErrors(['document'])
            ->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $this->actingAs($member)->postJson('/transparencia/solicitudes', $this->valid())->assertTooManyRequests();
        $this->assertSame(TransparencyServiceProvider::REQUESTS_PER_HOUR, DocumentRequestModel::query()->where('user_id', $member->id)->count());

        $this->actingAs($other)->post('/transparencia/solicitudes', $this->valid())->assertSessionHas('success');
    }

    public function test_input_that_is_not_text_is_refused_not_a_server_error(): void
    {
        $member = $this->member();

        $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => 5, 'purpose' => ['a']])
            ->assertSessionHasErrors(['document', 'purpose']);
        $this->actingAs($member)->postJson('/transparencia/solicitudes', ['document' => ['x'], 'purpose' => 7])
            ->assertUnprocessable();
        $this->assertSame(0, DocumentRequestModel::query()->count());
    }

    public function test_a_post_is_refused_in_a_read_only_impersonation(): void
    {
        $member = $this->member();
        $admin = UserModel::factory()->admin()->create();
        $this->actingAs($admin);
        app(ImpersonationServiceInterface::class)->start($admin, $member, ImpersonationMode::ReadOnly);

        $this->postJson('/transparencia/solicitudes', $this->valid())
            ->assertForbidden()
            ->assertJsonPath('error', 'impersonation_read_only');
        $this->assertSame(0, DocumentRequestModel::query()->count());
    }

    public function test_a_member_sees_only_their_own_requests_with_state_and_answer(): void
    {
        Notification::fake();
        $service = app(DocumentRequestServiceInterface::class);
        $mine = $this->member();
        $someoneElse = $this->member();
        $manager = $this->manager();
        $closed = $service->submit($mine->id, 'Cuentas 2024', 'Revisarlas');
        $service->submit($someoneElse->id, 'Presupuesto 2026', 'Verlo');
        $service->close($closed, $manager->id, RequestStatus::Granted, 'Publicadas en el portal.');

        $this->actingAs($mine)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->has('documentRequests', 1)
            ->where('documentRequests.0.document', 'Cuentas 2024')
            ->where('documentRequests.0.status', 'granted')
            ->where('documentRequests.0.response', 'Publicadas en el portal.')
            ->missing('documentRequests.0.closed_by'));
    }

    public function test_the_board_is_told_after_a_request(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $plain = $this->member();

        $this->actingAs($this->member())->post('/transparencia/solicitudes', $this->valid())->assertRedirect();

        Notification::assertSentTo($manager, DocumentRequestedNotification::class);
        Notification::assertNotSentTo($plain, DocumentRequestedNotification::class);
    }

    public function test_whoever_manages_the_portal_is_not_told_of_their_own_request(): void
    {
        Notification::fake();
        $asker = $this->manager();
        $other = $this->manager();

        app(DocumentRequestServiceInterface::class)->submit($asker->id, 'Cuentas', 'Verlas');

        Notification::assertSentTo($other, DocumentRequestedNotification::class);
        Notification::assertNotSentTo($asker, DocumentRequestedNotification::class);
    }

    public function test_the_board_notice_names_the_member_as_its_actor_and_is_one_per_request(): void
    {
        $manager = $this->manager();
        $member = $this->member(['display_name' => 'Ana']);
        $first = DocumentRequestedNotification::forRequest($this->pending($member, 'Cuentas'));
        $second = DocumentRequestedNotification::forRequest($this->pending($member, 'Actas'));

        $notice = $first->toSiteNotification($manager);

        $this->assertSame($member->id, $notice->actorId);
        $this->assertStringContainsString('Ana', $notice->title);
        $this->assertStringContainsString('Cuentas', $notice->title);
        $this->assertStringEndsWith('/solicitudes-de-documentacion', $notice->url);
        $this->assertNotSame($notice->groupKey, $second->toSiteNotification($manager)->groupKey);
        $this->assertSame('transparency.request', $first->mailSubject()->type);
        $this->assertNotNull(DocumentRequestModel::query()->where('document', 'Cuentas')->first());
    }

    public function test_the_board_notice_is_dropped_when_it_is_no_longer_needed(): void
    {
        $manager = $this->manager();
        $member = $this->member();
        $request = $this->pending($member, 'Cuentas');
        $notification = DocumentRequestedNotification::forRequest($request);

        $this->assertTrue($notification->shouldSend($manager, 'mail'));
        // The person lost the permission while it waited
        $this->assertFalse($notification->shouldSend($this->member(), 'site'));

        $request->forceFill(['status' => RequestStatus::Granted])->save();
        $this->assertFalse($notification->shouldSend($manager, 'site'));

        $request->delete();
        $this->assertFalse($notification->shouldSend($manager, 'mail'));
    }

    public function test_the_member_notice_is_dropped_when_the_request_is_gone_and_tells_how_it_ended(): void
    {
        $member = $this->member();
        $request = $this->pending($member, 'Cuentas');
        $request->forceFill(['status' => RequestStatus::Rejected, 'response' => 'No.'])->save();
        $notification = DocumentRequestClosedNotification::forRequest($request);

        $notice = $notification->toSiteNotification($member);
        $this->assertStringContainsString('rechazado', $notice->title);
        $this->assertStringContainsString('Cuentas', $notice->title);
        $this->assertSame('/transparencia', $notice->url);
        $this->assertTrue($notification->shouldSend($member, 'mail'));

        $request->delete();
        $this->assertFalse($notification->shouldSend($member, 'site'));
    }

    public function test_notices_are_never_sent_while_impersonating_even_if_queued_before(): void
    {
        $manager = $this->manager();
        $member = $this->member();
        $request = $this->pending($member, 'Cuentas');
        $requested = DocumentRequestedNotification::forRequest($request);
        $closed = DocumentRequestClosedNotification::forRequest($request);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $member, ImpersonationMode::ReadOnly, 'log-id');

        $this->assertFalse($requested->shouldSend($manager, 'site'));
        $this->assertFalse($closed->shouldSend($member, 'site'));
    }

    public function test_closing_marks_the_boards_notices_about_it_as_read(): void
    {
        Notification::fake();
        $service = app(DocumentRequestServiceInterface::class);
        $manager = $this->manager();
        $id = $service->submit($this->member()->id, 'Cuentas', 'Verlas');
        $notices = $this->createMock(SiteNotificationServiceInterface::class);
        $notices->expects($this->once())->method('resolveSubject')
            ->with(TransparencyServiceProvider::MAIL_REQUESTS, 'transparency.request', $id);
        $this->app->instance(SiteNotificationServiceInterface::class, $notices);

        $this->assertTrue(app(DocumentRequestServiceInterface::class)->close($id, $manager->id, RequestStatus::Granted, 'Hecho.'));
    }

    public function test_a_failure_marking_the_notices_never_undoes_the_closing(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $id = app(DocumentRequestServiceInterface::class)->submit($this->member()->id, 'Cuentas', 'Verlas');
        $notices = $this->createStub(SiteNotificationServiceInterface::class);
        $notices->method('resolveSubject')->willThrowException(new RuntimeException('down'));
        $this->app->instance(SiteNotificationServiceInterface::class, $notices);

        $this->assertTrue(app(DocumentRequestServiceInterface::class)->close($id, $manager->id, RequestStatus::Granted, 'Hecho.'));
        $this->assertSame(RequestStatus::Granted, DocumentRequestModel::query()->findOrFail($id)->status);
    }

    public function test_the_portal_lists_at_most_the_fifty_latest_of_the_member(): void
    {
        $member = $this->member();
        for ($i = 0; $i < 55; $i++) {
            $this->pending($member, 'Doc '.$i);
        }

        $this->assertCount(50, app(DocumentRequestServiceInterface::class)->ownRequests($member->id));
    }

    public function test_the_notice_to_the_board_uses_the_public_name_never_the_email_and_escapes_what_was_written(): void
    {
        $manager = $this->manager();
        $member = $this->member(['display_name' => 'Ana', 'email' => 'ana-secret@example.org']);
        $notification = DocumentRequestedNotification::forRequest(DocumentRequestModel::query()->create([
            'user_id' => $member->id,
            'document' => 'Acta [click](https://evil.example)',
            'purpose' => 'x',
            'status' => RequestStatus::Pending,
        ]));

        $mail = $notification->toMail($manager);
        $text = implode("\n", array_map(strval(...), $mail->introLines));

        $this->assertStringContainsString('Ana', $text);
        $this->assertStringNotContainsString('ana-secret@example.org', $text.$mail->subject);
        $this->assertStringContainsString('\\[click\\]', $text);
        $this->assertSame(['mail', 'site'], $notification->via($manager));
        $this->assertSame(TransparencyServiceProvider::MAIL_REQUESTS, $notification->mailCategory());
        $this->assertStringContainsString('/solicitudes-de-documentacion', (string) $mail->actionUrl);
    }

    public function test_closing_a_request_tells_the_member_with_no_text_of_the_answer_or_files(): void
    {
        Notification::fake();
        $service = app(DocumentRequestServiceInterface::class);
        $member = $this->member();
        $manager = $this->manager();
        $id = $service->submit($member->id, 'Cuentas 2024', 'Revisarlas');

        $this->assertTrue($service->close($id, $manager->id, RequestStatus::Rejected, 'Contiene datos personales.'));

        Notification::assertSentTo($member, DocumentRequestClosedNotification::class, function (DocumentRequestClosedNotification $notification) use ($member): bool {
            $mail = $notification->toMail($member);
            $text = implode("\n", array_map(strval(...), $mail->introLines));

            return str_contains($text, 'Cuentas 2024')
                && ! str_contains($text, 'datos personales')
                && $mail->attachments === []
                && $mail->rawAttachments === []
                && str_ends_with((string) $mail->actionUrl, '/transparencia');
        });
        $stored = DocumentRequestModel::query()->findOrFail($id);
        $this->assertSame(RequestStatus::Rejected, $stored->status);
        $this->assertSame($manager->id, $stored->closed_by);
        $this->assertNotNull($stored->closed_at);
    }

    public function test_a_request_is_closed_once_and_with_a_written_answer(): void
    {
        Notification::fake();
        $service = app(DocumentRequestServiceInterface::class);
        $member = $this->member();
        $manager = $this->manager();
        $id = $service->submit($member->id, 'Cuentas 2024', 'Revisarlas');

        $this->assertTrue($service->close($id, $manager->id, RequestStatus::Granted, 'Hecho.'));
        $this->assertFalse($service->close($id, $manager->id, RequestStatus::Rejected, 'Otra vez.'));

        $this->assertSame(RequestStatus::Granted, DocumentRequestModel::query()->findOrFail($id)->status);
        Notification::assertSentToTimes($member, DocumentRequestClosedNotification::class, 1);

        $other = $service->submit($member->id, 'Presupuesto', 'Verlo');
        $this->expectException(\InvalidArgumentException::class);
        $service->close($other, $manager->id, RequestStatus::Granted, "  \u{202E} ");
    }

    public function test_nothing_is_sent_while_impersonating(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $member = $this->member();
        $admin = UserModel::factory()->create();
        $context = app(ImpersonationContext::class);
        $context->activate($admin, $member, ImpersonationMode::Simulate, 'log-id');

        $id = app(DocumentRequestServiceInterface::class)->submit($member->id, 'Cuentas', 'Revisarlas');
        Notification::assertNothingSent();

        $context->clear();
        app(DocumentRequestServiceInterface::class)->close($id, $manager->id, RequestStatus::Granted, 'Hecho.');
        Notification::assertSentTo($member, DocumentRequestClosedNotification::class);

        $other = app(DocumentRequestServiceInterface::class)->submit($member->id, 'Otro', 'Verlo');
        Notification::fake();
        $context->activate($admin, $member, ImpersonationMode::Simulate, 'log-id');
        app(DocumentRequestServiceInterface::class)->close($other, $manager->id, RequestStatus::Granted, 'Hecho.');
        Notification::assertNothingSent();
    }

    private function pending(UserModel $member, string $document): DocumentRequestModel
    {
        return DocumentRequestModel::query()->create([
            'user_id' => $member->id,
            'document' => $document,
            'purpose' => 'Verlo',
            'status' => RequestStatus::Pending,
        ]);
    }

    public function test_the_mail_category_is_optional_with_the_bell_on(): void
    {
        $category = app(MailCategoryRegistryInterface::class)->find(TransparencyServiceProvider::MAIL_REQUESTS);

        $this->assertNotNull($category);
        $this->assertFalse($category->isMandatory());
        $this->assertTrue($category->site);
        $this->assertTrue($category->mail);
    }

    /**
     * Members ask and the board answers: nobody else has any use for the switch, but whoever asked
     * while a member. Managing the portal is enough, without being a member.
     */
    public function test_only_members_and_whoever_manages_the_portal_see_the_switch(): void
    {
        $board = $this->manager();
        app(AuthorizationServiceInterface::class)->removeRole($board, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        $this->assertTrue($this->seesTheSwitch($this->member()));
        $this->assertTrue($this->seesTheSwitch($board->refresh()));
        $this->assertFalse($this->seesTheSwitch(UserModel::factory()->create()));
    }

    /**
     * Somebody who asked while a member and no longer is one is still told of the answer, in the bell
     * and by mail, and the link of that mail still turns it off: it only works for whoever sees the
     * switch.
     */
    public function test_a_former_member_is_told_of_the_answer_and_can_unsubscribe_from_the_mail(): void
    {
        $member = $this->member();
        $manager = $this->manager();
        $request = $this->pending($member, 'Cuentas 2024');
        app(AuthorizationServiceInterface::class)->removeRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);
        $this->assertTrue($this->seesTheSwitch($member->refresh()));
        Event::fake([MessageSent::class]);

        $this->assertTrue(app(DocumentRequestServiceInterface::class)->close($request->id, $manager->id, RequestStatus::Granted, 'Hecho.'));

        $this->assertDatabaseHas('site_notifications', ['user_id' => $member->id, 'category' => TransparencyServiceProvider::MAIL_REQUESTS]);
        Event::assertDispatched(MessageSent::class, static fn (MessageSent $event): bool => $event->message->getTo()[0]->getAddress() === $member->email);

        $links = app(MailUnsubscribeLinksInterface::class);
        $this->get($links->unsubscribeUrl($member->id, TransparencyServiceProvider::MAIL_REQUESTS))->assertOk();
        $this->post($links->oneClickUrl($member->id, TransparencyServiceProvider::MAIL_REQUESTS))->assertSuccessful();
        $category = app(MailCategoryRegistryInterface::class)->find(TransparencyServiceProvider::MAIL_REQUESTS);
        $this->assertNotNull($category);
        $this->assertFalse(app(MailPreferenceServiceInterface::class)->receives($member, $category));
    }

    private function seesTheSwitch(UserModel $user): bool
    {
        foreach (app(MailPreferenceServiceInterface::class)->sectionsFor($user) as $section) {
            foreach ($section->categories as $category) {
                if ($category->key === TransparencyServiceProvider::MAIL_REQUESTS) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * A queued notice (and a failed one, kept for good) is outside what erasing an account reaches
     */
    public function test_queued_notices_never_hold_the_name_or_the_request_in_clear(): void
    {
        $manager = $this->manager();
        $request = $this->pending($this->member(['display_name' => 'Ana Visible']), 'Contrato secreto');
        config(['queue.default' => 'database']);

        $manager->notify(DocumentRequestedNotification::forRequest($request));
        $manager->notify(DocumentRequestClosedNotification::forRequest($request));

        $payloads = DB::table('jobs')->pluck('payload');
        $this->assertGreaterThanOrEqual(2, $payloads->count());
        foreach ($payloads as $payload) {
            $this->assertStringNotContainsString('Ana Visible', (string) $payload);
            $this->assertStringNotContainsString('Contrato secreto', (string) $payload);
        }
    }

    public function test_anonymizing_an_account_deletes_its_requests_and_forgets_it_as_the_one_who_answered(): void
    {
        Notification::fake();
        $service = app(DocumentRequestServiceInterface::class);
        $leaving = $this->manager(role: 'tesoreria');
        $staying = $this->member();
        $own = $service->submit($leaving->id, 'Mis cuentas', 'Verlas');
        $theirs = $service->submit($staying->id, 'Cuentas', 'Verlas');
        $service->close($theirs, $leaving->id, RequestStatus::Granted, 'Hecho.');

        // The real thing, not the event by hand: the requests go when the account is anonymized
        app(UserServiceInterface::class)->anonymize($leaving->id);

        $this->assertNull(DocumentRequestModel::query()->find($own));
        $kept = DocumentRequestModel::query()->findOrFail($theirs);
        $this->assertNull($kept->closed_by);
        $this->assertSame('Hecho.', $kept->response);
    }
}
