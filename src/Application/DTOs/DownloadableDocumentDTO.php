<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use App\Domain\PrivateFiles\PrivateFileKind;

/**
 * A published document, with what the core's responder needs to hand its file over.
 */
final readonly class DownloadableDocumentDTO
{
    public function __construct(
        public string $id,
        public string $title,
        public string $filePath,
        public PrivateFileKind $kind,
    ) {}
}
