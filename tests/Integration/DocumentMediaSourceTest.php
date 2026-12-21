<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Media\Contracts\ShowsMediaPreviews;
use App\Application\Media\Services\MediaSourceRegistryInterface;
use App\Domain\Media\ValueObjects\MediaFileId;
use App\Domain\PrivateFiles\PrivateFileKind;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Filament\Media\TransparencyDocumentMediaSource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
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
        $published = $this->document(['title' => 'Acta publicada']);
        $draft = $this->document(['title' => 'Presupuesto en borrador', 'status' => DocumentStatus::Draft->value], PrivateFileKind::Csv, "a;b\n1;2\n");
        $source = app(TransparencyDocumentMediaSource::class);

        $usages = iterator_to_array($source->usages(), false);
        $byTitle = [];

        foreach ($usages as $usage) {
            $byTitle[$usage->title] = $usage;
        }

        $this->assertSame($published->file_path, $byTitle['Acta publicada']->storedPath);
        $this->assertSame($draft->file_path, $byTitle['Presupuesto en borrador']->storedPath);
        $this->assertSame($draft->id, $byTitle['Presupuesto en borrador']->recordId);
        $this->assertCount(1, $source->usagesFor($published->id));
        $this->assertSame([], $source->usagesFor('not-a-uuid'));

        $this->assertTrue($source->usesFile(new MediaFileId($draft->file_path)));
        $this->assertFalse($source->usesFile(new MediaFileId(DocumentRules::FOLDER.'0195f0c8-0000-7000-8000-000000000000')));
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
