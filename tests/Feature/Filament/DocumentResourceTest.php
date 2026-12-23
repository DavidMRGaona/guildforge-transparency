<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\PrivateFiles\PrivateFileKind;
use App\Filament\Actions\RowDetailsAction;
use App\Filament\Support\PanelNavigationGroup;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Filament\Resources\DocumentTypeResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\EditTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\ListTransparencyDocuments;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\Filament\AdminPanel;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asociación → Transparencia»: the archive of documents, managed with `transparency.manage`. Files
 * go to the core's private store, which refuses other kinds, larger files and writes while
 * impersonating; its refusals show on the file field.
 */
final class DocumentResourceTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use AssertsGlobalSearchConvention;
    use BuildsDocumentTypes;
    use CreatesTransparencyDocuments;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([TransparencyDocumentResource::class, DocumentTypeResource::class]);
    }

    public function test_it_is_the_transparency_entry_of_the_association_group(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), TransparencyDocumentResource::getNavigationGroup());
        $this->assertSame(30, TransparencyDocumentResource::getNavigationSort());
        $this->assertSame('Transparencia', TransparencyDocumentResource::getNavigationLabel());
        $this->assertSame('documentos de transparencia', TransparencyDocumentResource::getPluralModelLabel());
    }

    public function test_only_who_manages_the_portal_opens_the_archive(): void
    {
        $this->actingAs($this->panelAccountWith(['modules.configure']));
        $this->get(TransparencyDocumentResource::getUrl('index'))->assertForbidden();
        $this->assertFalse(TransparencyDocumentResource::canCreate());

        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $this->get(TransparencyDocumentResource::getUrl('index'))->assertOk();
        $this->assertTrue(TransparencyDocumentResource::canCreate());
        $this->assertFalse(TransparencyDocumentResource::canDeleteAny());
    }

    public function test_a_member_without_the_permission_does_not_open_it_either(): void
    {
        $member = $this->member();
        $this->actingAs($member);

        $this->assertFalse(TransparencyDocumentResource::canViewAny());
    }

    public function test_the_panel_search_finds_documents_by_title_for_who_manages_them(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Transparency\\');
        $document = $this->document(['title' => 'Cuentas del ejercicio', 'type' => DocumentType::AnnualAccounts->value, 'fiscal_year' => 2025]);

        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $results = $this->search('ejercicio');
        $this->assertCount(1, $results);
        $title = $results[0]->title;
        $this->assertSame('Cuentas del ejercicio', $title instanceof Htmlable ? $title->toHtml() : $title);
        $this->assertSame(TransparencyDocumentResource::getUrl('edit', ['record' => $document]), $results[0]->url);

        $this->actingAs($this->panelAccountWith([]));
        $this->assertSame([], $this->search('ejercicio'));
    }

    public function test_a_document_is_created_with_its_file_in_the_private_store(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm([
                'title' => 'Cuentas anuales 2025',
                'type' => DocumentType::AnnualAccounts->value,
                'document_date' => '2026-03-15',
                'fiscal_year' => 2025,
                'description' => 'Aprobadas en la asamblea ordinaria.',
                'status' => DocumentStatus::Published->value,
                'file' => UploadedFile::fake()->createWithContent('cuentas-ORIGINAL.pdf', self::PDF),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $document = TransparencyDocumentModel::query()->sole();
        $this->assertSame('Cuentas anuales 2025', $document->title);
        $this->assertSame(2025, $document->fiscal_year);
        $this->assertSame(DocumentStatus::Published, $document->status);
        $this->assertSame(PrivateFileKind::Pdf, $document->file_kind);
        $this->assertSame(strlen(self::PDF), $document->file_bytes);
        $this->assertStringStartsWith(DocumentRules::FOLDER, $document->file_path);
        $this->assertSame(self::PDF, $this->privateStore()->files[$document->file_path]['contents']);
        $this->assertStringNotContainsString('ORIGINAL', json_encode($document->getAttributes(), JSON_THROW_ON_ERROR));
    }

    public function test_files_of_another_kind_are_refused_on_the_field(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $macroWorkbook = $this->zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.ms-excel.sheet.macroEnabled.main+xml"/></Types>',
            'xl/workbook.xml' => '<workbook/>',
        ]);

        foreach ([
            UploadedFile::fake()->createWithContent('cuentas.xlsm', $macroWorkbook),
            UploadedFile::fake()->createWithContent('cuentas.csv', "<!DOCTYPE html>\n<html><body><script>alert(1)</script></body></html>\n"),
        ] as $file) {
            Livewire::test(CreateTransparencyDocument::class)
                ->fillForm($this->minutes(['file' => $file]))
                ->call('create')
                ->assertHasFormErrors(['file']);
        }

        $this->assertSame(0, TransparencyDocumentModel::query()->count());
        $this->assertSame([], $this->privateStore()->files);
    }

    public function test_a_file_larger_than_ten_megabytes_is_refused(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm($this->minutes(['file' => UploadedFile::fake()->create('acta.pdf', 10 * 1024 + 1, 'application/pdf')]))
            ->call('create')
            ->assertHasFormErrors(['file']);

        $this->assertSame(0, TransparencyDocumentModel::query()->count());
    }

    public function test_the_store_refuses_while_impersonating_and_says_so_on_the_field(): void
    {
        $manager = $this->panelAccountWith([TransparencyPermissions::MANAGE]);
        $this->actingAs($manager);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::Simulate, 'log-id');

        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm($this->minutes())
            ->call('create')
            ->assertHasFormErrors(['file' => __('validation.private_file_unavailable')]);

        $this->assertSame(0, TransparencyDocumentModel::query()->count());
        $this->assertSame([], $this->privateStore()->files);
    }

    public function test_the_form_offers_the_types_in_use_and_the_one_the_document_has(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $used = $this->ownType('Convenio', 'Convenios', byFiscalYear: true);
        $retired = $this->ownType('Póliza', 'Seguros');
        $document = $this->document(['title' => 'Póliza del local', 'type' => $retired]);
        app(DocumentTypeServiceInterface::class)->stopUsing($retired);

        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm($this->minutes(['type' => $used, 'fiscal_year' => null]))
            ->call('create')
            ->assertHasFormErrors(['fiscal_year' => 'required']);
        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm($this->minutes(['type' => $retired]))
            ->call('create')
            ->assertHasFormErrors(['type']);

        Livewire::test(EditTransparencyDocument::class, ['record' => $document->getKey()])
            ->assertSchemaStateSet(['type' => $retired])
            ->fillForm(['title' => 'Póliza corregida'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Póliza corregida', $document->refresh()->title);
        $this->assertSame($retired, $document->type);
    }

    public function test_the_form_says_what_the_chosen_type_is_for(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $described = $this->ownType('Póliza', 'Seguros', byFiscalYear: true, description: 'Seguros <b>del</b> local');
        $plain = $this->ownType('Convenio', 'Convenios');

        $form = Livewire::test(CreateTransparencyDocument::class)->assertDontSee('Se vincula a una asamblea y se aprueba.');
        $form->fillForm(['type' => 'minutes'])->assertSee('Se vincula a una asamblea y se aprueba.');
        $form->fillForm(['type' => $described])
            ->assertSee('Seguros <b>del</b> local. Va por ejercicio.')
            ->assertDontSeeHtml('<b>del</b>')
            ->assertDontSee('Se vincula a una asamblea y se aprueba.');
        $form->fillForm(['type' => $plain])->assertDontSee('Va por ejercicio.');

        Livewire::test(EditTransparencyDocument::class, ['record' => $this->document(['type' => $described, 'fiscal_year' => 2026])->id])
            ->assertSee('Seguros <b>del</b> local. Va por ejercicio.');
    }

    public function test_the_list_leads_to_the_types_for_who_can_open_them(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        Livewire::test(ListTransparencyDocuments::class)
            ->assertActionVisible(ListTransparencyDocuments::TYPES_ACTION)
            ->assertActionHasUrl(ListTransparencyDocuments::TYPES_ACTION, DocumentTypeResource::getUrl('index'));

        Gate::before(static fn (UserModel $user, string $ability, array $arguments): ?bool => ($arguments[0] ?? null) === DocumentTypeModel::class ? false : null);
        Livewire::test(ListTransparencyDocuments::class)->assertActionHidden(ListTransparencyDocuments::TYPES_ACTION);
    }

    public function test_with_many_types_the_lists_they_are_chosen_from_can_be_searched(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        foreach ([8 => false, 9 => true] as $howMany => $searchable) {
            while (count(app(DocumentTypesInterface::class)->all()) < $howMany) {
                $this->ownType('Tipo '.uniqid(), 'Tipos '.uniqid());
            }

            Livewire::test(CreateTransparencyDocument::class)
                ->assertFormFieldExists('type', static fn (Select $field): bool => $field->isSearchable() === $searchable);
            $list = Livewire::test(ListTransparencyDocuments::class)->instance();
            $this->assertInstanceOf(ListTransparencyDocuments::class, $list);
            $filter = $list->getTable()->getFilter('type');
            $this->assertInstanceOf(SelectFilter::class, $filter);
            $this->assertSame($searchable, $filter->getSearchable());
        }
    }

    public function test_the_form_opens_only_with_a_type_in_use(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $retired = $this->ownType();
        app(DocumentTypeServiceInterface::class)->stopUsing($retired);

        Livewire::withQueryParams(['tipo' => 'budget'])->test(CreateTransparencyDocument::class)->assertSet('data.type', 'budget');
        Livewire::withQueryParams(['tipo' => $retired])->test(CreateTransparencyDocument::class)->assertSet('data.type', null);
        Livewire::withQueryParams(['tipo' => 'own_lost'])->test(CreateTransparencyDocument::class)->assertSet('data.type', null);
    }

    public function test_a_document_of_an_unknown_type_is_edited_among_the_other_ones(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $lost = $this->document(['title' => 'Sin tipo', 'type' => 'own_lost']);
        $minutes = $this->document();

        Livewire::test(ListTransparencyDocuments::class)
            ->assertSee('Otro documento')
            ->filterTable('type', DocumentType::Other->value)
            ->assertCanSeeTableRecords([$lost])
            ->assertCanNotSeeTableRecords([$minutes]);

        Livewire::test(EditTransparencyDocument::class, ['record' => $lost->getKey()])
            ->assertSchemaStateSet(['type' => DocumentType::Other->value])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(DocumentType::Other->value, $lost->refresh()->type);
    }

    public function test_accounts_need_a_fiscal_year_that_minutes_never_get(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm($this->minutes(['type' => DocumentType::Budget->value, 'fiscal_year' => null]))
            ->call('create')
            ->assertHasFormErrors(['fiscal_year' => 'required']);

        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm($this->minutes(['fiscal_year' => 2025]))
            ->assertFormFieldHidden('fiscal_year')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(TransparencyDocumentModel::query()->sole()->fiscal_year);
    }

    public function test_editing_without_a_file_keeps_it_and_unpublishes_without_deleting(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $document = $this->document();

        Livewire::test(EditTransparencyDocument::class, ['record' => $document->getRouteKey()])
            ->assertSchemaStateSet(['current_file' => 'PDF · '.$document->file_bytes.' B'])
            ->fillForm(['status' => DocumentStatus::Draft->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $document->refresh();
        $this->assertSame(DocumentStatus::Draft, $document->status);
        $this->assertArrayHasKey($document->file_path, $this->privateStore()->files);
        $this->assertSame([], $this->privateStore()->released);
    }

    public function test_replacing_the_file_lets_go_of_the_previous_one(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $document = $this->document();
        $previous = $document->file_path;

        Livewire::test(EditTransparencyDocument::class, ['record' => $document->getRouteKey()])
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('corregida.csv', "fecha;importe\n2026-01-01;10\n")])
            ->call('save')
            ->assertHasNoFormErrors();

        $document->refresh();
        $this->assertNotSame($previous, $document->file_path);
        $this->assertSame(PrivateFileKind::Csv, $document->file_kind);
        $this->assertSame([$previous], $this->privateStore()->released);
    }

    public function test_deleting_needs_the_box_ticked_and_lets_go_of_the_file(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $document = $this->document();

        Livewire::test(EditTransparencyDocument::class, ['record' => $document->getRouteKey()])
            ->callAction(DeleteAction::class, data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation']);
        $this->assertNotNull(TransparencyDocumentModel::query()->find($document->id));

        Livewire::test(EditTransparencyDocument::class, ['record' => $document->getRouteKey()])
            ->callAction(DeleteAction::class, data: ['confirmation' => true])
            ->assertHasNoFormErrors();

        $this->assertNull(TransparencyDocumentModel::query()->find($document->id));
        $this->assertSame([$document->file_path], $this->privateStore()->released);
    }

    public function test_the_deletion_dialog_says_how_many_grants_lose_their_link(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $document = $this->document();

        $this->assertStringNotContainsString('vínculo', $this->deletionDescription($document));

        foreach ([1, 2] as $index) {
            GrantModel::query()->create(['grantor' => 'A'.$index, 'purpose' => 'B', 'year' => 2025, 'awarded_cents' => 100, 'resolution_document_id' => $document->id]);
        }

        $this->assertStringContainsString('2 subvenciones usan este documento como resolución y perderán el vínculo.', $this->deletionDescription($document));

        GrantModel::query()->where('grantor', 'A2')->delete();

        $this->assertStringContainsString('Una subvención usa este documento como resolución y perderá el vínculo.', $this->deletionDescription($document));
    }

    private function deletionDescription(TransparencyDocumentModel $document): string
    {
        $action = TransparencyDocumentResource::deleteAction(DeleteAction::make())->record($document);

        $description = $action->getModalDescription();

        return $description instanceof Htmlable ? $description->toHtml() : (string) $description;
    }

    public function test_a_deletion_refused_while_impersonating_keeps_the_document_and_says_why(): void
    {
        $manager = $this->panelAccountWith([TransparencyPermissions::MANAGE]);
        $this->actingAs($manager);
        $document = $this->document();
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::Simulate, 'log-id');

        Livewire::test(EditTransparencyDocument::class, ['record' => $document->getRouteKey()])
            ->callAction(DeleteAction::class, data: ['confirmation' => true])
            ->assertNotified(__('transparency::messages.documents.delete.impersonating'));

        $this->assertNotNull(TransparencyDocumentModel::query()->find($document->id));
        $this->assertSame([], $this->privateStore()->released);
    }

    public function test_a_deletion_the_store_refuses_for_another_reason_asks_to_try_again(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $document = $this->document(['file_path' => 'not a stored path']);

        Livewire::test(EditTransparencyDocument::class, ['record' => $document->getRouteKey()])
            ->callAction(DeleteAction::class, data: ['confirmation' => true])
            ->assertNotified(__('transparency::messages.documents.delete.failed'));

        $this->assertNotNull(TransparencyDocumentModel::query()->find($document->id));
    }

    public function test_the_board_downloads_a_draft_from_the_panel(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $document = $this->document(['title' => 'Borrador del presupuesto', 'status' => DocumentStatus::Draft->value]);

        $response = TransparencyDocumentResource::download($document);

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Borrador del presupuesto.pdf', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_the_table_action_downloads_the_file(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $document = $this->document(['title' => 'Cuentas en borrador', 'status' => DocumentStatus::Draft->value], PrivateFileKind::Pdf, self::PDF);

        Livewire::test(ListTransparencyDocuments::class)
            ->callTableAction(TransparencyDocumentResource::DOWNLOAD_ACTION, $document)
            ->assertFileDownloaded('Cuentas en borrador.pdf', self::PDF);
    }

    /**
     * Reading changes nothing: allowed while only looking as another account
     */
    public function test_the_download_works_while_impersonating_read_only(): void
    {
        $manager = $this->panelAccountWith([TransparencyPermissions::MANAGE]);
        $this->actingAs($manager);
        $document = $this->document(['title' => 'Acta de marzo'], PrivateFileKind::Pdf, self::PDF);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::ReadOnly, 'log-id');

        Livewire::test(ListTransparencyDocuments::class)
            ->callTableAction(TransparencyDocumentResource::DOWNLOAD_ACTION, $document)
            ->assertFileDownloaded('Acta de marzo.pdf', self::PDF);
    }

    public function test_a_file_the_store_cannot_read_is_a_notice_never_an_error_page(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $document = $this->document();
        $this->privateStore()->unavailable = true;

        Livewire::test(ListTransparencyDocuments::class)
            ->callTableAction(TransparencyDocumentResource::DOWNLOAD_ACTION, $document)
            ->assertNotified(__('transparency::messages.documents.notifications.download_failed'));
    }

    public function test_the_table_fits_with_its_actions_in_one_menu_headed_by_the_details(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $table = $this->table();

        $actions = $table->getRecordActions();
        $this->assertCount(1, $actions);
        $this->assertInstanceOf(ActionGroup::class, $actions[0]);
        $this->assertSame([RowDetailsAction::NAME, TransparencyDocumentResource::DOWNLOAD_ACTION, TransparencyDocumentResource::APPROVE_ACTION, TransparencyDocumentResource::WITHDRAW_APPROVAL_ACTION, 'edit', 'delete'], array_keys($actions[0]->getFlatActions()));

        $columns = ['title' => null, 'status' => null, 'document_date' => 'sm', 'type' => 'md', 'fiscal_year' => 'xl', 'approval' => '2xl'];
        $this->assertSame(array_keys($columns), array_keys($table->getColumns()));

        foreach ($columns as $name => $breakpoint) {
            $column = $table->getColumn($name);
            $this->assertInstanceOf(Column::class, $column);
            $this->assertSame($breakpoint, $column->getVisibleFrom(), $name);
        }

        $title = $table->getColumn('title');
        $this->assertInstanceOf(TextColumn::class, $title);
        $this->assertTrue($title->canWrap());
        $this->assertSame(['type', 'fiscal_year', 'status', 'approval'], array_keys($table->getFilters()));
    }

    public function test_the_filters_narrow_by_type_fiscal_year_and_status(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $minutes = $this->document(['title' => 'Acta']);
        $accounts2024 = $this->document(['title' => 'Cuentas 2024', 'type' => DocumentType::AnnualAccounts->value, 'fiscal_year' => 2024]);
        $accounts2025 = $this->document(['title' => 'Cuentas 2025', 'type' => DocumentType::AnnualAccounts->value, 'fiscal_year' => 2025, 'status' => DocumentStatus::Draft->value]);

        Livewire::test(ListTransparencyDocuments::class)
            ->filterTable('type', DocumentType::AnnualAccounts->value)
            ->assertCanSeeTableRecords([$accounts2024, $accounts2025])
            ->assertCanNotSeeTableRecords([$minutes])
            ->filterTable('fiscal_year', 2025)
            ->assertCanSeeTableRecords([$accounts2025])
            ->assertCanNotSeeTableRecords([$accounts2024]);

        Livewire::test(ListTransparencyDocuments::class)
            ->filterTable('status', DocumentStatus::Draft->value)
            ->assertCanSeeTableRecords([$accounts2025])
            ->assertCanNotSeeTableRecords([$minutes, $accounts2024]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function minutes(array $overrides = []): array
    {
        return [
            'title' => 'Acta de la asamblea',
            'type' => DocumentType::Minutes->value,
            'document_date' => '2026-03-15',
            'status' => DocumentStatus::Published->value,
            'file' => UploadedFile::fake()->createWithContent('acta.pdf', self::PDF),
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function zip(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'transparency-zip-');
        $this->assertIsString($path);
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    private function table(): Table
    {
        $component = Livewire::test(ListTransparencyDocuments::class)->instance();
        $this->assertInstanceOf(HasTable::class, $component);

        return $component->getTable();
    }

    /**
     * @return list<GlobalSearchResult>
     */
    private function search(string $query): array
    {
        $provider = AdminPanel::get()->getGlobalSearchProvider();
        $this->assertNotNull($provider);
        $results = $provider->getResults($query);
        $this->assertNotNull($results);

        $found = [];

        foreach ($results->getCategories() as $groupResults) {
            foreach ($groupResults instanceof Collection ? $groupResults->all() : (array) $groupResults as $result) {
                if ($result instanceof GlobalSearchResult) {
                    $found[] = $result;
                }
            }
        }

        return $found;
    }
}
