<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Field;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\MinutesApproval;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\EditTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\ListTransparencyDocuments;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Approving minutes from the panel: «Aprobar» asks for the day and, optionally, the assembly that
 * approved them; «Quitar aprobación» asks for a ticked box. Approved minutes keep their file and
 * stay minutes; pending ones take a corrected file.
 */
final class MinutesApprovalPanelTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-04-10 12:00:00', 'UTC'));
        $this->registerOnAdminPanel([TransparencyDocumentResource::class]);
        $this->actingAs($this->userWith(TransparencyPermissions::MANAGE));
    }

    public function test_approving_from_the_table_keeps_the_day_and_the_assembly(): void
    {
        $minutes = $this->document();
        $assembly = $this->assembly(['held_at' => '2027-04-01 17:00:00', 'status' => AssemblyStatus::Held->value]);

        Livewire::test(ListTransparencyDocuments::class)
            ->callAction(TestAction::make(TransparencyDocumentResource::APPROVE_ACTION)->table($minutes), data: [
                'approved_on' => '2027-04-01',
                'approving_assembly_id' => $assembly->id,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified();

        $minutes->refresh();
        $this->assertSame(MinutesApproval::Approved, $minutes->approval());
        $this->assertSame('2027-04-01', $minutes->approved_on?->format('Y-m-d'));
        $this->assertSame($assembly->id, $minutes->approving_assembly_id);
    }

    public function test_approving_needs_a_day_not_yet_to_come(): void
    {
        $minutes = $this->document();

        Livewire::test(ListTransparencyDocuments::class)
            ->callAction(TestAction::make(TransparencyDocumentResource::APPROVE_ACTION)->table($minutes), data: ['approved_on' => null])
            ->assertHasFormErrors(['approved_on' => 'required']);

        Livewire::test(ListTransparencyDocuments::class)
            ->callAction(TestAction::make(TransparencyDocumentResource::APPROVE_ACTION)->table($minutes), data: ['approved_on' => '2027-04-11'])
            ->assertHasFormErrors(['approved_on']);

        $this->assertSame(MinutesApproval::Pending, $minutes->refresh()->approval());
    }

    public function test_the_assembly_is_chosen_among_those_not_cancelled(): void
    {
        $held = $this->assembly(['held_at' => '2027-04-01 17:00:00', 'status' => AssemblyStatus::Held->value, 'kind' => AssemblyKind::Extraordinary->value]);
        $cancelled = $this->assembly(['status' => AssemblyStatus::Cancelled->value]);
        $minutes = $this->document();

        Livewire::test(ListTransparencyDocuments::class)
            ->callAction(TestAction::make(TransparencyDocumentResource::APPROVE_ACTION)->table($minutes), data: [
                'approved_on' => '2027-04-01',
                'approving_assembly_id' => $cancelled->id,
            ])
            ->assertHasFormErrors(['approving_assembly_id']);

        $options = TransparencyDocumentResource::assemblyOptions();
        $this->assertSame('Asamblea general extraordinaria del 01/04/2027 19:00', $options[$held->id] ?? null);
        $this->assertArrayNotHasKey($cancelled->id, $options);
    }

    public function test_approve_shows_only_for_pending_minutes_and_withdraw_only_for_approved_ones(): void
    {
        $pending = $this->document();
        $approved = $this->document(['approved_on' => '2027-04-01']);
        $notice = $this->document(['type' => DocumentType::Notices->value]);

        $table = Livewire::test(ListTransparencyDocuments::class)->instance();
        $this->assertInstanceOf(ListTransparencyDocuments::class, $table);
        $approve = $table->getTable()->getAction(TransparencyDocumentResource::APPROVE_ACTION);
        $withdraw = $table->getTable()->getAction(TransparencyDocumentResource::WITHDRAW_APPROVAL_ACTION);
        $this->assertNotNull($approve);
        $this->assertNotNull($withdraw);

        $this->assertFalse($approve->record($this->fresh($pending))->isHidden());
        $this->assertTrue($approve->record($this->fresh($approved))->isHidden());
        $this->assertTrue($approve->record($this->fresh($notice))->isHidden());
        $this->assertTrue($withdraw->record($this->fresh($pending))->isHidden());
        $this->assertFalse($withdraw->record($this->fresh($approved))->isHidden());
        $this->assertTrue($withdraw->record($this->fresh($notice))->isHidden());
    }

    public function test_withdrawing_needs_the_box_and_takes_them_back_to_pending(): void
    {
        $minutes = $this->document(['approved_on' => '2027-04-01']);

        Livewire::test(ListTransparencyDocuments::class)
            ->callAction(TestAction::make(TransparencyDocumentResource::WITHDRAW_APPROVAL_ACTION)->table($minutes), data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);
        $this->assertSame(MinutesApproval::Approved, $minutes->refresh()->approval());

        Livewire::test(EditTransparencyDocument::class, ['record' => $minutes->getKey()])
            ->callAction(TransparencyDocumentResource::WITHDRAW_APPROVAL_ACTION, data: ['confirmation' => true])
            ->assertNotified();
        $this->assertSame(MinutesApproval::Pending, $minutes->refresh()->approval());
    }

    public function test_approving_from_the_edit_page_locks_its_file_at_once(): void
    {
        $minutes = $this->document();

        $page = Livewire::test(EditTransparencyDocument::class, ['record' => $minutes->getKey()])
            ->callAction(TransparencyDocumentResource::APPROVE_ACTION, data: ['approved_on' => '2027-04-10'])
            ->assertHasNoFormErrors();

        $this->assertSame(MinutesApproval::Approved, $minutes->refresh()->approval());
        $this->assertTrue($this->field($page->instance(), 'file')->isDisabled());
    }

    public function test_approved_minutes_lock_their_file_and_their_type_in_the_form(): void
    {
        $minutes = $this->document(['approved_on' => '2027-04-01']);
        $path = $minutes->file_path;

        $page = Livewire::test(EditTransparencyDocument::class, ['record' => $minutes->getKey()]);
        $this->assertTrue($this->field($page->instance(), 'file')->isDisabled());
        $this->assertTrue($this->field($page->instance(), 'type')->isDisabled());

        // A forged upload never reaches the store: the service refuses it on the field
        $page->fillForm(['title' => 'Acta corregida', 'file' => UploadedFile::fake()->createWithContent('otra.pdf', self::PDF)])
            ->call('save');

        $minutes->refresh();
        $this->assertSame($path, $minutes->file_path);
        $this->assertSame(DocumentType::Minutes, $minutes->type);
        $this->assertSame([], $this->privateStore()->released);

        Livewire::test(EditTransparencyDocument::class, ['record' => $minutes->getKey()])
            ->fillForm(['title' => 'Acta corregida'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Acta corregida', $minutes->refresh()->title);
        $this->assertSame(MinutesApproval::Approved, $minutes->approval());
    }

    public function test_pending_published_minutes_take_a_corrected_file(): void
    {
        // Livewire's temporary uploads are dated by the real clock
        $this->travelBack();
        $minutes = $this->document(['status' => DocumentStatus::Published->value]);
        $previous = $minutes->file_path;

        Livewire::test(EditTransparencyDocument::class, ['record' => $minutes->getKey()])
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('corregida.pdf', self::PDF)])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNotSame($previous, $minutes->refresh()->file_path);
        $this->assertSame([$previous], $this->privateStore()->released);
    }

    public function test_the_assembly_of_the_minutes_is_offered_only_for_minutes(): void
    {
        // Livewire's temporary uploads are dated by the real clock
        $this->travelBack();
        $assembly = $this->assembly();

        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm([
                'title' => 'Acta de marzo',
                'type' => DocumentType::Minutes->value,
                'document_date' => '2027-03-01',
                'status' => DocumentStatus::Draft->value,
                'assembly_id' => $assembly->id,
                'file' => UploadedFile::fake()->createWithContent('acta.pdf', self::PDF),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($assembly->id, TransparencyDocumentModel::query()->sole()->assembly_id);

        $page = Livewire::test(CreateTransparencyDocument::class)->fillForm(['type' => DocumentType::Notices->value]);
        $this->assertFalse($this->field($page->instance(), 'assembly_id')->isVisible());
    }

    public function test_the_table_has_an_approval_column_and_filter(): void
    {
        $pending = $this->document(['title' => 'Pendiente']);
        $approved = $this->document(['title' => 'Aprobada', 'approved_on' => '2027-04-01']);
        $notice = $this->document(['title' => 'Convocatoria', 'type' => DocumentType::Notices->value]);

        Livewire::test(ListTransparencyDocuments::class)
            ->assertTableColumnFormattedStateSet('approval', 'Pendiente de aprobación', $pending)
            ->assertTableColumnFormattedStateSet('approval', 'Aprobada el 01/04/2027', $approved)
            ->filterTable('approval', MinutesApproval::Pending->value)
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$approved, $notice])
            ->filterTable('approval', MinutesApproval::Approved->value)
            ->assertCanSeeTableRecords([$approved])
            ->assertCanNotSeeTableRecords([$pending, $notice]);
    }

    public function test_approving_is_refused_while_impersonating_in_read_only_mode(): void
    {
        $minutes = $this->document();
        $manager = $this->userWith(TransparencyPermissions::MANAGE);
        $manager->forceFill(['display_name' => 'Marta'])->save();
        $this->actingAs($manager);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::ReadOnly, 'log-id');

        Livewire::test(EditTransparencyDocument::class, ['record' => $minutes->getKey()])
            ->callAction(TransparencyDocumentResource::APPROVE_ACTION, data: ['approved_on' => '2027-04-10'])
            ->assertNotified(__('filament.impersonation_read_only.refused', ['name' => 'Marta']));

        $this->assertSame(MinutesApproval::Pending, $minutes->refresh()->approval());
    }

    public function test_without_the_permission_no_approval_action_runs(): void
    {
        $minutes = $this->document();
        $this->actingAs($this->userWith());

        $this->assertFalse(TransparencyDocumentResource::canEdit($minutes));
        Livewire::test(ListTransparencyDocuments::class)->assertForbidden();
    }

    private function fresh(TransparencyDocumentModel $document): TransparencyDocumentModel
    {
        return TransparencyDocumentModel::query()->findOrFail($document->id);
    }

    private function field(object $page, string $name): Field
    {
        $this->assertTrue(method_exists($page, 'getSchema'));
        $form = $page->getSchema('form');
        $this->assertInstanceOf(Schema::class, $form);
        $field = $form->getFlatFields(withHidden: true)[$name] ?? null;
        $this->assertInstanceOf(Field::class, $field);

        return $field;
    }
}
