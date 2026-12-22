<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Enums\LegalFact;

/**
 * A fact of the site's legal texts as it is written now, for the settings page.
 */
final readonly class LegalFactDTO
{
    public function __construct(
        public LegalFact $fact,
        public string $value,
    ) {}

    public function isEmpty(): bool
    {
        return $this->value === '';
    }

    public function isExample(): bool
    {
        return mb_strtolower($this->value) === mb_strtolower($this->fact->example());
    }

    /** What members see: nothing while it is empty or still the example */
    public function shown(): ?string
    {
        return $this->isEmpty() || $this->isExample() ? null : $this->value;
    }
}
