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
    /** The parameters of the address, which the page writes too (documentsAddress.ts) */
    private const string TEXT = 'buscar';

    private const string TYPE = 'tipo';

    private const string YEAR = 'anio';

    private const string PAGE = 'pagina';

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

    public static function filtered(string $type, ?int $year, int $page = 1): self
    {
        return new self('', $type, $year, max(1, $page));
    }

    /** What finds the documents of both, as far as their filters say; null with nothing in common */
    public function shared(self $other): ?self
    {
        if ($this->type === null || $this->type !== $other->type) {
            return null;
        }

        return $this->year === $other->year
            ? self::filtered($this->type, $this->year, $this->page === $other->page ? $this->page : 1)
            : self::filtered($this->type, null);
    }

    /**
     * @param  array<array-key, mixed>  $query  as an address brings it
     */
    public static function fromQuery(array $query): self
    {
        return self::fromInput($query[self::TEXT] ?? null, $query[self::TYPE] ?? null, $query[self::YEAR] ?? null, $query[self::PAGE] ?? null);
    }

    /**
     * What the address says, leaving out what is not asked for
     *
     * @return array<string, int|string>
     */
    public function toQuery(): array
    {
        return array_filter([
            self::TEXT => $this->text,
            self::TYPE => $this->type,
            self::YEAR => $this->year,
            self::PAGE => $this->page > 1 ? $this->page : null,
        ], static fn (int|string|null $asked): bool => $asked !== null && $asked !== '');
    }
}
