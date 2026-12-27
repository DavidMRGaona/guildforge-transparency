<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

/**
 * Keeps the search documents of the assemblies in line with the portal. A change of one decides which
 * others are the next ones, so all of them are stored again each time: they are a few a year.
 */
final class RefreshAssemblySearchDocuments
{
    /** What a document shows of its assembly; of the link only whether there is one */
    private const array SHOWN = ['kind', 'held_at', 'second_call_at', 'place', 'online_url', 'agenda', 'status'];

    public static function register(): void
    {
        AssemblyModel::created(static fn () => self::all());
        AssemblyModel::deleted(static fn () => self::all());

        AssemblyModel::updated(static function (AssemblyModel $assembly): void {
            if ($assembly->wasChanged(self::SHOWN)) {
                self::all();
            }
        });
    }

    /** Every one again: one of them changed, or who finds them did */
    public static function all(): void
    {
        $documents = new StoredSearchDocuments(AssemblySearchSource::TYPE, 'the assemblies');

        $documents->all(static fn (): array => array_map(strval(...), AssemblyModel::query()->orderBy('id')->pluck('id')->all()));
    }
}
