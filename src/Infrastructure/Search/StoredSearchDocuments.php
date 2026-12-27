<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Search\Services\SearchIndexerInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks the core to keep the stored search documents of one source in line, always once the
 * transaction commits and never when it rolls back. What runs then never fails the request: a
 * failure is logged by the exception's class, and the next refresh or `search:sync` catches up.
 */
final readonly class StoredSearchDocuments
{
    /**
     * @param  string  $type  the source's
     * @param  string  $of  what the documents are of, for the log («the rules»)
     */
    public function __construct(
        private string $type,
        private string $of,
    ) {}

    /**
     * @param  Closure(): iterable<string>  $ids  asked for after the commit
     */
    public function refresh(Closure $ids): void
    {
        DB::afterCommit(function () use ($ids): void {
            $this->refreshNow($ids);
        });
    }

    public function forget(string ...$ids): void
    {
        DB::afterCommit(function () use ($ids): void {
            $this->safely(static function (SearchIndexerInterface $indexer, string $type) use ($ids): void {
                foreach (array_unique($ids) as $id) {
                    $indexer->forget($type, $id);
                }
            });
        });
    }

    /**
     * Every document again, before the answer goes out: who finds them changed, or which ones there
     * are. Not queued like the rest, or until the worker got to it the counts of the search would tell
     * a visitor how many match in something no longer public. When it cannot be done whole, each
     * document is asked for again through the queue.
     *
     * @param  Closure(): iterable<string>  $ids  every one there may be
     */
    public function all(Closure $ids): void
    {
        DB::afterCommit(function () use ($ids): void {
            if ($this->storedAgain()) {
                return;
            }

            Log::warning('The search documents of '.$this->of.' could not be brought in line with who reads them; each one is asked for again');
            $this->refreshNow($ids);
        });
    }

    /**
     * @param  Closure(): iterable<string>  $ids
     */
    private function refreshNow(Closure $ids): void
    {
        $this->safely(static function (SearchIndexerInterface $indexer, string $type) use ($ids): void {
            foreach ($ids() as $id) {
                $indexer->refresh($type, $id);
            }
        });
    }

    private function storedAgain(): bool
    {
        try {
            return resolve(SearchIndexerInterface::class)->sync($this->type)->error === null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  Closure(SearchIndexerInterface, string): void  $work
     */
    private function safely(Closure $work): void
    {
        try {
            $work(resolve(SearchIndexerInterface::class), $this->type);
        } catch (Throwable $exception) {
            Log::warning('The search documents of '.$this->of.' could not be refreshed', ['exception' => $exception::class]);
        }
    }
}
