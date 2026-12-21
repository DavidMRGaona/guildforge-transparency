<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Media;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Media\Sources\EloquentColumnMediaSource;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\RuleCopyRules;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;

/**
 * «Copias de los estatutos y las normas»: the PDF of each version's certified or registered copy,
 * kept by the core's private store under "transparency/rules/<uuid>". Visible, so the store takes
 * files there, and without ShowsMediaPreviews, like the archive's documents: the library lists them
 * as «Documento privado» and never draws, opens or offers them. Every version counts, drafts
 * included, so a file is kept while a version names it.
 *
 * Whoever opens the library need not be a member nor manage the portal: a usage is titled with the
 * kind and a date only («Estatutos · 01/05/2026»: approval, else the assembly, else creation), never
 * with the name the board wrote.
 */
final class RuleVersionCopyMediaSource extends EloquentColumnMediaSource
{
    /** Stored with each usage: never rename it */
    public const string TYPE = 'transparency.rule-copies';

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return (string) __('transparency::messages.rules.copy.media.source');
    }

    public function folders(): array
    {
        return [RuleCopyRules::FOLDER];
    }

    /**
     * No rich editor writes into the folder.
     *
     * @return list<string>
     */
    public function excludedSubfolders(): array
    {
        return [];
    }

    protected function modelClass(): string
    {
        return RuleVersionModel::class;
    }

    protected function column(): string
    {
        return 'copy_path';
    }

    protected function role(): string
    {
        return (string) __('transparency::messages.rules.copy.media.role');
    }

    protected function titleOf(Model $record): string
    {
        $kind = $record->getAttribute('kind');
        $day = $record->getAttribute('approved_on') ?? $record->getAttribute('assembly_on');
        $created = $record->getAttribute('created_at');

        $date = match (true) {
            $day instanceof DateTimeInterface => $day->format('d/m/Y'),
            $created instanceof DateTimeInterface => app(TimezoneServiceInterface::class)->format($created, 'd/m/Y'),
            default => null,
        };

        return implode(' · ', array_filter([$kind instanceof RuleKind ? $kind->label() : null, $date]));
    }

    protected function editUrlOf(Model $record, object $user): ?string
    {
        if (! Gate::forUser($user)->allows('update', $record)) {
            return null;
        }

        return RuleVersionResource::getUrl('edit', ['record' => $record]);
    }
}
