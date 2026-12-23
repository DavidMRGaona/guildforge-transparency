<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\PrivateFiles\DTOs\StoredPrivateFileDTO;
use App\Application\PrivateFiles\Services\PrivateFileStoreInterface;
use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Domain\PrivateFiles\PrivateFileKind;
use App\Domain\PrivateFiles\PrivateFileRefusal;
use App\Domain\PrivateFiles\PrivateFileRules;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\StoreRunningAfterStoring;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * Every write of the archive: the file goes to the core's private store (only its path, kind and
 * size are kept, never its name or an address of the store) and is let go of when the record no
 * longer names it.
 */
final class DocumentServiceTest extends ModuleTestCase
{
    use BuildsDocumentTypes;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function tearDown(): void
    {
        $this->removePrivateFileFixtures();

        parent::tearDown();
    }

    public function test_creating_stores_the_file_in_the_module_folder_and_keeps_only_its_path_kind_and_size(): void
    {
        $id = $this->service()->create($this->data(DocumentType::AnnualAccounts, 2025), $this->xlsxFixture(name: 'cuentas-2025-ORIGINAL.xlsx'));

        $document = TransparencyDocumentModel::query()->findOrFail($id);
        $this->assertSame('Cuentas anuales', $document->title);
        $this->assertSame(DocumentType::AnnualAccounts->value, $document->type);
        $this->assertSame(2025, $document->fiscal_year);
        $this->assertSame('2026-03-15', $document->document_date->format('Y-m-d'));
        $this->assertStringStartsWith(DocumentRules::FOLDER, $document->file_path);
        $this->assertTrue(PrivateFileRules::isPath($document->file_path));
        $this->assertSame(PrivateFileKind::Xlsx, $document->file_kind);
        $this->assertSame($this->privateStore()->files[$document->file_path]['kind'], PrivateFileKind::Xlsx);
        $this->assertSame(strlen($this->privateStore()->files[$document->file_path]['contents']), $document->file_bytes);
        $this->assertStringNotContainsString('ORIGINAL', json_encode($document->getAttributes(), JSON_THROW_ON_ERROR));
    }

    public function test_a_file_of_another_kind_is_refused_and_nothing_is_saved(): void
    {
        // An HTML page named like a spreadsheet, and a macro-enabled workbook
        $files = [
            $this->fixture("<!DOCTYPE html>\n<html><body><script>alert(1)</script></body></html>\n"),
            $this->xlsxFixture('application/vnd.ms-excel.sheet.macroEnabled.main+xml', name: 'book.xlsm'),
        ];

        foreach ($files as $file) {
            try {
                $this->service()->create($this->data(), $file);
                $this->fail('A file of another kind was stored');
            } catch (PrivateFileRefusedException $exception) {
                $this->assertSame(PrivateFileRefusal::KindNotAccepted, $exception->reason);
            }
        }

        $this->assertSame(0, TransparencyDocumentModel::query()->count());
        $this->assertSame([], $this->privateStore()->files);
    }

    public function test_storing_is_refused_while_impersonating(): void
    {
        $this->privateStore()->impersonating = true;

        try {
            $this->service()->create($this->data(), $this->pdfFixture());
            $this->fail('A file was stored while impersonating');
        } catch (PrivateFileRefusedException $exception) {
            $this->assertSame(PrivateFileRefusal::Impersonating, $exception->reason);
        }

        $this->assertSame(0, TransparencyDocumentModel::query()->count());
    }

    public function test_an_unreachable_store_saves_nothing(): void
    {
        $this->privateStore()->unavailable = true;

        try {
            $this->service()->create($this->data(), $this->pdfFixture());
            $this->fail('A document was saved without its file');
        } catch (PrivateFileUnavailableException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, TransparencyDocumentModel::query()->count());
    }

    public function test_updating_without_a_file_keeps_it(): void
    {
        $document = $this->document();

        $this->service()->update($document->id, $this->data(status: DocumentStatus::Draft));

        $document->refresh();
        $this->assertSame(DocumentStatus::Draft, $document->status);
        $this->assertArrayHasKey($document->file_path, $this->privateStore()->files);
        $this->assertSame([], $this->privateStore()->released);
    }

    public function test_replacing_the_file_lets_go_of_the_previous_one(): void
    {
        $document = $this->document();
        $previous = $document->file_path;

        $this->service()->update($document->id, $this->data(), $this->fixture("fecha;importe\n2026-01-01;10\n"));

        $document->refresh();
        $this->assertNotSame($previous, $document->file_path);
        $this->assertSame(PrivateFileKind::Csv, $document->file_kind);
        $this->assertSame([$previous], $this->privateStore()->released);
        $this->assertArrayHasKey($document->file_path, $this->privateStore()->files);
    }

    public function test_a_refused_replacement_keeps_the_previous_file(): void
    {
        $document = $this->document(['title' => 'Antes']);
        $previous = $document->file_path;

        try {
            $this->service()->update($document->id, $this->data(), $this->fixture("<html><body>no</body></html>\n"));
            $this->fail('A file of another kind replaced the document');
        } catch (PrivateFileRefusedException) {
            $this->addToAssertionCount(1);
        }

        $document->refresh();
        $this->assertSame('Antes', $document->title);
        $this->assertSame($previous, $document->file_path);
        $this->assertSame([], $this->privateStore()->released);
    }

    public function test_a_save_that_fails_after_storing_lets_go_of_the_new_file(): void
    {
        TransparencyDocumentModel::creating(static function (): never {
            throw new RuntimeException('insert failed');
        });

        try {
            $this->service()->create($this->data(), $this->pdfFixture());
            $this->fail('The failed insert was swallowed');
        } catch (RuntimeException $exception) {
            $this->assertSame('insert failed', $exception->getMessage());
        }

        $this->assertCount(1, $this->privateStore()->released);
        $this->assertSame([], $this->privateStore()->files);
    }

    public function test_a_document_deleted_while_its_new_file_was_stored_lets_go_of_the_new_file_only(): void
    {
        $document = $this->document();
        $previous = $document->file_path;
        $memory = $this->privateStore();
        $stored = [];
        $this->app->instance(PrivateFileStoreInterface::class, new StoreRunningAfterStoring(
            $memory,
            static function (StoredPrivateFileDTO $file) use ($document, &$stored): void {
                $stored[] = $file->path;
                // Another request deletes the row, not through the service: the previous file stays put
                TransparencyDocumentModel::query()->whereKey($document->id)->delete();
            },
        ));

        try {
            app(DocumentServiceInterface::class)->update($document->id, $this->data(), $this->pdfFixture('nuevo'));
            $this->fail('A document deleted meanwhile was updated');
        } catch (DocumentNotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->assertCount(1, $stored);
        $this->assertSame($stored, $memory->released);
        $this->assertArrayHasKey($previous, $memory->files);
    }

    public function test_updating_a_document_that_is_gone_stores_nothing(): void
    {
        $this->expectException(DocumentNotFoundException::class);

        try {
            $this->service()->update('0195f0c8-0000-7000-8000-000000000000', $this->data(), $this->pdfFixture());
        } finally {
            $this->assertSame([], $this->privateStore()->files);
        }
    }

    public function test_deleting_lets_go_of_the_file(): void
    {
        $document = $this->document();

        $this->service()->delete($document->id);

        $this->assertNull(TransparencyDocumentModel::query()->find($document->id));
        $this->assertSame([$document->file_path], $this->privateStore()->released);
    }

    public function test_a_deletion_the_store_refuses_keeps_the_document(): void
    {
        $document = $this->document();
        $this->privateStore()->impersonating = true;

        try {
            $this->service()->delete($document->id);
            $this->fail('A document was deleted while impersonating');
        } catch (PrivateFileRefusedException $exception) {
            $this->assertSame(PrivateFileRefusal::Impersonating, $exception->reason);
        }

        $this->assertNotNull(TransparencyDocumentModel::query()->find($document->id));
    }

    public function test_deleting_a_document_that_is_gone_says_so(): void
    {
        $this->expectException(DocumentNotFoundException::class);

        $this->service()->delete('not-a-uuid');
    }

    private function service(): DocumentServiceInterface
    {
        return app(DocumentServiceInterface::class);
    }

    private function data(DocumentType $type = DocumentType::Minutes, ?int $fiscalYear = null, DocumentStatus $status = DocumentStatus::Published): DocumentDataDTO
    {
        return DocumentDataDTO::fromInput(
            $type === DocumentType::AnnualAccounts ? 'Cuentas anuales' : 'Acta de la asamblea',
            self::platformType($type),
            '2026-03-15',
            $fiscalYear,
            null,
            $status,
            2026,
        );
    }
}
