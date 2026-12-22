<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\ValueObjects;

use App\Domain\Text\LinkedPlainText;
use Modules\Transparency\Domain\VisibleText;

/**
 * A text people write in a request to the board or in its answer: plain text, never HTML.
 * Kept as written, with Unix line breaks, without control or bidi characters (which could make a
 * name or a link read as another) and cut to the limit of its field, in code points. With nothing to
 * see left (blanks, zero-width characters, loose marks) it is empty.
 */
final readonly class RequestText
{
    /** What is needed, a document or some information: one line */
    public const int DOCUMENT_MAX_LENGTH = 200;

    /** More details, when there are any */
    public const int PURPOSE_MAX_LENGTH = 1000;

    /** The board's written answer */
    public const int RESPONSE_MAX_LENGTH = 2000;

    private function __construct(public string $value) {}

    public static function line(?string $text, int $maxLength = self::DOCUMENT_MAX_LENGTH): self
    {
        $clean = preg_replace('/\s+/u', ' ', self::clean($text)) ?? '';

        return self::visible(trim(mb_substr(trim($clean), 0, $maxLength)));
    }

    public static function paragraphs(?string $text, int $maxLength): self
    {
        $clean = preg_replace('/\n{3,}/', "\n\n", self::clean($text)) ?? '';

        return new self(ParagraphText::clean($clean, $maxLength));
    }

    public function isEmpty(): bool
    {
        return $this->value === '';
    }

    private static function visible(string $text): self
    {
        return new self(VisibleText::orEmpty($text));
    }

    private static function clean(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text ?? '');

        return LinkedPlainText::withoutInvisible($text);
    }
}
