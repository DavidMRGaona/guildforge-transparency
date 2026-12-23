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
use Filament\Actions\Testing\TestAction;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\DocumentTypeRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Filament\Resources\DocumentTypeResource;
use Modules\Transparency\Filament\Resources\DocumentTypeResource\Pages\ListDocumentTypes;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Catálogos → Tipos de documento del portal»: every type, the platform's without a row
 * included, in the association's order.
 */
final class DocumentTypeResourceTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use AssertsGlobalSearchConvention;
    use BuildsDocumentTypes;
    use CreatesTransparencyDocuments;
    use InteractsWithModulePanel;

    private const array PLATFORM = ['minutes', 'notices', 'annual_accounts', 'budget', 'activity_report', 'other'];

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([TransparencyDocumentResource::class, DocumentTypeResource::class]);
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
    }

    public function test_it_is_a_catalogue_and_only_who_manages_the_portal_opens_it(): void
    {
        $this->assertSame(PanelNavigationGroup::Catalogues->getLabel(), DocumentTypeResource::getNavigationGroup());
        $this->assertNull(DocumentTypeResource::getNavigationParentItem());
        $this->assertSame(70, DocumentTypeResource::getNavigationSort());
        $this->assertSame('Tipos de documento del portal', DocumentTypeResource::getNavigationLabel());
        $this->assertStringEndsWith('/admin/tipos-de-documento', DocumentTypeResource::getUrl('index'));

        $this->get(DocumentTypeResource::getUrl('index'))->assertOk()->assertSee('Se vincula a una asamblea y se aprueba.');

        foreach ([$this->panelAccountWith(['modules.configure']), $this->member()] as $account) {
            $this->actingAs($account);
            $this->assertFalse(DocumentTypeResource::canViewAny());
            $this->assertFalse(DocumentTypeResource::canCreate());
            $this->assertFalse(DocumentTypeResource::canReorder());
            $this->assertFalse(DocumentTypeResource::canEdit($this->row('minutes')));
        }

        $this->get(DocumentTypeResource::getUrl('index'))->assertForbidden();
    }

    public function test_the_list_has_every_type_in_its_order_with_its_documents_counted_once(): void
    {
        $key = $this->ownType();
        $this->document(['type' => $key]);
        $this->document(['type' => $key, 'status' => DocumentStatus::Draft->value]);

        $list = $this->list();
        $list->assertCanSeeTableRecords($this->rows(['minutes', 'notices', 'annual_accounts', 'budget', 'activity_report', $key, 'other']), inOrder: true)
            ->assertTableColumnStateSet('name', 'Acta de reunión', $this->row($key))
            ->assertTableColumnStateSet('documents', 2, $this->row($key))
            ->assertTableColumnStateSet('documents', 0, $this->row('minutes'))
            ->assertTableColumnStateSet('sorting', 'Por ejercicio', $this->row('budget'))
            ->assertTableColumnStateSet('in_use', 'En uso', $this->row($key));

        DB::enableQueryLog();
        $this->list();
        $counts = array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'transparency_documents'));
        $this->assertCount(1, $counts);
    }

    public function test_a_type_is_created_in_a_dialog(): void
    {
        $this->list()
            ->callAction('create', data: ['name' => 'Convenio', 'group_name' => 'Convenios', 'sorting' => DocumentTypeResource::BY_FISCAL_YEAR])
            ->assertHasNoFormErrors();

        $type = $this->typeOf(DocumentTypeModel::query()->where('name', 'Convenio')->sole()->key);
        $this->assertSame('Convenios', $type->groupName);
        $this->assertTrue($type->byFiscalYear);
    }

    public function test_an_own_type_says_what_it_is_for(): void
    {
        $this->list()
            ->callAction('create', data: ['name' => 'Convenio', 'group_name' => 'Convenios', 'description' => 'Con <b>otras</b> entidades', 'sorting' => DocumentTypeResource::BY_FISCAL_YEAR])
            ->assertHasNoFormErrors();
        $key = DocumentTypeModel::query()->where('name', 'Convenio')->sole()->key;

        // Drawn as text, and after it what the type does
        $list = $this->list()
            ->assertTableColumnHasDescription('name', 'Con <b>otras</b> entidades. Va por ejercicio.', $this->row($key))
            ->assertSee('Con <b>otras</b> entidades')
            ->assertDontSeeHtml('<b>otras</b>');

        $list->mountAction(TestAction::make('edit')->table($this->row($key)))
            ->assertSchemaStateSet(['description' => 'Con <b>otras</b> entidades'])
            ->fillForm(['description' => ''])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertNull($this->typeOf($key)->description);
        $this->assertSame('Convenio', $this->typeOf($key)->name);
    }

    public function test_a_description_is_short_and_has_something_to_see(): void
    {
        foreach ([str_repeat('a', DocumentTypeRules::DESCRIPTION_MAX_LENGTH + 1), "\u{200B}"] as $description) {
            $this->list()
                ->callAction('create', data: ['name' => 'Convenio', 'group_name' => 'Convenios', 'description' => $description, 'sorting' => DocumentTypeResource::BY_DATE])
                ->assertHasFormErrors(['description']);
        }

        $this->assertSame(0, DocumentTypeModel::query()->where('name', 'Convenio')->count());
    }

    public function test_the_platforms_types_have_no_description_to_write(): void
    {
        $this->list()
            ->mountAction(TestAction::make('edit')->table($this->row('budget')))
            ->assertFormFieldHidden('description');

        $this->list()
            ->mountAction(TestAction::make('edit')->table($this->row($this->ownType())))
            ->assertFormFieldVisible('description');
    }

    public function test_the_names_are_needed_seen_free_and_short(): void
    {
        $long = str_repeat('a', DocumentTypeRules::NAME_MAX_LENGTH + 1);

        foreach ([['', 'required'], ["\u{200B}", null], ['acta de ASAMBLEA', null], [$long, 'max']] as [$name, $rule]) {
            $this->list()
                ->callAction('create', data: ['name' => $name, 'group_name' => 'Varios', 'sorting' => DocumentTypeResource::BY_DATE])
                ->assertHasFormErrors($rule === null ? ['name'] : ['name' => $rule]);
        }

        $this->list()
            ->callAction('create', data: ['name' => 'Acta', 'group_name' => 'CONVOCATORIAS', 'sorting' => DocumentTypeResource::BY_DATE])
            ->assertHasFormErrors(['group_name']);
        $this->list()
            ->callAction('create', data: ['name' => 'Acta', 'group_name' => 'Actas', 'sorting' => 'title'])
            ->assertHasFormErrors(['sorting']);

        $this->assertSame(0, DocumentTypeModel::query()->where('name', '!=', '')->count());
    }

    public function test_one_of_the_platform_is_renamed_and_goes_back_to_its_name(): void
    {
        $minutes = $this->row('minutes');
        $list = $this->list()->assertActionHidden(TestAction::make(DocumentTypeResource::RESTORE_NAMES_ACTION)->table($minutes));

        $list->mountAction(TestAction::make('edit')->table($minutes))
            ->assertSchemaStateSet(['name' => 'Acta de asamblea', 'group_name' => 'Actas de asamblea', 'sorting' => DocumentTypeResource::BY_DATE])
            ->assertFormFieldDisabled('sorting');
        // The dialog is drawn apart from the page
        $this->assertSame(
            'Es un tipo de la plataforma, y lo que hace no cambia con el nombre: Se vincula a una asamblea y se aprueba.',
            $this->mounted($list)->getModalDescription(),
        );
        $list->fillForm(['name' => 'Acta general'])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame('Acta general', $this->typeOf('minutes')->name);

        $this->list()
            ->callAction(TestAction::make(DocumentTypeResource::RESTORE_NAMES_ACTION)->table($minutes))
            ->assertNotified('El tipo ha vuelto a su nombre original');
        $this->assertSame('Acta de asamblea', $this->typeOf('minutes')->name);
    }

    public function test_a_locked_way_of_sorting_is_not_changed_by_a_forged_call(): void
    {
        $key = $this->ownType();
        $this->document(['type' => $key]);

        $this->list()
            ->callAction(TestAction::make('edit')->table($this->row($key)), data: ['name' => 'Acta', 'group_name' => 'Actas', 'sorting' => DocumentTypeResource::BY_FISCAL_YEAR])
            ->assertHasNoFormErrors();

        $this->assertSame('Acta', $this->typeOf($key)->name);
        $this->assertFalse($this->typeOf($key)->byFiscalYear);
    }

    public function test_a_type_stops_being_used_and_is_used_again(): void
    {
        $budget = $this->row('budget');

        $this->list()
            ->assertActionHidden(TestAction::make(DocumentTypeResource::USE_AGAIN_ACTION)->table($budget))
            ->callAction(TestAction::make(DocumentTypeResource::STOP_USING_ACTION)->table($budget))
            ->assertTableColumnStateSet('in_use', 'Sin usar', $budget);
        $this->assertFalse($this->typeOf('budget')->inUse);

        $this->list()
            ->assertActionHidden(TestAction::make(DocumentTypeResource::STOP_USING_ACTION)->table($budget))
            ->callAction(TestAction::make(DocumentTypeResource::USE_AGAIN_ACTION)->table($budget));
        $this->assertTrue($this->typeOf('budget')->inUse);

        // «Otro documento» is always there
        $this->list()->assertActionHidden(TestAction::make(DocumentTypeResource::STOP_USING_ACTION)->table($this->row('other')));
    }

    public function test_deleting_needs_the_box_and_the_platforms_offer_no_deletion(): void
    {
        $key = $this->ownType();

        $this->list()
            ->callAction(TestAction::make('delete')->table($this->row($key)))
            ->assertHasFormErrors(['confirmation']);
        $this->assertNotNull(app(DocumentTypesInterface::class)->find($key));

        $this->list()
            ->callAction(TestAction::make('delete')->table($this->row($key)), data: ['confirmation' => true])
            ->assertHasNoFormErrors();
        $this->assertNull(app(DocumentTypesInterface::class)->find($key));

        foreach (self::PLATFORM as $platform) {
            $this->assertFalse(DocumentTypeResource::canDelete($this->row($platform)), $platform);
        }
    }

    public function test_a_deleted_type_leaves_the_list_at_once_and_nothing_in_the_log(): void
    {
        $key = $this->ownType('Convenio', 'Convenios');
        $log = Log::spy();

        $list = $this->list()
            ->callAction(TestAction::make('delete')->table($this->row($key)), data: ['confirmation' => true])
            ->assertHasNoFormErrors()
            ->assertDontSee('Convenio')
            ->assertCanNotSeeTableRecords([$this->row($key)]);

        $this->assertSame(self::PLATFORM, $this->shown($list));
        $log->shouldNotHaveReceived('warning');
    }

    public function test_a_type_somebody_else_deleted_meanwhile_leaves_the_list(): void
    {
        $log = Log::spy();

        foreach (['edit' => [], 'delete' => ['confirmation' => true], DocumentTypeResource::STOP_USING_ACTION => []] as $action => $data) {
            $key = $this->ownType('Convenio', 'Convenios');
            $list = $this->list()->mountAction(TestAction::make($action)->table($this->row($key)));

            if ($data !== []) {
                $list->fillForm($data);
            }

            app(DocumentTypeServiceInterface::class)->delete($key);
            $list->callMountedAction();

            $this->assertSame(self::PLATFORM, $this->shown($list), $action);
            $log->shouldNotHaveReceived('warning');
        }
    }

    public function test_an_own_type_by_fiscal_year_says_so_in_the_list(): void
    {
        $byYear = $this->ownType('Póliza de seguro', 'Seguros', byFiscalYear: true);
        $byDate = $this->ownType('Convenio', 'Convenios');

        $this->list()
            ->assertTableColumnHasDescription('name', 'Va por ejercicio.', $this->row($byYear))
            ->assertTableColumnDoesNotHaveDescription('name', 'Va por ejercicio.', $this->row($byDate));
    }

    public function test_with_documents_the_dialog_says_how_many_and_offers_to_stop_using_it(): void
    {
        $key = $this->ownType();
        $this->document(['type' => $key]);
        $this->document(['type' => $key, 'status' => DocumentStatus::Draft->value]);

        $list = $this->list()->mountAction(TestAction::make('delete')->table($this->row($key)));
        $delete = $this->mounted($list);
        $this->assertSame(
            'Tiene 2 documentos, contando los borradores, y no se puede borrar. Puedes dejar de usarlo: no se ofrecerá al subir documentos y los que ya lo tienen lo conservan.',
            $delete->getModalDescription(),
        );
        $this->assertNull($delete->getModalSubmitAction());

        // Neither does calling it anyway
        $list->callMountedAction()->assertNotified('Tiene 2 documentos, contando los borradores, y no se puede borrar.');
        $this->assertNotNull(app(DocumentTypesInterface::class)->find($key));

        // One press, with no second dialog, and the first one closes
        $list = $this->list()
            ->mountAction([TestAction::make('delete')->table($this->row($key)), DocumentTypeResource::STOP_USING_ACTION])
            ->assertNotified('El tipo ya no se ofrece');
        $this->assertNull($list->instance()->getMountedAction());
        $this->assertFalse($this->typeOf($key)->inUse);
        $list->assertTableColumnStateSet('in_use', 'Sin usar', $this->row($key));
        $this->assertContains($key, $this->shown($list));

        // Not offered twice
        $list = $this->list()->mountAction(TestAction::make('delete')->table($this->row($key)));
        $this->assertSame(
            'Tiene 2 documentos, contando los borradores, y no se puede borrar. Ya no se ofrece al subir documentos.',
            $this->mounted($list)->getModalDescription(),
        );
        // Within the dialog that is open
        $list->assertActionHidden(DocumentTypeResource::STOP_USING_ACTION);
    }

    public function test_the_order_is_changed_by_dragging_the_whole_list(): void
    {
        $key = $this->ownType();
        $order = [$key, ...self::PLATFORM];

        $this->list()->call('toggleTableReordering')->call('reorderTable', $order);
        $this->assertSame($order, $this->keys());

        // With the keyboard, one place up
        $this->list()->call('toggleTableReordering')->call('moveTableRecord', 'minutes', 'up');
        $this->assertSame(['minutes', $key], array_slice($this->keys(), 0, 2));

        $this->list()->call('reorderTable', ['minutes'])->assertNotified('Los tipos han cambiado mientras los ordenabas. Vuelve a ordenarlos.');
        $this->assertSame(['minutes', $key], array_slice($this->keys(), 0, 2));

        // A searched list would order just what it shows
        $searched = $this->list()->searchTable('acta')->assertCanSeeTableRecords($this->rows(['minutes', $key]))->assertCanNotSeeTableRecords($this->rows(['budget']));
        $searched->call('reorderTable', array_reverse($order));
        $this->assertSame(['minutes', $key], array_slice($this->keys(), 0, 2));
    }

    public function test_while_only_looking_at_the_site_as_somebody_nothing_changes(): void
    {
        $key = $this->ownType();
        $manager = auth()->user();
        $this->assertInstanceOf(UserModel::class, $manager);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::ReadOnly, 'log-id');

        $this->list()->call('reorderTable', [$key, ...self::PLATFORM]);
        $this->assertSame('minutes', $this->keys()[0]);

        $this->list()->callAction(TestAction::make(DocumentTypeResource::STOP_USING_ACTION)->table($this->row($key)));
        $this->assertTrue($this->typeOf($key)->inUse);
    }

    public function test_with_the_most_there_can_be_no_more_are_created(): void
    {
        $this->list()->assertActionEnabled('create');

        for ($i = count(self::PLATFORM); $i < DocumentTypeRules::MAX_TYPES; $i++) {
            $this->ownType('Tipo '.$i, 'Tipos '.$i);
        }

        $this->list()->assertActionDisabled('create');
    }

    public function test_the_panel_search_finds_the_types_without_a_row_too(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Transparency\\');
        app(DocumentTypeServiceInterface::class)->update('budget', DocumentTypeDataDTO::fromInput('Cálculo del año', 'Cálculos', true));

        $results = DocumentTypeResource::getGlobalSearchResults('calculo');
        $this->assertCount(1, $results);
        $found = $results->first();
        $this->assertInstanceOf(GlobalSearchResult::class, $found);
        $this->assertSame('Cálculo del año', $found->title);
        $this->assertSame(DocumentTypeResource::getUrl('index', ['search' => 'Cálculo del año']), $found->url);
        $this->assertCount(1, DocumentTypeResource::getGlobalSearchResults('convocatoria'));

        $this->actingAs($this->panelAccountWith([]));
        $this->assertFalse(DocumentTypeResource::canGloballySearch());
    }

    public function test_the_table_fits_the_panel(): void
    {
        $table = $this->list()->instance()->getTable();

        $actions = $table->getRecordActions();
        $this->assertCount(1, $actions);
        $group = $actions[0];
        $this->assertInstanceOf(ActionGroup::class, $group);
        $this->assertSame(
            [RowDetailsAction::NAME, 'edit', DocumentTypeResource::RESTORE_NAMES_ACTION, DocumentTypeResource::STOP_USING_ACTION, DocumentTypeResource::USE_AGAIN_ACTION, 'delete'],
            array_keys($group->getFlatActions()),
        );

        $this->assertSame(
            ['name' => null, 'group_name' => 'xl', 'sorting' => '2xl', 'documents' => 'sm', 'in_use' => null],
            $this->breakpoints($table),
        );
    }

    /**
     * @return array<string, string|null>
     */
    private function breakpoints(Table $table): array
    {
        $breakpoints = [];

        foreach ($table->getColumns() as $name => $column) {
            $this->assertInstanceOf(TextColumn::class, $column);
            $breakpoints[$name] = $column->getVisibleFrom();
        }

        return $breakpoints;
    }

    /**
     * @param  Testable<ListDocumentTypes>  $list
     */
    private function mounted(Testable $list): Action
    {
        $action = $list->instance()->getMountedAction();
        $this->assertInstanceOf(Action::class, $action);

        return $action;
    }

    /**
     * @return Testable<ListDocumentTypes>
     */
    private function list(): Testable
    {
        return Livewire::test(ListDocumentTypes::class);
    }

    /**
     * The keys of the rows on show, as the page holds them after what was just done
     *
     * @param  Testable<ListDocumentTypes>  $list
     * @return list<string>
     */
    private function shown(Testable $list): array
    {
        $records = $list->instance()->getTableRecords();
        $this->assertInstanceOf(Collection::class, $records);
        $keys = [];

        foreach ($records as $record) {
            $this->assertInstanceOf(DocumentTypeModel::class, $record);
            $keys[] = $record->key;
        }

        return $keys;
    }

    private function row(string $key): DocumentTypeModel
    {
        return new DocumentTypeModel(['key' => $key]);
    }

    /**
     * @param  list<string>  $keys
     * @return list<DocumentTypeModel>
     */
    private function rows(array $keys): array
    {
        return array_map($this->row(...), $keys);
    }

    /**
     * @return list<string>
     */
    private function keys(): array
    {
        return array_map(static fn (DocumentTypeDTO $type): string => $type->key, app(DocumentTypesInterface::class)->all());
    }
}
