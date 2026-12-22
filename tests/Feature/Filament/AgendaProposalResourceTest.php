<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Filament\Actions\RowDetailsAction;
use App\Filament\Support\PanelNavigationGroup;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Filament\Resources\AgendaProposalResource;
use Modules\Transparency\Filament\Resources\AgendaProposalResource\Pages\ListAgendaProposals;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Notifications\AgendaProposalClosedNotification;
use Modules\Transparency\Policies\AgendaProposalPolicy;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\SuggestsAgendaItems;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asociación → Transparencia → Propuestas para el orden del día»: the board reads and closes them
 * with `transparency.manage`; nobody creates, edits or deletes them in the panel.
 */
final class AgendaProposalResourceTest extends ModuleTestCase
{
    use AssertsGlobalSearchConvention;
    use BuildsMembers;
    use CreatesAssemblies;
    use InteractsWithModulePanel;
    use SuggestsAgendaItems;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
        $this->registerOnAdminPanel([TransparencyDocumentResource::class, AgendaProposalResource::class]);
    }

    public function test_it_sits_under_transparency_after_the_requests_with_its_policy(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), AgendaProposalResource::getNavigationGroup());
        $this->assertSame(TransparencyDocumentResource::getNavigationLabel(), AgendaProposalResource::getNavigationParentItem());
        // Short, so the badge does not cut it; the page says it whole
        $this->assertSame('Propuestas', AgendaProposalResource::getNavigationLabel());
        $this->assertSame('Propuestas para el orden del día', AgendaProposalResource::getTitleCasePluralModelLabel());
        $this->assertSame(60, AgendaProposalResource::getNavigationSort());
        $this->assertSame(AgendaProposalPolicy::class, new TransparencyServiceProvider($this->app)->registerPolicies()[AgendaProposalModel::class] ?? null);
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Transparency\\');
    }

    public function test_only_who_manages_the_portal_reaches_them_and_nobody_writes_them(): void
    {
        $record = $this->proposal($author = $this->member());

        // Not even its author, who reads it in the portal
        $this->actingAs($author);
        $this->assertFalse(AgendaProposalResource::canAccess());
        $this->assertNull(AgendaProposalResource::getNavigationBadge());
        Livewire::test(ListAgendaProposals::class)->assertForbidden();

        $this->actingAs($this->manager());
        $this->assertTrue(AgendaProposalResource::canAccess());
        $this->assertSame('1', AgendaProposalResource::getNavigationBadge());
        $this->assertFalse(AgendaProposalResource::canCreate());
        $this->assertFalse(AgendaProposalResource::canEdit($record));
        $this->assertFalse(AgendaProposalResource::canDelete($record));
    }

    public function test_the_list_says_who_by_public_name_and_for_which_assembly(): void
    {
        $this->actingAs($this->manager());
        $this->proposal($this->member(['display_name' => 'Ana Pérez', 'email' => 'ana-secret@example.org']), 'Sin asamblea');
        $list = fn (): Testable => Livewire::test(ListAgendaProposals::class);
        $list()->assertSee('Ana Pérez')->assertDontSee('ana-secret@example.org')->assertSee('Una próxima asamblea');

        $assembly = $this->assembly();
        $this->proposal($this->member(), 'Con asamblea');
        $list()->assertSee('Asamblea general ordinaria del 01/03/2027')->assertDontSee('(desconvocada)');

        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $list()->assertSee('Asamblea general ordinaria del 01/03/2027 (desconvocada)');

        $assembly->delete();
        $list()->assertSee('Asamblea general ordinaria del 01/03/2027 (borrada)');
    }

    public function test_the_list_filters_by_status_and_finds_by_point_and_by_who(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);
        $pending = $this->proposal($this->member(['display_name' => 'Berta']), 'Mesas');
        $closed = $this->proposal($this->member(['display_name' => 'Carlos']), 'Horarios');
        app(AgendaProposalServiceInterface::class)->close($closed->id, $manager->id, ProposalStatus::Rejected, 'No procede.');

        Livewire::test(ListAgendaProposals::class)
            ->filterTable('status', 'pending')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$closed])
            ->removeTableFilters()
            ->searchTable('Horarios')
            ->assertCanSeeTableRecords([$closed])
            ->assertCanNotSeeTableRecords([$pending])
            ->searchTable('berta')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$closed]);
    }

    /**
     * @return iterable<string, array{string, ProposalStatus}>
     */
    public static function closingActions(): iterable
    {
        yield 'accepting' => [AgendaProposalResource::ACCEPT_ACTION, ProposalStatus::Accepted];
        yield 'rejecting' => [AgendaProposalResource::REJECT_ACTION, ProposalStatus::Rejected];
    }

    #[DataProvider('closingActions')]
    public function test_closing_needs_a_written_answer_and_the_ticked_box(string $action, ProposalStatus $outcome): void
    {
        $manager = $this->manager();
        $record = $this->proposal($member = $this->member());
        $this->actingAs($manager);

        foreach ([
            [['response' => '', 'confirmation' => true], ['response' => 'required']],
            [['response' => "\u{202E}\u{0007}\u{200B}", 'confirmation' => true], ['response']],
            [['response' => 'Hecho.'], ['confirmation' => 'accepted']],
            [['response' => 'Hecho.', 'confirmation' => false], ['confirmation' => 'accepted']],
        ] as [$data, $errors]) {
            Livewire::test(ListAgendaProposals::class)->callTableAction($action, $record, $data)->assertHasTableActionErrors($errors);
        }
        $this->assertSame(ProposalStatus::Pending, $record->refresh()->status);
        Notification::assertNotSentTo($member, AgendaProposalClosedNotification::class);

        Livewire::test(ListAgendaProposals::class)
            ->callTableAction($action, $record, ['response' => 'Lo hablamos.', 'confirmation' => true])
            ->assertHasNoTableActionErrors();

        $record->refresh();
        $this->assertSame($outcome, $record->status);
        $this->assertSame('Lo hablamos.', $record->response);
        $this->assertSame($manager->id, $record->closed_by);
        Notification::assertSentTo($member, AgendaProposalClosedNotification::class);
    }

    /**
     * Both dialogs say it is for good; the one that accepts, that the agenda is still to be written
     */
    public function test_the_dialogs_say_what_closing_does_and_does_not_do(): void
    {
        $record = $this->proposal($this->member());
        $this->actingAs($this->manager());

        $description = function (string $action) use ($record): string {
            $list = Livewire::test(ListAgendaProposals::class)->mountTableAction($action, $record)->instance();
            $this->assertInstanceOf(ListAgendaProposals::class, $list);

            $text = $list->getMountedAction()?->getModalDescription();
            $this->assertIsString($text);

            return $text;
        };

        $this->assertStringContainsString('añádelo tú al orden del día', $description(AgendaProposalResource::ACCEPT_ACTION));
        $this->assertStringNotContainsString('añádelo tú al orden del día', $description(AgendaProposalResource::REJECT_ACTION));
        foreach ([AgendaProposalResource::ACCEPT_ACTION, AgendaProposalResource::REJECT_ACTION] as $action) {
            $this->assertStringContainsString('no se puede cambiar', $description($action));
            $this->assertStringContainsString('Quien ya no sea socio la recibe por correo', $description($action));
        }
        foreach (['accepted.description', 'rejected.description', 'response_helper'] as $key) {
            $this->assertStringContainsString('no longer', trans('transparency::messages.proposals.panel.actions.'.$key, locale: 'en'));
        }
    }

    public function test_of_two_people_closing_it_the_second_is_told_and_changes_nothing(): void
    {
        $first = $this->manager();
        $this->actingAs($this->manager());
        $record = $this->proposal($this->member());
        $page = Livewire::test(ListAgendaProposals::class)->mountTableAction(AgendaProposalResource::REJECT_ACTION, $record);
        // Between opening the dialog and answering: the page still holds the pending one
        $service = $this->createStub(AgendaProposalServiceInterface::class);
        $service->method('close')->willReturn(false);
        $service->method('pendingCount')->willReturn(0);
        $this->app->instance(AgendaProposalServiceInterface::class, $service);

        $page->setTableActionData(['response' => 'No.', 'confirmation' => true])
            ->callMountedTableAction()
            ->assertNotified(__('transparency::messages.proposals.panel.actions.already_closed'));

        $this->app->forgetInstance(AgendaProposalServiceInterface::class);
        $this->assertTrue(app(AgendaProposalServiceInterface::class)->close($record->id, $first->id, ProposalStatus::Accepted, 'Sí.'));
        Livewire::test(ListAgendaProposals::class)
            ->assertTableActionHidden(AgendaProposalResource::REJECT_ACTION, $record->refresh())
            ->assertTableActionHidden(AgendaProposalResource::ACCEPT_ACTION, $record);
    }

    public function test_a_proposal_gone_with_its_author_meanwhile_is_told_apart(): void
    {
        $this->actingAs($this->manager());
        $record = $this->proposal($this->member());
        // Its author is anonymized between the check of the dialog and the save
        $service = $this->createStub(AgendaProposalServiceInterface::class);
        $service->method('pendingCount')->willReturn(0);
        $service->method('close')->willReturnCallback(static function () use ($record): bool {
            AgendaProposalModel::query()->whereKey($record->id)->delete();

            return false;
        });
        $this->app->instance(AgendaProposalServiceInterface::class, $service);

        Livewire::test(ListAgendaProposals::class)
            ->callTableAction(AgendaProposalResource::REJECT_ACTION, $record, ['response' => 'No.', 'confirmation' => true])
            ->assertNotified(__('transparency::messages.proposals.panel.actions.gone'));
    }

    public function test_the_panel_search_says_who_proposed_it_by_public_name(): void
    {
        $this->actingAs($this->manager());
        $this->proposal($this->member(['display_name' => 'Ana Pérez', 'email' => 'ana-secret@example.org']), 'Mesas plegables');

        $results = AgendaProposalResource::getGlobalSearchResults('plegables');

        $this->assertCount(1, $results);
        $this->assertSame('Mesas plegables', $results->first()?->title);
        $this->assertSame(['Quién lo propone' => 'Ana Pérez'], $results->first()->details);
    }

    public function test_nothing_is_closed_while_only_looking(): void
    {
        $manager = $this->manager();
        $record = $this->proposal($this->member());
        $this->actingAs($manager);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::ReadOnly, 'log-id');

        Livewire::test(ListAgendaProposals::class)
            ->callTableAction(AgendaProposalResource::ACCEPT_ACTION, $record, ['response' => 'Hecho.', 'confirmation' => true]);

        $this->assertSame(ProposalStatus::Pending, $record->refresh()->status);
    }

    public function test_with_none_the_list_says_whether_the_portal_takes_them(): void
    {
        $this->actingAs($this->manager());
        $off = __('transparency::messages.proposals.panel.empty_off');

        Livewire::test(ListAgendaProposals::class)->assertSee($off);
        $this->takeProposals();
        Livewire::test(ListAgendaProposals::class)->assertDontSee($off);
    }

    /**
     * core#383: one ⋯ menu headed by the details, and columns only from the width where they fit
     */
    public function test_the_table_fits(): void
    {
        $this->actingAs($this->manager());
        $page = Livewire::test(ListAgendaProposals::class)->instance();
        $this->assertInstanceOf(ListAgendaProposals::class, $page);
        $table = $page->getTable();

        $group = $table->getRecordActions()[0];
        $this->assertCount(1, $table->getRecordActions());
        $this->assertInstanceOf(ActionGroup::class, $group);
        $this->assertSame([RowDetailsAction::NAME, AgendaProposalResource::ACCEPT_ACTION, AgendaProposalResource::REJECT_ACTION], array_keys($group->getFlatActions()));

        $from = array_map(static fn (TextColumn $column): ?string => $column->getVisibleFrom(), array_filter($table->getColumns(), static fn ($column): bool => $column instanceof TextColumn));
        $this->assertSame([
            'point' => null, 'proposer' => 'md', 'status' => null, 'assembly' => 'xl', 'created_at' => '2xl',
            'reason' => '2xl', 'response' => '2xl', 'closer' => '2xl', 'closed_at' => '2xl',
        ], $from);
    }
}
