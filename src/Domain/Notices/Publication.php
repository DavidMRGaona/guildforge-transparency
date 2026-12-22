<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Notices;

use Modules\Transparency\Domain\Enums\AnnouncedThing;

/**
 * Something published that members are told of: what it is and its id.
 */
final readonly class Publication
{
    public function __construct(
        public AnnouncedThing $thing,
        public string $id,
    ) {}
}
