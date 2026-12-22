<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\ValueObjects;

use Modules\Transparency\Domain\NamedLinkText;

/**
 * The portal's introduction: plain text the board writes in the settings, never HTML. It is kept as
 * written, with Unix line breaks, without the invisible characters that could make a link read as
 * another and cut to MAX_LENGTH; the portal draws it as lines of text and links, which may have a
 * name (NamedLinkText).
 */
final readonly class Introduction
{
    /** Key in the module's settings */
    public const string KEY = 'introduction';

    /** Characters (code points) at most */
    public const int MAX_LENGTH = 3000;

    private function __construct(public string $text) {}

    public static function fromInput(?string $text): self
    {
        return new self(ParagraphText::clean($text, self::MAX_LENGTH));
    }

    public function isEmpty(): bool
    {
        return $this->text === '';
    }

    /**
     * @return list<list<array{text: string, href: string|null}>>
     */
    public function lines(): array
    {
        return NamedLinkText::lines($this->text, self::MAX_LENGTH);
    }
}
