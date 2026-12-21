<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Search\DTOs\SearchSyncResultDTO;
use App\Application\Search\Services\SearchIndexerInterface;
use LogicException;

/**
 * Keeps the refreshes and removals asked for, in order, and does nothing else.
 */
final class RecordingSearchIndexer implements SearchIndexerInterface
{
    /** @var list<array{string, string, string}> what was asked (refresh or forget), type and id */
    public array $calls = [];

    public function refresh(string $type, string $sourceId): void
    {
        $this->calls[] = ['refresh', $type, $sourceId];
    }

    public function forget(string $type, string $sourceId): void
    {
        $this->calls[] = ['forget', $type, $sourceId];
    }

    public function sync(?string $type = null): SearchSyncResultDTO
    {
        throw new LogicException('Not expected in these tests.');
    }
}
