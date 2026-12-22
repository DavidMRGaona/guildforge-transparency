<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\ValueObjects;

use App\Domain\Text\LinkedPlainText;

/**
 * A text people write in a request for documentation or in its answer: plain text, never HTML.
 * Kept as written, with Unix line breaks, without control or bidi characters (which could make a
 * name or a link read as another) and cut to the limit of its field, in code points. With nothing to
 * see left (blanks, zero-width characters, loose marks) it is empty.
 */
final readonly class RequestText
{
    /** What is asked for: a document's name, one line */
    public const int DOCUMENT_MAX_LENGTH = 200;

    /** What it is for */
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

        return self::visible(rtrim(mb_substr(trim($clean), 0, $maxLength)));
    }

    public function isEmpty(): bool
    {
        return $this->value === '';
    }

    /**
     * Zero-width characters stay inside a text (they join emoji), but alone they are no text
     */
    private static function visible(string $text): self
    {
        return new self(preg_match('/[^\p{Cc}\p{Cf}\p{Z}\p{M}]/u', $text) === 1 ? $text : '');
    }

    private static function clean(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text ?? '');

        return LinkedPlainText::withoutInvisible($text);
    }
}
