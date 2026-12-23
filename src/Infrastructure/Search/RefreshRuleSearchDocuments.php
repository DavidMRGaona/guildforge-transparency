<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Search\Services\SearchIndexerInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleArticleModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Throwable;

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
 * deleting anything. What runs after the commit never fails the request: a failure is logged by
 * the exception's class and the next refresh or `search:sync` catches up.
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

            DB::afterCommit(static function () use ($id, $before): void {
                self::safely(static function () use ($id, $before): void {
                    $indexer = resolve(SearchIndexerInterface::class);

                    foreach (array_unique([...$before, ...self::anchorsOf($id)]) as $anchor) {
                        $indexer->refresh(RuleArticleSearchSource::TYPE, RuleArticleSearchKey::of($id, $anchor));
                    }
                });
            });
        });
    }

    /**
     * A version about to be deleted: its anchors are read now, before its rows go, and its
     * documents are forgotten once the transaction commits (never if it rolls back).
     */
    public static function forgetVersion(RuleVersionModel $version): void
    {
        if (! $version->status->isSearchable()) {
            return;
        }

        $id = $version->id;
        $anchors = self::anchorsOf($id);

        DB::afterCommit(static function () use ($id, $anchors): void {
            self::safely(static function () use ($id, $anchors): void {
                $indexer = resolve(SearchIndexerInterface::class);

                foreach (array_unique($anchors) as $anchor) {
                    $indexer->forget(RuleArticleSearchSource::TYPE, RuleArticleSearchKey::of($id, $anchor));
                }
            });
        });
    }

    /**
     * Every document again, once the transaction commits and before the answer goes out: the
     * settings changed who finds them. Not queued like the rest, or until the worker got to it the
     * counts of the search would tell a visitor how many articles match in rules no longer public.
     * When it cannot be done whole, each document is asked for again through the queue.
     */
    public static function all(): void
    {
        DB::afterCommit(static function (): void {
            if (self::storedAgain()) {
                return;
            }

            Log::warning('The search documents of the rules could not be brought in line with who reads them; each one is asked for again');
            self::safely(static function (): void {
                $indexer = resolve(SearchIndexerInterface::class);

                foreach (RuleVersionModel::query()->whereIn('status', RuleVersionStatus::searchableValues())->orderBy('id')->pluck('id') as $id) {
                    foreach (array_unique(self::anchorsOf((string) $id)) as $anchor) {
                        $indexer->refresh(RuleArticleSearchSource::TYPE, RuleArticleSearchKey::of((string) $id, $anchor));
                    }
                }
            });
        });
    }

    private static function storedAgain(): bool
    {
        try {
            return resolve(SearchIndexerInterface::class)->sync(RuleArticleSearchSource::TYPE)->error === null;
        } catch (Throwable) {
            return false;
        }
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

    private static function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $exception) {
            Log::warning('The search documents of the rules could not be refreshed', ['exception' => $exception::class]);
        }
    }
}
