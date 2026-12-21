<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\PrivateFiles\Services\PrivateFileStoreInterface;
use App\Domain\PrivateFiles\PrivateFileKind;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use PHPUnit\Framework\Assert;
use Tests\Support\PrivateFiles\InMemoryPrivateFileStore;

/**
 * Documents with a file already in the core's in-memory private store, as if uploaded earlier.
 */
trait CreatesTransparencyDocuments
{
    protected function privateStore(): InMemoryPrivateFileStore
    {
        // Bound by the core's TestCase for every test; the application binds the real store
        /** @var mixed $store */
        $store = app(PrivateFileStoreInterface::class);
        Assert::assertInstanceOf(InMemoryPrivateFileStore::class, $store);

        return $store;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function document(array $attributes = [], PrivateFileKind $kind = PrivateFileKind::Pdf, string $contents = "%PDF-1.4\n%%EOF\n"): TransparencyDocumentModel
    {
        $stored = $this->privateStore()->put(DocumentRules::FOLDER, $contents, $kind);

        // forceFill: the approval is written only by the service, never mass-assigned
        $document = (new TransparencyDocumentModel)->forceFill([
            'title' => 'Acta de la asamblea',
            'type' => DocumentType::Minutes->value,
            'document_date' => '2026-03-15',
            'fiscal_year' => null,
            'description' => null,
            'status' => DocumentStatus::Published->value,
            'file_path' => $stored->path,
            'file_kind' => $stored->kind->value,
            'file_bytes' => $stored->bytes,
            ...$attributes,
        ]);
        $document->save();

        return $document;
    }
}
