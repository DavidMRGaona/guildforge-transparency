<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Filament\Actions\RowDetailsAction;
use App\Filament\Support\PanelNavigationGroup;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Filament\Resources\DocumentRequestResource;
use Modules\Transparency\Filament\Resources\DocumentRequestResource\Pages\ListDocumentRequests;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Notifications\DocumentRequestClosedNotification;
use Modules\Transparency\Policies\DocumentRequestPolicy;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asociación → Transparencia → Solicitudes»: the board reads and closes the
 * requests with `transparency.manage`; nobody creates, edits or deletes them in the panel.
 */
final class DocumentRequestResourceTest extends ModuleTestCase
{
    use AssertsGlobalSearchConvention;
    use BuildsMembers;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([TransparencyDocumentResource::class, DocumentRequestResource::class]);
    }

    private function request(UserModel $member, string $document = 'Cuentas 2024'): DocumentRequestModel
    {
        return DocumentRequestModel::query()->findOrFail(
            app(DocumentRequestServiceInterface::class)->submit($member->id, $document, 'Revisarlas'),
        );
    }

    public function test_it_is_a_child_of_transparency_in_the_association_group_and_the_provider_registers_its_policy(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), DocumentRequestResource::getNavigationGroup());
        // The parent's own text and group, so they can never drift apart
        $this->assertSame(TransparencyDocumentResource::getNavigationLabel(), DocumentRequestResource::getNavigationParentItem());
        $this->assertSame(TransparencyDocumentResource::getNavigationGroup(), DocumentRequestResource::getNavigationGroup());
        // Short, so the badge leaves it room; the page keeps the whole name
        $this->assertSame('Solicitudes', DocumentRequestResource::getNavigationLabel());
        $this->assertSame('solicitudes a la junta', DocumentRequestResource::getPluralModelLabel());
        // Last of the siblings under «Transparencia»: rules 10, board 20, assemblies 30, grants 40, requests 50
        $this->assertSame(50, DocumentRequestResource::getNavigationSort());
        $this->assertSame(
            DocumentRequestPolicy::class,
            new TransparencyServiceProvider($this->app)->registerPolicies()[DocumentRequestModel::class] ?? null,
        );
    }

    public function test_it_declares_how_the_panel_search_finds_it(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Transparency\\');
    }

    public function test_only_who_manages_the_portal_sees_it_and_nobody_writes_requests(): void
    {
        $this->actingAs($this->member());
        $this->assertFalse(DocumentRequestResource::canAccess());

        $this->actingAs($this->manager());
        $this->assertTrue(DocumentRequestResource::canAccess());
        $this->assertFalse(DocumentRequestResource::canCreate());
        $record = $this->request($this->member());
        $this->assertFalse(DocumentRequestResource::canEdit($record));
        $this->assertFalse(DocumentRequestResource::canDelete($record));
    }

    public function test_the_badge_counts_pending_requests_only(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $this->actingAs($manager);
        $this->assertNull(DocumentRequestResource::getNavigationBadge());

        $first = $this->request($this->member());
        $this->request($this->member());
        $this->assertSame('2', DocumentRequestResource::getNavigationBadge());

        app(DocumentRequestServiceInterface::class)->close($first->id, $manager->id, RequestStatus::Granted, 'Hecho.');
        $this->assertSame('1', DocumentRequestResource::getNavigationBadge());

        $this->actingAs($this->member());
        $this->assertNull(DocumentRequestResource::getNavigationBadge());
    }

    public function test_the_list_names_who_asked_by_public_name_and_never_by_email(): void
    {
        $this->actingAs($this->manager());
        $this->request($this->member(['display_name' => 'Ana Pérez', 'email' => 'ana-secret@example.org']));

        Livewire::test(ListDocumentRequests::class)
            ->assertSee('Ana Pérez')
            ->assertSee('Cuentas 2024')
            ->assertDontSee('ana-secret@example.org');
    }

    public function test_the_list_filters_by_status_and_searches_by_document_and_by_who_asked(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $this->actingAs($manager);
        $pending = $this->request($this->member(['display_name' => 'Berta']), 'Presupuesto 2026');
        $closed = $this->request($this->member(['display_name' => 'Carlos']), 'Actas 2023');
        app(DocumentRequestServiceInterface::class)->close($closed->id, $manager->id, RequestStatus::Rejected, 'No procede.');

        Livewire::test(ListDocumentRequests::class)
            ->assertCanSeeTableRecords([$pending, $closed])
            ->filterTable('status', 'pending')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$closed])
            ->removeTableFilters()
            ->searchTable('Actas')
            ->assertCanSeeTableRecords([$closed])
            ->assertCanNotSeeTableRecords([$pending])
            ->searchTable('Berta')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$closed]);
    }

    public function test_granting_needs_a_written_answer_closes_it_and_tells_the_member(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $member = $this->member();
        $record = $this->request($member);
        $this->actingAs($manager);

        Livewire::test(ListDocumentRequests::class)
            ->callTableAction(DocumentRequestResource::GRANT_ACTION, $record, ['response' => '', 'confirmation' => true])
            ->assertHasTableActionErrors(['response' => 'required']);
        $this->assertSame(RequestStatus::Pending, $record->refresh()->status);

        Livewire::test(ListDocumentRequests::class)
            ->callTableAction(DocumentRequestResource::GRANT_ACTION, $record, ['response' => 'Publicada en el portal.', 'confirmation' => true])
            ->assertHasNoTableActionErrors();

        $record->refresh();
        $this->assertSame(RequestStatus::Granted, $record->status);
        $this->assertSame('Publicada en el portal.', $record->response);
        $this->assertSame($manager->id, $record->closed_by);
        Notification::assertSentTo($member, DocumentRequestClosedNotification::class);
    }

    /**
     * An answer is for good: the dialog says so and asks for a ticked box, checked on the server.
     */
    #[DataProvider('closingActions')]
    public function test_closing_says_it_cannot_be_undone_and_asks_for_the_box(string $action): void
    {
        Notification::fake();
        $record = $this->request($member = $this->member());
        $this->actingAs($this->manager());

        $list = Livewire::test(ListDocumentRequests::class)->mountTableAction($action, $record)->instance();
        $this->assertInstanceOf(ListDocumentRequests::class, $list);
        $description = $list->getMountedAction()?->getModalDescription();
        $this->assertIsString($description);
        $this->assertStringContainsString('no se puede cambiar', $description);
        $this->assertStringContainsString('Quien ya no sea socio la recibe por correo', $description);

        foreach ([[], ['confirmation' => false]] as $unticked) {
            Livewire::test(ListDocumentRequests::class)
                ->callTableAction($action, $record, ['response' => 'Hecho.', ...$unticked])
                ->assertHasTableActionErrors(['confirmation' => 'accepted']);
        }

        $this->assertSame(RequestStatus::Pending, $record->refresh()->status);
        Notification::assertNotSentTo($member, DocumentRequestClosedNotification::class);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function closingActions(): iterable
    {
        yield 'granting' => [DocumentRequestResource::GRANT_ACTION];
        yield 'rejecting' => [DocumentRequestResource::REJECT_ACTION];
    }

    public function test_the_dialog_says_it_is_for_good_in_english_too(): void
    {
        foreach (['close_description', 'confirmation'] as $key) {
            $text = (string) __('transparency::messages.requests.panel.actions.'.$key, [], 'en');

            $this->assertStringContainsString('the answer cannot be changed nor the request opened again', $text);
        }
        $this->assertStringContainsString('no longer a member gets it by email', (string) __('transparency::messages.requests.panel.actions.close_description', [], 'en'));
    }

    public function test_rejecting_closes_it_with_the_reason(): void
    {
        Notification::fake();
        $record = $this->request($this->member());
        $this->actingAs($this->manager());

        Livewire::test(ListDocumentRequests::class)
            ->callTableAction(DocumentRequestResource::REJECT_ACTION, $record, ['response' => 'Contiene datos personales.', 'confirmation' => true])
            ->assertHasNoTableActionErrors();

        $this->assertSame(RequestStatus::Rejected, $record->refresh()->status);
        $this->assertSame('Contiene datos personales.', $record->response);
    }

    public function test_a_closed_request_offers_no_more_closing_actions(): void
    {
        Notification::fake();
        $manager = $this->manager();
        $record = $this->request($this->member());
        app(DocumentRequestServiceInterface::class)->close($record->id, $manager->id, RequestStatus::Granted, 'Hecho.');
        $this->actingAs($manager);

        Livewire::test(ListDocumentRequests::class)
            ->assertTableActionHidden(DocumentRequestResource::GRANT_ACTION, $record)
            ->assertTableActionHidden(DocumentRequestResource::REJECT_ACTION, $record);
    }

    public function test_it_fits_small_screens_with_one_menu_details_and_hidden_columns(): void
    {
        $this->actingAs($this->manager());
        $list = Livewire::test(ListDocumentRequests::class)->instance();
        $this->assertInstanceOf(ListDocumentRequests::class, $list);
        $table = $list->getTable();

        $actions = $table->getActions();
        $this->assertCount(1, $actions);
        $menu = $actions[0] ?? null;
        $this->assertInstanceOf(ActionGroup::class, $menu);
        $this->assertSame(
            [RowDetailsAction::NAME, DocumentRequestResource::GRANT_ACTION, DocumentRequestResource::REJECT_ACTION],
            array_map(static fn (object $action): ?string => $action instanceof Action ? $action->getName() : null, $menu->getActions()),
        );

        $visibleFrom = [];
        foreach ($table->getColumns() as $column) {
            $visibleFrom[$column->getName()] = $column->getVisibleFrom();
        }
        // The document, its state and the main column stay on phones; the rest come from wider screens
        $this->assertNull($visibleFrom['document']);
        $this->assertNull($visibleFrom['status']);
        $this->assertSame('md', $visibleFrom['requester']);
        $this->assertSame('xl', $visibleFrom['created_at']);
        $this->assertSame('2xl', $visibleFrom['purpose']);
        $document = $table->getColumn('document');
        $this->assertInstanceOf(TextColumn::class, $document);
        $this->assertTrue($document->canWrap());
    }

    public function test_the_details_of_a_request_say_so_when_its_member_gave_none(): void
    {
        Notification::fake();
        $member = $this->member();
        $service = app(DocumentRequestServiceInterface::class);
        $with = $service->submit($member->id, 'Acta de 2024', 'Quiero leer lo que se acordó');
        $without = $service->submit($member->id, 'Cuánto se gastó en el local', null);
        $this->actingAs($this->manager());
        $list = Livewire::test(ListDocumentRequests::class)->instance();
        $this->assertInstanceOf(ListDocumentRequests::class, $list);

        $details = static function (string $id) use ($list): array {
            $entries = RowDetailsAction::entries($list->getTable(), DocumentRequestModel::query()->findOrFail($id));

            return array_column(array_map(static fn (array $entry): array => [...$entry, 'text' => trim(strip_tags($entry['html']->toHtml()))], $entries), 'text', 'label');
        };

        $this->assertSame('Quiero leer lo que se acordó', $details($with)['Más detalles']);
        $this->assertSame('No ha dado más detalles', $details($without)['Más detalles']);
        $this->assertSame('Cuánto se gastó en el local', $details($without)['Qué necesita']);
    }

    public function test_closing_is_refused_in_a_read_only_impersonation(): void
    {
        Notification::fake();
        $record = $this->request($this->member());
        $manager = $this->manager();
        $this->actingAs($manager);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::ReadOnly, 'log-id');

        Livewire::test(ListDocumentRequests::class)
            ->callTableAction(DocumentRequestResource::GRANT_ACTION, $record, ['response' => 'Hecho.', 'confirmation' => true]);

        $this->assertSame(RequestStatus::Pending, $record->refresh()->status);
    }

    public function test_an_answer_made_only_of_invisible_characters_is_a_form_error_not_a_server_error(): void
    {
        $record = $this->request($this->member());
        $this->actingAs($this->manager());

        Livewire::test(ListDocumentRequests::class)
            ->callTableAction(DocumentRequestResource::GRANT_ACTION, $record, ['response' => "\u{202E}\u{0007}\u{200F}", 'confirmation' => true])
            ->assertHasTableActionErrors(['response']);

        $this->assertSame(RequestStatus::Pending, $record->refresh()->status);
    }

    public function test_searching_who_asked_ignores_case_and_takes_wildcards_literally(): void
    {
        $this->actingAs($this->manager());
        $ana = $this->request($this->member(['display_name' => 'Ana_Pérez']), 'Uno');
        $other = $this->request($this->member(['display_name' => 'AnaXPérez']), 'Dos');

        Livewire::test(ListDocumentRequests::class)
            ->searchTable('ANA_pé')
            ->assertCanSeeTableRecords([$ana])
            ->assertCanNotSeeTableRecords([$other])
            ->searchTable('%')
            ->assertCanNotSeeTableRecords([$ana, $other]);
    }

    public function test_closing_a_request_that_was_deleted_meanwhile_says_so(): void
    {
        Notification::fake();
        $record = $this->request($this->member());
        $this->actingAs($this->manager());

        // The member is anonymized (and the request goes) while the board writes the answer
        $service = $this->createStub(DocumentRequestServiceInterface::class);
        $service->method('close')->willReturnCallback(static function () use ($record): bool {
            $record->delete();

            return false;
        });
        $this->app->instance(DocumentRequestServiceInterface::class, $service);

        Livewire::test(ListDocumentRequests::class)
            ->callTableAction(DocumentRequestResource::GRANT_ACTION, $record, ['response' => 'Hecho.', 'confirmation' => true])
            ->assertNotified(__('transparency::messages.requests.panel.actions.gone'));
    }
}
