<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\Enums\PortalBlock;

/**
 * The whole settings form: a text left out is saved as empty, and a block not listed as hidden is
 * shown.
 */
final readonly class PortalSettingsDTO
{
    /**
     * @param  ?string  $foundedOn  calendar day, `Y-m-d`
     * @param  list<PortalBlock>  $hidden
     */
    public function __construct(
        public ?string $introduction = null,
        public ?string $foundedOn = null,
        public ?string $scope = null,
        public ?string $purposes = null,
        public ?BoardPay $boardPay = null,
        public array $hidden = [],
    ) {}
}
