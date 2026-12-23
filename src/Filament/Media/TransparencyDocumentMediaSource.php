<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Media;

use App\Infrastructure\Media\Sources\EloquentColumnMediaSource;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

/**
 * «Documentos de transparencia»: the files of the archive, kept by the core's private store under
 * "transparency/documents/<uuid>". Visible, so the store takes files there, and without
 * ShowsMediaPreviews: the library lists them as «Documento privado» and never draws, opens or
 * offers them. Every document counts, drafts included, so a file is kept while a record names it.
 *
 * Whoever opens the library (`media.view_any`) need not be a member nor manage the portal, so a usage
 * is never titled with what the board wrote: only the document's type and date («Acta de asamblea ·
 * 15/03/2026»), drafts and published documents alike.
 */
final class TransparencyDocumentMediaSource extends EloquentColumnMediaSource
{
    /** Stored with each usage: never rename it */
    public const string TYPE = 'transparency.documents';

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return (string) __('transparency::messages.documents.media.source');
    }

    public function folders(): array
    {
        return [DocumentRules::FOLDER];
    }

    /**
     * No rich editor writes into the module's folder.
     *
     * @return list<string>
     */
    public function excludedSubfolders(): array
    {
        return [];
    }

    protected function modelClass(): string
    {
        return TransparencyDocumentModel::class;
    }

    protected function column(): string
    {
        return 'file_path';
    }

    protected function role(): string
    {
        return (string) __('transparency::messages.documents.media.role');
    }

    protected function titleOf(Model $record): string
    {
        $type = $record->getAttribute('type');
        $date = $record->getAttribute('document_date');

        return implode(' · ', array_filter([
            is_string($type) ? app(DocumentTypesInterface::class)->of($type)->name : null,
            $date instanceof DateTimeInterface ? $date->format('d/m/Y') : null,
        ]));
    }

    protected function editUrlOf(Model $record, object $user): ?string
    {
        if (! Gate::forUser($user)->allows('update', $record)) {
            return null;
        }

        return TransparencyDocumentResource::getUrl('edit', ['record' => $record]);
    }
}
