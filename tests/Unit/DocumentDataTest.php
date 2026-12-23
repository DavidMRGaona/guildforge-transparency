<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use InvalidArgumentException;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use PHPUnit\Framework\TestCase;

/**
 * What the panel hands to the document service, cleaned and checked: plain one-line texts, a real
 * calendar date and a fiscal year only for the kinds that belong to one.
 */
final class DocumentDataTest extends TestCase
{
    use BuildsDocumentTypes;

    public function test_texts_are_kept_on_one_line_without_invisible_characters_and_cut(): void
    {
        $data = DocumentDataDTO::fromInput(
            title: "  Acta\u{202E} de la\n asamblea\u{200B}  ",
            type: self::platformType(DocumentType::Minutes),
            documentDate: '2026-03-15',
            fiscalYear: null,
            description: "Primera línea\r\n\r\nsegunda <b>línea</b>\u{0007}",
            status: DocumentStatus::Published,
            currentYear: 2026,
        );

        $this->assertSame('Acta de la asamblea', $data->title);
        $this->assertSame('Primera línea segunda <b>línea</b>', $data->description);
        $this->assertSame('2026-03-15', $data->documentDate);

        $long = DocumentDataDTO::fromInput(str_repeat('a', 300), self::platformType(DocumentType::Other), '2026-03-15', null, str_repeat('b', 900), DocumentStatus::Draft, 2026);
        $this->assertSame(DocumentRules::TITLE_MAX_LENGTH, mb_strlen($long->title));
        $this->assertSame(DocumentRules::DESCRIPTION_MAX_LENGTH, mb_strlen((string) $long->description));
    }

    public function test_a_blank_description_is_no_description(): void
    {
        $data = DocumentDataDTO::fromInput('Presupuesto', self::platformType(DocumentType::Budget), '2026-01-10', 2026, " \n\u{200B} ", DocumentStatus::Draft, 2026);

        $this->assertNull($data->description);
        $this->assertNull(DocumentDataDTO::fromInput('Acta', self::platformType(DocumentType::Other), '2026-01-10', null, "\u{FE0F}", DocumentStatus::Draft, 2026)->description);
    }

    public function test_a_blank_title_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DocumentDataDTO::fromInput(" \u{200B} ", self::platformType(DocumentType::Other), '2026-03-15', null, null, DocumentStatus::Draft, 2026);
    }

    public function test_a_title_with_nothing_to_see_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DocumentDataDTO::fromInput("\u{FE0F}\u{0301}", self::platformType(DocumentType::Other), '2026-03-15', null, null, DocumentStatus::Draft, 2026);
    }

    public function test_a_date_that_does_not_exist_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DocumentDataDTO::fromInput('Acta', self::platformType(DocumentType::Minutes), '2026-02-30', null, null, DocumentStatus::Draft, 2026);
    }

    public function test_a_date_and_time_is_read_as_its_day(): void
    {
        $data = DocumentDataDTO::fromInput('Acta', self::platformType(DocumentType::Minutes), '2026-03-15 00:00:00', null, null, DocumentStatus::Draft, 2026);

        $this->assertSame('2026-03-15', $data->documentDate);
    }

    public function test_accounts_budgets_and_activity_reports_need_a_fiscal_year(): void
    {
        foreach ([DocumentType::AnnualAccounts, DocumentType::Budget, DocumentType::ActivityReport] as $type) {
            try {
                DocumentDataDTO::fromInput('Documento', self::platformType($type), '2026-03-15', null, null, DocumentStatus::Draft, 2026);
                $this->fail($type->value.' was accepted without a fiscal year');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(2025, DocumentDataDTO::fromInput('Cuentas', self::platformType(DocumentType::AnnualAccounts), '2026-03-15', 2025, null, DocumentStatus::Draft, 2026)->fiscalYear);
    }

    public function test_a_fiscal_year_out_of_range_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DocumentDataDTO::fromInput('Cuentas', self::platformType(DocumentType::AnnualAccounts), '2026-03-15', DocumentRules::FISCAL_YEAR_MIN - 1, null, DocumentStatus::Draft, 2026);
    }

    public function test_the_latest_fiscal_year_is_next_year(): void
    {
        $this->assertSame(2027, DocumentDataDTO::fromInput('Presupuesto', self::platformType(DocumentType::Budget), '2026-12-01', 2027, null, DocumentStatus::Draft, 2026)->fiscalYear);

        $this->expectException(InvalidArgumentException::class);

        DocumentDataDTO::fromInput('Presupuesto', self::platformType(DocumentType::Budget), '2026-12-01', 2028, null, DocumentStatus::Draft, 2026);
    }

    public function test_other_kinds_never_keep_a_fiscal_year(): void
    {
        $data = DocumentDataDTO::fromInput('Convocatoria', self::platformType(DocumentType::Notices), '2026-03-15', 2025, null, DocumentStatus::Draft, 2026);

        $this->assertNull($data->fiscalYear);
    }

    public function test_minutes_keep_their_assembly_in_lower_case_and_other_documents_drop_it(): void
    {
        $id = '0193F5A0-0000-7000-8000-000000000001';

        $minutes = DocumentDataDTO::fromInput('Acta', self::platformType(DocumentType::Minutes), '2026-03-15', null, null, DocumentStatus::Draft, 2026, $id);
        $this->assertSame(strtolower($id), $minutes->assemblyId);

        $notice = DocumentDataDTO::fromInput('Convocatoria', self::platformType(DocumentType::Notices), '2026-03-15', null, null, DocumentStatus::Draft, 2026, $id);
        $this->assertNull($notice->assemblyId);

        $none = DocumentDataDTO::fromInput('Acta', self::platformType(DocumentType::Minutes), '2026-03-15', null, null, DocumentStatus::Draft, 2026, '  ');
        $this->assertNull($none->assemblyId);
    }

    public function test_a_malformed_assembly_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DocumentDataDTO::fromInput('Acta', self::platformType(DocumentType::Minutes), '2026-03-15', null, null, DocumentStatus::Draft, 2026, 'not-a-uuid');
    }
}
