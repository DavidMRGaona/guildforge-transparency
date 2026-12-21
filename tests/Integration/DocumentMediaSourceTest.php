<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Media\Contracts\ShowsMediaPreviews;
use App\Application\Media\Services\MediaIndexerInterface;
use App\Application\Media\Services\MediaSourceRegistryInterface;
use App\Domain\Media\ValueObjects\MediaFileId;
use App\Domain\PrivateFiles\PrivateFileKind;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Filament\Media\TransparencyDocumentMediaSource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\RecordingMediaIndexer;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Documentos de transparencia» in the media library: the module's folder is claimed, so the private
 * store takes files there and the library keeps them while a document names them, drafts included.
 * No preview is ever declared.
 */
final class DocumentMediaSourceTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesTransparencyDocuments;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_the_module_registers_a_visible_source_claiming_its_folder_without_previews(): void
    {
        $source = app(MediaSourceRegistryInterface::class)->claimingSource(new MediaFileId(DocumentRules::FOLDER.'0195f0c8-0000-7000-8000-000000000000'));

        $this->assertInstanceOf(TransparencyDocumentMediaSource::class, $source);
        $this->assertSame('transparency.documents', $source->type());
        $this->assertSame([DocumentRules::FOLDER], $source->folders());
        $this->assertSame([], $source->excludedSubfolders());
        $this->assertFalse($source->hidden());
        $this->assertNotContains(ShowsMediaPreviews::class, class_implements($source));
    }

    public function test_every_document_uses_its_file_drafts_included(): void
    {
        $published = $this->document(['title' => 'Acta publicada', 'document_date' => '2026-03-10']);
        $draft = $this->document([
            'title' => 'Presupuesto en borrador',
            'type' => DocumentType::Budget->value,
            'fiscal_year' => 2026,
            'document_date' => '2026-01-05',
            'status' => DocumentStatus::Draft->value,
        ], PrivateFileKind::Csv, "a;b\n1;2\n");
        $source = app(TransparencyDocumentMediaSource::class);

        $byRecord = [];

        foreach ($source->usages() as $usage) {
            $byRecord[$usage->recordId] = $usage;
        }

        $this->assertSame($published->file_path, $byRecord[$published->id]->storedPath);
        $this->assertSame($draft->file_path, $byRecord[$draft->id]->storedPath);
        $this->assertCount(1, $source->usagesFor($published->id));
        $this->assertSame([], $source->usagesFor('not-a-uuid'));

        $this->assertTrue($source->usesFile(new MediaFileId($draft->file_path)));
        $this->assertFalse($source->usesFile(new MediaFileId(DocumentRules::FOLDER.'0195f0c8-0000-7000-8000-000000000000')));
    }

    /**
     * Whoever opens the library need not be a member: never the title the board wrote, drafts or not.
     */
    public function test_usages_are_named_by_type_and_date_never_by_their_title(): void
    {
        $published = $this->document(['title' => 'Acta con datos personales', 'document_date' => '2026-03-10']);
        $draft = $this->document(['title' => 'Despidos previstos', 'type' => DocumentType::Other->value, 'document_date' => '2026-01-05', 'status' => DocumentStatus::Draft->value]);
        $source = app(TransparencyDocumentMediaSource::class);

        $this->assertSame('Acta de asamblea · 10/03/2026', $source->usagesFor($published->id)[0]->title);
        $this->assertSame('Otro documento · 05/01/2026', $source->usagesFor($draft->id)[0]->title);
    }

    public function test_the_index_is_refreshed_when_a_document_is_created_changed_or_deleted(): void
    {
        $indexer = new RecordingMediaIndexer;
        $this->app->instance(MediaIndexerInterface::class, $indexer);

        $document = $this->document();
        $this->assertSame([[TransparencyDocumentMediaSource::TYPE, $document->id]], $indexer->refreshed);

        // What the library does not show changes nothing in the index
        $document->update(['title' => 'Otro título', 'description' => 'Otra descripción', 'status' => DocumentStatus::Draft->value]);
        $this->assertSame(1, $indexer->calls());

        $document->update(['document_date' => '2026-04-01']);
        $document->update(['type' => DocumentType::Notices->value]);
        $this->assertSame(3, $indexer->calls());

        $document->delete();
        $this->assertSame(4, $indexer->calls());
        $this->assertSame([TransparencyDocumentMediaSource::TYPE, $document->id], $indexer->last());
    }

    public function test_the_edit_link_is_only_for_who_manages_the_portal(): void
    {
        $this->registerOnAdminPanel([TransparencyDocumentResource::class]);
        $document = $this->document();
        $source = app(TransparencyDocumentMediaSource::class);

        $this->assertNull($source->editUrl($document->id, $this->panelAccountWith([])));
        $this->assertSame(
            TransparencyDocumentResource::getUrl('edit', ['record' => $document]),
            $source->editUrl($document->id, $this->panelAccountWith([TransparencyPermissions::MANAGE])),
        );
    }
}
