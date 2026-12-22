<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\ValueObjects;

use App\Domain\Text\LinkedPlainText;
use Modules\Transparency\Domain\NamedLinkText;
use Modules\Transparency\Domain\VisibleText;

/**
 * A plain text of several lines as it is kept: Unix line breaks, no control or direction characters,
 * cut to its length (code points, never through a link), and empty when there is nothing to see in it.
 */
final class ParagraphText
{
    public static function clean(?string $text, int $maxLength): string
    {
        $text = trim(LinkedPlainText::withoutInvisible($text ?? ''));

        return VisibleText::orEmpty(NamedLinkText::cut($text, $maxLength));
    }
}
