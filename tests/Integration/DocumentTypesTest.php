<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Media\Services\MediaIndexerInterface;
use App\Application\PrivateFiles\Services\PrivateFileStoreInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\DocumentTypeRules;
use Modules\Transparency\Domain\Enums\DocumentRefusal;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\DocumentTypeRefusal;
use Modules\Transparency\Domain\Enums\MinutesApproval;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;
use Modules\Transparency\Domain\Exceptions\DocumentTypeRefusedException;
use Modules\Transparency\Filament\Media\TransparencyDocumentMediaSource;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\RecordingMediaIndexer;
use Modules\Transparency\Tests\Support\StoreRunningAfterStoring;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * The types of document of an association: the platform's six, which keep what they do whatever they
 * are called, and its own. Only what was changed is stored: without a row everything is as it was.
 */
final class DocumentTypesTest extends ModuleTestCase
{
    use BuildsDocumentTypes;
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;

    private const array PLATFORM = ['minutes', 'notices', 'annual_accounts', 'budget', 'activity_report', 'other'];

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function tearDown(): void
    {
        $this->removePrivateFileFixtures();

        parent::tearDown();
    }

    public function test_without_anything_stored_the_types_are_the_platforms_as_they_come(): void
    {
        $this->assertSame(self::PLATFORM, $this->keys());
        $this->assertSame(0, DocumentTypeModel::query()->count());

        $minutes = $this->typeOf('minutes');
        $this->assertSame('Acta de asamblea', $minutes->name);
        $this->assertSame('Actas de asamblea', $minutes->groupName);
        $this->assertFalse($minutes->byFiscalYear);
        $this->assertTrue($minutes->inUse);
        $this->assertTrue($minutes->is(DocumentType::Minutes));
        $this->assertTrue($this->typeOf('budget')->byFiscalYear);
    }

    public function test_an_own_type_has_a_key_that_never_changes_and_comes_before_the_other_documents(): void
    {
        $key = $this->ownType("  Convenio\u{200B} \n marco ", ' Convenios ', byFiscalYear: true);

        $this->assertMatchesRegularExpression('/^own_[0-9a-z]{26}$/', $key);
        $this->assertSame(['minutes', 'notices', 'annual_accounts', 'budget', 'activity_report', $key, 'other'], $this->keys());

        $type = $this->typeOf($key);
        $this->assertSame('Convenio marco', $type->name);
        $this->assertSame('Convenios', $type->groupName);
        $this->assertTrue($type->byFiscalYear);
        $this->assertNull($type->platform);

        $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acuerdo', 'Acuerdos', true));
        $this->assertSame('Acuerdo', $this->typeOf($key)->name);
    }

    public function test_a_name_needs_something_to_see(): void
    {
        foreach ([[" \u{200B} ", 'Convenios'], ['Convenio', "\u{FE0F}"]] as [$name, $group]) {
            try {
                DocumentTypeDataDTO::fromInput($name, $group, false);
                $this->fail('A type without a name was taken');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_own_type_may_say_what_it_is_for(): void
    {
        $key = $this->ownType(description: "  Reuniones de los\u{200B} \n grupos de trabajo ");
        $this->assertSame('Reuniones de los grupos de trabajo', $this->typeOf($key)->description);

        $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta de reunión', 'Actas de reuniones', false, str_repeat('á', DocumentTypeRules::DESCRIPTION_MAX_LENGTH + 1)));
        $this->assertSame(str_repeat('á', 120), $this->typeOf($key)->description);

        foreach ([null, '', " \u{200B} "] as $nothing) {
            $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta de reunión', 'Actas de reuniones', false, $nothing));
            $this->assertNull($this->typeOf($key)->description);
        }
    }

    public function test_what_a_type_is_said_to_be_for_ends_with_its_fiscal_year(): void
    {
        $said = fn (bool $byFiscalYear, ?string $description): ?string => new DocumentTypeDTO('own_x', 'Póliza', 'Seguros', $byFiscalYear, true, description: $description)->about();

        $this->assertNull($said(false, null));
        $this->assertSame('Va por ejercicio.', $said(true, null));
        $this->assertSame('Pólizas del local', $said(false, 'Pólizas del local'));
        $this->assertSame('Pólizas del local. Va por ejercicio.', $said(true, 'Pólizas del local'));
        $this->assertSame('Pólizas del local. Va por ejercicio.', $said(true, 'Pólizas del local.'));
        $this->assertSame('¿Pólizas? Va por ejercicio.', $said(true, '¿Pólizas?'));
        $this->assertSame('Pólizas (local). Va por ejercicio.', $said(true, 'Pólizas (local)'));
    }

    /** What it does is what it says: neither a forged call nor a row written by hand changes it */
    public function test_a_platform_type_keeps_its_own_sentence(): void
    {
        $this->types()->update('budget', DocumentTypeDataDTO::fromInput('Presupuesto anual', 'Presupuestos', true, 'Lo que sea'));
        $this->assertNull(DocumentTypeModel::query()->findOrFail('budget')->description);

        DocumentTypeModel::query()->whereKey('budget')->update(['description' => 'Lo que sea']);
        app(DocumentTypesInterface::class)->reload();
        $this->assertNull($this->typeOf('budget')->description);
        $this->assertSame('Va por ejercicio.', $this->typeOf('budget')->about());
    }

    public function test_types_saved_before_there_were_descriptions_keep_everything(): void
    {
        $key = $this->ownType('Convenio', 'Convenios', byFiscalYear: true, description: 'Con otras entidades');
        $this->types()->update('minutes', DocumentTypeDataDTO::fromInput('Acta general', 'Actas generales', false));
        $this->types()->stopUsing($key);
        $stored = static fn (): array => DB::table('transparency_document_types')->orderBy('key')->get(['key', 'name', 'group_name', 'by_fiscal_year', 'position', 'in_use'])->map(static fn (object $row): array => (array) $row)->all();
        $before = $stored();
        $migration = require __DIR__.'/../../database/migrations/2026_12_23_200001_add_description_to_transparency_document_types_table.php';
        $this->assertIsObject($migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('transparency_document_types', 'description'));
        $this->assertSame($before, $stored());

        $migration->up();
        app(DocumentTypesInterface::class)->reload();
        $this->assertSame($before, $stored());
        $this->assertNull($this->typeOf($key)->description);
        $this->assertSame('Convenio', $this->typeOf($key)->name);
    }

    public function test_two_types_never_share_a_name_whatever_the_capitals(): void
    {
        $key = $this->ownType('Convenio', 'Convenios');

        $this->assertRefused(DocumentTypeRefusal::NameTaken, fn () => $this->ownType('CONVENIO', 'Otros convenios'));
        $this->assertRefused(DocumentTypeRefusal::GroupNameTaken, fn () => $this->ownType('Otro convenio', 'convenios'));
        $this->assertRefused(DocumentTypeRefusal::NameTaken, fn () => $this->ownType('acta de ASAMBLEA', 'Actas varias'));
        $this->assertRefused(DocumentTypeRefusal::NameTaken, fn () => $this->types()->update('minutes', DocumentTypeDataDTO::fromInput('convenio', 'Actas', false)));

        // Its own name is not taken by itself
        $this->types()->update($key, DocumentTypeDataDTO::fromInput('CONVENIO', 'Convenios', false));
        $this->assertSame('CONVENIO', $this->typeOf($key)->name);
    }

    /** The accent written apart ("o" + U+0301), as some keyboards and files give it, reads the same */
    public function test_two_ways_of_writing_an_accent_are_one_name(): void
    {
        $key = $this->ownType("Acta de reunio\u{301}n", "Actas de comisio\u{301}n");

        $this->assertSame('Acta de reunión', $this->typeOf($key)->name);
        $this->assertSame('Actas de comisión', $this->typeOf($key)->groupName);
        $this->assertSame(DocumentTypeRules::comparable('REUNIÓN'), DocumentTypeRules::comparable("reunio\u{301}n"));
        $this->assertRefused(DocumentTypeRefusal::NameTaken, fn (): string => $this->ownType('Acta de reunión', 'Otras actas'));
        $this->assertRefused(DocumentTypeRefusal::NameTaken, fn (): string => $this->ownType("Acta de reunio\u{301}n", 'Otras actas'));
    }

    public function test_a_failed_reading_is_tried_again_in_the_same_request(): void
    {
        $key = $this->ownType('Convenio', 'Convenios');
        $types = app(DocumentTypesInterface::class);
        $types->reload();
        Schema::rename('transparency_document_types', 'transparency_document_types_away');

        try {
            DB::transaction(static fn (): ?DocumentTypeDTO => $types->find($key));
            $this->fail('The table was not there.');
        } catch (QueryException) {
            // As a connection lost for a moment
        }

        Schema::rename('transparency_document_types_away', 'transparency_document_types');
        $this->assertSame('Convenio', $types->find($key)?->name);
    }

    /** The version before knows the platform's six types only and fails on any other */
    public function test_taking_the_module_back_leaves_no_document_of_a_type_it_cannot_read(): void
    {
        $byYear = $this->ownType('Póliza de seguro', 'Seguros', byFiscalYear: true);
        $byDate = $this->ownType('Convenio', 'Convenios');
        $insurance = $this->document(['type' => $byYear, 'fiscal_year' => 2026]);
        $agreement = $this->document(['type' => $byDate, 'status' => DocumentStatus::Draft->value]);
        $budget = $this->document(['type' => 'budget', 'fiscal_year' => 2026]);
        $migration = require __DIR__.'/../../database/migrations/2026_12_23_100001_create_transparency_document_types_table.php';
        $this->assertIsObject($migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));

        $migration->down();

        $this->assertFalse(Schema::hasTable('transparency_document_types'));
        $stored = static fn (TransparencyDocumentModel $document): array => (array) DB::table('transparency_documents')->where('id', $document->id)->first(['type', 'fiscal_year', 'status']);
        $this->assertSame(['type' => 'other', 'fiscal_year' => null, 'status' => 'published'], $stored($insurance));
        $this->assertSame(['type' => 'other', 'fiscal_year' => null, 'status' => 'draft'], $stored($agreement));
        $this->assertSame(['type' => 'budget', 'fiscal_year' => 2026, 'status' => 'published'], $stored($budget));

        $migration->up();
        app(DocumentTypesInterface::class)->reload();
        $this->assertSame(self::PLATFORM, $this->keys());
    }

    public function test_there_are_thirty_types_at_most_counting_the_platforms(): void
    {
        for ($i = count(self::PLATFORM); $i < DocumentTypeRules::MAX_TYPES; $i++) {
            $this->ownType('Tipo '.$i, 'Tipos '.$i);
        }

        $this->assertCount(30, $this->keys());
        $this->assertRefused(DocumentTypeRefusal::TooMany, fn () => $this->ownType());
    }

    public function test_renamed_minutes_do_what_minutes_do(): void
    {
        $this->types()->update('minutes', DocumentTypeDataDTO::fromInput('Convocatoria antigua', 'Libro de actas', false));

        $assembly = $this->assembly();
        $id = $this->documents()->create($this->data($this->typeOf('minutes'), assemblyId: $assembly->id), $this->pdfFixture());
        $document = TransparencyDocumentModel::query()->findOrFail($id);

        $this->assertSame('minutes', $document->type);
        $this->assertSame($assembly->id, $document->assembly_id);
        $this->assertSame(MinutesApproval::Pending, $document->approval());
        $this->assertSame([$id], $assembly->minutes()->pluck('id')->all());

        $this->documents()->approve($id, '2026-03-20', null);
        $this->assertSame(MinutesApproval::Approved, $document->refresh()->approval());

        // And a type of the association called as the minutes were is only a name
        $own = $this->ownType('Acta de asamblea', 'Actas de asamblea');
        $lookalike = TransparencyDocumentModel::query()->findOrFail(
            $this->documents()->create($this->data($this->typeOf($own), assemblyId: $assembly->id), $this->pdfFixture()),
        );
        $this->assertNull($lookalike->approval());
        $this->assertNull($lookalike->assembly_id);
        $this->assertRefusedDocument(DocumentRefusal::NotMinutes, fn () => $this->documents()->approve($lookalike->id, '2026-03-20', null));
    }

    public function test_a_platform_type_goes_back_to_its_own_name(): void
    {
        $this->types()->update('minutes', DocumentTypeDataDTO::fromInput('Acta general', 'Actas de asamblea', false));
        $renamed = DocumentTypeModel::query()->findOrFail('minutes');
        $this->assertSame('Acta general', $renamed->name);
        // What was left as it came is not stored: it stays translated
        $this->assertNull($renamed->group_name);
        $this->assertTrue($this->typeOf('minutes')->renamed);

        $this->types()->restoreNames('minutes');
        $this->assertSame('Acta de asamblea', $this->typeOf('minutes')->name);
        $this->assertFalse($this->typeOf('minutes')->renamed);
    }

    public function test_the_original_name_may_be_taken_by_then(): void
    {
        $this->types()->update('minutes', DocumentTypeDataDTO::fromInput('Acta general', 'Actas generales', false));
        $this->ownType('Acta de asamblea', 'Actas de otras asambleas');

        $this->assertRefused(DocumentTypeRefusal::NameTaken, fn () => $this->types()->restoreNames('minutes'));
        $this->assertSame('Acta general', $this->typeOf('minutes')->name);
    }

    public function test_a_platform_type_is_neither_deleted_nor_sorted_another_way(): void
    {
        $this->assertRefused(DocumentTypeRefusal::OfThePlatform, fn () => $this->types()->delete('minutes'));
        $this->assertRefused(DocumentTypeRefusal::OfThePlatform, fn () => $this->types()->update('minutes', DocumentTypeDataDTO::fromInput('Acta', 'Actas', true)));
    }

    public function test_an_own_type_is_deleted_only_without_documents_drafts_included(): void
    {
        $key = $this->ownType();
        $draft = $this->document(['type' => $key, 'status' => DocumentStatus::Draft->value]);

        $refusal = $this->assertRefused(DocumentTypeRefusal::HasDocuments, fn () => $this->types()->delete($key));
        $this->assertSame(1, $refusal->documents);

        $draft->delete();
        $this->types()->delete($key);
        $this->assertSame(self::PLATFORM, $this->keys());
        $this->assertRefused(DocumentTypeRefusal::Gone, fn () => $this->types()->delete($key));
    }

    public function test_its_way_of_sorting_changes_only_without_documents(): void
    {
        $key = $this->ownType();
        $document = $this->document(['type' => $key]);

        $this->assertRefused(DocumentTypeRefusal::SortingLocked, fn () => $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta', 'Actas', true)));

        $document->delete();
        $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta', 'Actas', true));
        $this->assertTrue($this->typeOf($key)->byFiscalYear);
    }

    public function test_a_type_no_longer_used_takes_no_documents_and_keeps_its_own(): void
    {
        $key = $this->ownType();
        $kept = $this->document(['type' => $key]);
        $elsewhere = $this->document(['type' => 'other']);
        $this->types()->stopUsing($key);

        $type = $this->typeOf($key);
        $this->assertFalse($type->inUse);
        $this->assertNotContains($key, $this->offered());
        $this->assertContains($key, $this->offered($key));

        // Its documents are edited without changing their type
        $this->documents()->update($kept->id, $this->data($type, title: 'Corregida'));
        $this->assertSame('Corregida', $kept->refresh()->title);

        // Nobody else joins it
        $this->assertRefusedDocument(DocumentRefusal::TypeNotInUse, fn () => $this->documents()->create($this->data($type), $this->pdfFixture()));
        $this->assertRefusedDocument(DocumentRefusal::TypeNotInUse, fn () => $this->documents()->update($elsewhere->id, $this->data($type)));
        $this->assertCount(2, $this->privateStore()->files);

        $this->types()->useAgain($key);
        $this->documents()->update($elsewhere->id, $this->data($this->typeOf($key)));
        $this->assertSame($key, $elsewhere->refresh()->type);
    }

    public function test_there_is_always_where_to_put_a_document(): void
    {
        $this->assertRefused(DocumentTypeRefusal::AlwaysInUse, fn () => $this->types()->stopUsing('other'));

        $this->types()->stopUsing('budget');
        $this->assertNotContains('budget', $this->offered());
        $this->assertContains('budget', $this->keys());
    }

    public function test_the_order_is_the_chosen_one(): void
    {
        $key = $this->ownType();
        $order = [$key, 'other', 'budget', 'minutes', 'notices', 'annual_accounts', 'activity_report'];
        $this->types()->reorder($order);
        $this->assertSame($order, $this->keys());

        // «Otros documentos» is no longer the last: a new one goes to the end
        $last = $this->ownType('Póliza', 'Seguros');
        $this->assertSame([...$order, $last], $this->keys());

        // With it last again, a new one goes before it
        $this->types()->reorder([$last, $key, 'budget', 'minutes', 'notices', 'annual_accounts', 'activity_report', 'other']);
        $another = $this->ownType('Protocolo', 'Protocolos');
        $this->assertSame([$last, $key, 'budget', 'minutes', 'notices', 'annual_accounts', 'activity_report', $another, 'other'], $this->keys());
    }

    public function test_an_order_of_other_types_than_those_there_are_is_refused(): void
    {
        $orders = [['minutes'], [...self::PLATFORM, 'own_nothing'], [...self::PLATFORM, 'other'], ['minutes', 'minutes', 'annual_accounts', 'budget', 'activity_report', 'other']];

        foreach ($orders as $order) {
            $this->assertRefused(DocumentTypeRefusal::ListChanged, fn () => $this->types()->reorder($order));
        }

        $this->assertSame(self::PLATFORM, $this->keys());
    }

    public function test_a_type_deleted_while_its_document_was_being_saved_leaves_no_document_nor_file(): void
    {
        $key = $this->ownType();
        $data = $this->data($this->typeOf($key));
        $store = $this->privateStore();
        $this->app->instance(PrivateFileStoreInterface::class, new StoreRunningAfterStoring($store, fn () => $this->types()->delete($key)));

        $this->assertRefusedDocument(DocumentRefusal::TypeGone, fn () => $this->documents()->create($data, $this->pdfFixture()));
        $this->assertSame(0, TransparencyDocumentModel::query()->count());
        $this->assertSame([], $store->files);
    }

    public function test_a_type_sorted_another_way_meanwhile_refuses_the_document(): void
    {
        $key = $this->ownType();
        $data = $this->data($this->typeOf($key));
        $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta de reunión', 'Actas de reuniones', true));

        $this->assertRefusedDocument(DocumentRefusal::TypeChangedMeanwhile, fn () => $this->documents()->create($data, $this->pdfFixture()));
    }

    public function test_a_key_nobody_knows_reads_as_other_documents_and_is_logged(): void
    {
        $log = Log::spy();

        $this->assertNull(app(DocumentTypesInterface::class)->find('own_lost'));
        $this->assertSame('other', app(DocumentTypesInterface::class)->of('own_lost')->key);

        $log->shouldHaveReceived('warning')->once()->withArgs(static fn (string $message, array $context): bool => $context === ['type' => 'own_lost']);
    }

    public function test_the_documents_are_counted_by_type_drafts_and_unknown_keys_included(): void
    {
        $key = $this->ownType();
        $this->document(['type' => $key]);
        $this->document(['type' => $key, 'status' => DocumentStatus::Draft->value]);
        $this->document(['type' => 'other']);
        $this->document(['type' => 'own_lost']);

        $counts = $this->types()->documentCounts();
        $this->assertSame(2, $counts[$key]);
        $this->assertSame(2, $counts['other']);
        $this->assertSame(0, $counts['minutes']);
    }

    public function test_renaming_describing_and_sorting_types_tell_nobody_and_change_no_document(): void
    {
        $key = $this->ownType();
        $document = $this->document(['type' => $key]);
        $before = $document->refresh()->getAttributes();
        $this->travel(2)->days();
        Queue::fake();

        $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta', 'Actas', false));
        $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta', 'Actas', false, 'Reuniones de grupo'));
        $this->types()->reorder([$key, ...self::PLATFORM]);

        $this->assertSame($before, $document->refresh()->getAttributes());
        Queue::assertNotPushed(SendPublicationNoticeJob::class);
        $this->assertDatabaseCount('transparency_notice_waits', 0);
    }

    public function test_the_library_names_the_files_again_when_their_type_is_renamed(): void
    {
        $key = $this->ownType();
        $document = $this->document(['type' => $key]);
        $minutes = $this->document();
        $indexer = new RecordingMediaIndexer;
        $this->app->instance(MediaIndexerInterface::class, $indexer);

        // Only the name of a document is shown there
        $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta de reunión', 'Reuniones', false, 'De los grupos'));
        $this->types()->stopUsing($key);
        $this->assertSame([], $indexer->refreshed);

        $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta de grupo', 'Reuniones', false));
        $this->types()->update('minutes', DocumentTypeDataDTO::fromInput('Acta general', 'Actas de asamblea', false));
        $this->types()->restoreNames('minutes');

        $type = TransparencyDocumentMediaSource::TYPE;
        $this->assertSame([[$type, $document->id], [$type, $minutes->id], [$type, $minutes->id]], $indexer->refreshed);
        $this->assertSame('Acta de grupo · 15/03/2026', app(TransparencyDocumentMediaSource::class)->usagesFor($document->id)[0]->title);
    }

    private function types(): DocumentTypeServiceInterface
    {
        return app(DocumentTypeServiceInterface::class);
    }

    private function documents(): DocumentServiceInterface
    {
        return app(DocumentServiceInterface::class);
    }

    /**
     * @return list<string>
     */
    private function keys(): array
    {
        return array_map(static fn (DocumentTypeDTO $type): string => $type->key, app(DocumentTypesInterface::class)->all());
    }

    /**
     * @return list<string>
     */
    private function offered(?string $current = null): array
    {
        return array_map(static fn (DocumentTypeDTO $type): string => $type->key, app(DocumentTypesInterface::class)->offered($current));
    }

    private function data(DocumentTypeDTO $type, string $title = 'Un documento', ?string $assemblyId = null): DocumentDataDTO
    {
        return DocumentDataDTO::fromInput($title, $type, '2026-03-15', null, null, DocumentStatus::Published, 2026, $assemblyId);
    }

    private function assertRefused(DocumentTypeRefusal $reason, callable $change): DocumentTypeRefusedException
    {
        try {
            $change();
        } catch (DocumentTypeRefusedException $exception) {
            $this->assertSame($reason, $exception->reason);

            return $exception;
        }

        $this->fail('Not refused: '.$reason->value);
    }

    private function assertRefusedDocument(DocumentRefusal $reason, callable $change): void
    {
        try {
            $change();
        } catch (DocumentRefusedException $exception) {
            $this->assertSame($reason, $exception->reason);

            return;
        }

        $this->fail('Not refused: '.$reason->value);
    }
}
