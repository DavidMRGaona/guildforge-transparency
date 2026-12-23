<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Search\DTOs\SearchSyncResultDTO;
use App\Application\Search\Services\SearchIndexerInterface;

/**
 * Keeps the refreshes, removals and syncs asked for, in order, and does nothing else.
 */
final class RecordingSearchIndexer implements SearchIndexerInterface
{
    /** @var list<array{string, string, string}> what was asked (refresh, forget or sync), type and id */
    public array $calls = [];

    /** What a sync answers that went wrong; null when nothing does */
    public ?string $syncError = null;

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
        $this->calls[] = ['sync', (string) $type, ''];

        return new SearchSyncResultDTO(0, 0, $this->syncError);
    }
}
