<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\ValueObjects\OneLineText;

/**
 * A document as written in the panel, everything but its file, cleaned and checked: plain one-line
 * texts, a calendar date that exists and a fiscal year only for the kinds that belong to one (kept
 * for those, dropped for the rest).
 */
final readonly class DocumentDataDTO
{
    private function __construct(
        public string $title,
        public DocumentType $type,
        /** Calendar day, `Y-m-d` */
        public string $documentDate,
        public ?int $fiscalYear,
        public ?string $description,
        public DocumentStatus $status,
    ) {}

    /**
     * @param  string  $documentDate  a calendar day (`Y-m-d`); a time after it is ignored
     * @param  int  $currentYear  the current year in the display zone (DocumentRules::latestFiscalYear())
     *
     * @throws InvalidArgumentException blank title, a day that does not exist, a missing or impossible fiscal year
     */
    public static function fromInput(
        ?string $title,
        DocumentType $type,
        string $documentDate,
        ?int $fiscalYear,
        ?string $description,
        DocumentStatus $status,
        int $currentYear,
    ): self {
        $title = OneLineText::clean($title, DocumentRules::TITLE_MAX_LENGTH);

        if ($title === '') {
            throw new InvalidArgumentException('A document needs a title.');
        }

        $description = OneLineText::clean($description, DocumentRules::DESCRIPTION_MAX_LENGTH);

        return new self(
            title: $title,
            type: $type,
            documentDate: self::day($documentDate),
            fiscalYear: $type->requiresFiscalYear() ? self::fiscalYear($fiscalYear, DocumentRules::latestFiscalYear($currentYear)) : null,
            description: $description !== '' ? $description : null,
            status: $status,
        );
    }

    private static function day(string $value): string
    {
        $day = substr(trim($value), 0, 10);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        if ($date === false || $date->format('Y-m-d') !== $day) {
            throw new InvalidArgumentException('The document date is not a calendar day.');
        }

        return $day;
    }

    private static function fiscalYear(?int $year, int $latest): int
    {
        if ($year === null || $year < DocumentRules::FISCAL_YEAR_MIN || $year > $latest) {
            throw new InvalidArgumentException('This kind of document needs a fiscal year.');
        }

        return $year;
    }
}
