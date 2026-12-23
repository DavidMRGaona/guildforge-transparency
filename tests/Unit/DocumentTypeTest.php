<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use Modules\Transparency\Domain\Enums\DocumentType;
use PHPUnit\Framework\TestCase;
use ReflectionEnum;
use ReflectionEnumBackedCase;

/**
 * The platform's own types, which every association has besides those it writes itself. Accounts,
 * budgets and activity reports belong to a fiscal year. The case order is the portal's until the
 * association chooses another.
 */
final class DocumentTypeTest extends TestCase
{
    public function test_the_platform_brings_six_types_in_the_portal_order(): void
    {
        // Read through reflection: what the enum holds, not what the analyser infers from it
        $values = array_map(
            static fn (ReflectionEnumBackedCase $case): int|string => $case->getBackingValue(),
            (new ReflectionEnum(DocumentType::class))->getCases(),
        );

        $this->assertSame(['minutes', 'notices', 'annual_accounts', 'budget', 'activity_report', 'other'], $values);
    }

    public function test_only_accounts_budgets_and_activity_reports_need_a_fiscal_year(): void
    {
        $this->assertSame(
            [DocumentType::AnnualAccounts, DocumentType::Budget, DocumentType::ActivityReport],
            array_values(array_filter(DocumentType::cases(), static fn (DocumentType $type): bool => $type->requiresFiscalYear())),
        );
    }
}
