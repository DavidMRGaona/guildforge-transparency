<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

/**
 * Keeps the search documents of the assemblies in line with their rows. Only what a document shows
 * counts; what the source does not show (a cancelled one) it drops itself when refreshed.
 */
final class RefreshAssemblySearchDocuments
{
    /** What a document shows of its assembly; of the link only whether there is one */
    private const array SHOWN = ['kind', 'held_at', 'second_call_at', 'place', 'online_url', 'agenda', 'status'];

    public static function register(): void
    {
        AssemblyModel::created(self::refresh(...));

        AssemblyModel::updated(static function (AssemblyModel $assembly): void {
            if ($assembly->wasChanged(self::SHOWN)) {
                self::refresh($assembly);
            }
        });

        AssemblyModel::deleted(static function (AssemblyModel $assembly): void {
            self::documents()->forget($assembly->id);
        });
    }

    /** Every one again: the settings changed who finds them */
    public static function all(): void
    {
        self::documents()->all(static fn (): array => array_map(strval(...), AssemblyModel::query()
            ->whereIn('status', [AssemblyStatus::Called->value, AssemblyStatus::Held->value])
            ->orderBy('id')
            ->pluck('id')
            ->all()));
    }

    private static function refresh(AssemblyModel $assembly): void
    {
        $id = $assembly->id;
        self::documents()->refresh(static fn (): array => [$id]);
    }

    private static function documents(): StoredSearchDocuments
    {
        return new StoredSearchDocuments(AssemblySearchSource::TYPE, 'the assemblies');
    }
}
