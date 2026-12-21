<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\PrivateFiles\DTOs\StoredPrivateFileDTO;
use App\Application\PrivateFiles\Services\PrivateFileStoreInterface;
use Closure;
use Psr\Http\Message\StreamInterface;

/**
 * The in-memory store with something happening right after a file is stored: what another request
 * could do meanwhile (deleting the document, say).
 */
final readonly class StoreRunningAfterStoring implements PrivateFileStoreInterface
{
    public function __construct(
        private PrivateFileStoreInterface $store,
        private Closure $afterStoring,
    ) {}

    public function store(string $localPath, string $folder, array $accepted, int $maxBytes): StoredPrivateFileDTO
    {
        $stored = $this->store->store($localPath, $folder, $accepted, $maxBytes);
        ($this->afterStoring)($stored);

        return $stored;
    }

    public function open(string $path): StreamInterface
    {
        return $this->store->open($path);
    }

    public function release(string $path): void
    {
        $this->store->release($path);
    }
}
