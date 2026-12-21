<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Media\DTOs\MediaSyncResultDTO;
use App\Application\Media\Services\MediaIndexerInterface;
use DateTimeImmutable;
use LogicException;

/**
 * Keeps the refreshes asked for, in order, and does nothing else.
 */
final class RecordingMediaIndexer implements MediaIndexerInterface
{
    /** @var list<array{string, string}> type and record id */
    public array $refreshed = [];

    public function refresh(string $type, string $recordId): void
    {
        $this->refreshed[] = [$type, $recordId];
    }

    /** How many refreshes were asked for so far */
    public function calls(): int
    {
        return count($this->refreshed);
    }

    /**
     * @return array{string, string}|null the latest refresh asked for
     */
    public function last(): ?array
    {
        return $this->refreshed === [] ? null : $this->refreshed[count($this->refreshed) - 1];
    }

    public function sync(): MediaSyncResultDTO
    {
        throw new LogicException('Not used by these tests.');
    }

    public function lastSyncedAt(): ?DateTimeImmutable
    {
        return null;
    }

    public function lastSyncFailedAt(): ?DateTimeImmutable
    {
        return null;
    }
}
