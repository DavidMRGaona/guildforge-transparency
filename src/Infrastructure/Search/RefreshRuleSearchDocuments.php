<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleArticleModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;

/**
 * Keeps the search documents of the rules in line with their versions. Every status change and
 * every edit of the version service saves the version's row (proposing, withdrawing, bringing into
 * force and the version it repeals, repealing, editing), so the model's `saved` event is the one
 * place to follow them, not each method. Only what the documents show counts (status, name, the
 * proposal's assembly and the text), and only for a version that is or was searchable: a draft
 * edited, a version recorded as repealed or a repealed version's dates corrected ask for nothing.
 *
 * A version's articles are written again when its text changes, after its row is saved, so the
 * anchors it had are read when the row is saved and the ones it has once the transaction commits:
 * both are refreshed, and the source drops whatever is no longer an article of a searchable
 * version. Deleting a version goes through forgetVersion(), which the service calls before
 * deleting anything. How they are asked for, and what happens when it fails, is StoredSearchDocuments.
 */
final class RefreshRuleSearchDocuments
{
    /** What a document shows of its version */
    private const array SHOWN = ['status', 'name', 'assembly_on', 'source_text'];

    public static function register(): void
    {
        RuleVersionModel::saved(static function (RuleVersionModel $version): void {
            if (! $version->wasChanged(self::SHOWN) || ! self::isOrWasSearchable($version)) {
                return;
            }

            $id = $version->id;
            $before = self::anchorsOf($id);

            self::documents()->refresh(static fn (): array => self::keysOf($id, [...$before, ...self::anchorsOf($id)]));
        });
    }

    /**
     * A version about to be deleted: its anchors are read now, before its rows go, and its
     * documents are forgotten once the transaction commits (never if it rolls back).
     */
    public static function forgetVersion(RuleVersionModel $version): void
    {
        if ($version->status->isSearchable()) {
            self::documents()->forget(...self::keysOf($version->id, self::anchorsOf($version->id)));
        }
    }

    /** Every document again: the settings changed who finds them */
    public static function all(): void
    {
        self::documents()->all(static function (): iterable {
            foreach (RuleVersionModel::query()->whereIn('status', RuleVersionStatus::searchableValues())->orderBy('id')->pluck('id') as $id) {
                yield from self::keysOf((string) $id, self::anchorsOf((string) $id));
            }
        });
    }

    private static function documents(): StoredSearchDocuments
    {
        return new StoredSearchDocuments(RuleArticleSearchSource::TYPE, 'the rules');
    }

    /**
     * @param  list<string>  $anchors
     * @return list<string>
     */
    private static function keysOf(string $versionId, array $anchors): array
    {
        return array_map(static fn (string $anchor): string => RuleArticleSearchKey::of($versionId, $anchor), array_values(array_unique($anchors)));
    }

    private static function isOrWasSearchable(RuleVersionModel $version): bool
    {
        $previous = $version->getPrevious()['status'] ?? null;
        $before = $previous instanceof RuleVersionStatus ? $previous : RuleVersionStatus::tryFrom(is_string($previous) ? $previous : '');

        return $version->status->isSearchable() || $before?->isSearchable() === true;
    }

    /**
     * @return list<string>
     */
    private static function anchorsOf(string $versionId): array
    {
        return array_values(array_map(strval(...), RuleArticleModel::query()->where('version_id', $versionId)->pluck('anchor')->all()));
    }
}
