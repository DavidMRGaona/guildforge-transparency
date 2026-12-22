<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

use Modules\Transparency\Domain\ValueObjects\OneLineText;
use Modules\Transparency\Domain\ValueObjects\RequestText;

/**
 * What a member's proposal for the agenda may hold, always plain text: the item, cleaned and
 * bounded as those of the agenda so an accepted one can be copied there as it is, why, and the
 * board's answer.
 */
final class ProposalRules
{
    public const int POINT_MAX_LENGTH = AssemblyRules::AGENDA_ITEM_MAX_LENGTH;

    public const int REASON_MAX_LENGTH = 1000;

    public const int RESPONSE_MAX_LENGTH = RequestText::RESPONSE_MAX_LENGTH;

    /** The item in one line, empty when nothing visible is left; `$maxLength` in code points */
    public static function point(string $text, int $maxLength = self::POINT_MAX_LENGTH): string
    {
        return VisibleText::orEmpty(OneLineText::clean($text, $maxLength));
    }

    /** Why, in paragraphs, empty when nothing is left */
    public static function reason(string $text, int $maxLength = self::REASON_MAX_LENGTH): string
    {
        return RequestText::paragraphs($text, $maxLength)->value;
    }

    /** The board's answer, in paragraphs, empty when nothing is left */
    public static function response(string $text): string
    {
        return RequestText::paragraphs($text, self::RESPONSE_MAX_LENGTH)->value;
    }
}
