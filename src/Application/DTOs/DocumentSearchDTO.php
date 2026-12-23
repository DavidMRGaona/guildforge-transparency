<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\PortalDocumentsRules;
use Modules\Transparency\Domain\ValueObjects\OneLineText;

/**
 * What a member looks for among the published documents, as the address says it. Anybody can write an
 * address: what makes no sense counts as not asked for.
 */
final readonly class DocumentSearchDTO
{
    private function __construct(
        /** Empty for any text */
        public string $text,
        /** Key of a type; null for any */
        public ?string $type,
        public ?int $year,
        /** From 1 */
        public int $page,
    ) {}

    public static function fromInput(mixed $text = null, mixed $type = null, mixed $year = null, mixed $page = null): self
    {
        return new self(
            text: is_string($text) ? OneLineText::clean($text, PortalDocumentsRules::SEARCH_MAX_LENGTH) : '',
            type: is_string($type) && $type !== '' ? $type : null,
            year: is_string($year) && preg_match('/^\d{4}$/D', $year) === 1 ? (int) $year : null,
            // Beyond an integer the cast stays at the largest one: a page after the last like any other
            page: is_string($page) && ctype_digit($page) ? max(1, (int) $page) : 1,
        );
    }
}
