<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Notices\Publication;

/**
 * A publication as members can read it now, for a notice: its kind («Cuentas anuales», «Propuesta
 * de los estatutos») and its title, which people wrote.
 */
final readonly class PublishedItemDTO
{
    public function __construct(
        public Publication $publication,
        public string $kind,
        public string $title,
    ) {}
}
