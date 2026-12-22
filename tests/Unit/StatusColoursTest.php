<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use PHPUnit\Framework\TestCase;

/**
 * The colour of a status in the panel, the same in its form, its table and every resource.
 */
final class StatusColoursTest extends TestCase
{
    public function test_a_draft_has_one_colour_in_every_resource(): void
    {
        $this->assertSame('warning', DocumentStatus::Draft->colour());
        $this->assertSame(DocumentStatus::Draft->colour(), RuleVersionStatus::Draft->colour());
    }

    public function test_every_status_of_a_resource_is_told_apart_by_its_colour(): void
    {
        foreach ([DocumentStatus::cases(), RuleVersionStatus::cases(), AssemblyStatus::cases(), ProposalStatus::cases()] as $statuses) {
            $colours = array_map(static fn (DocumentStatus|RuleVersionStatus|AssemblyStatus|ProposalStatus $status): string => $status->colour(), $statuses);

            $this->assertSame($colours, array_values(array_unique($colours)));
            // Chosen in a form, a grey button shows white text on light grey
            $this->assertNotContains('gray', $colours);
        }
    }
}
