<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

use Illuminate\Support\Number;
use Modules\Transparency\Domain\Rules\RuleTextParser;

/**
 * Why a pasted text of the statutes or the internal rules cannot be kept.
 */
enum RuleTextRefusal: string
{
    /** Nothing but blank lines */
    case Empty = 'empty';

    /** Longer than RuleTextParser::MAX_LENGTH */
    case TooLong = 'too_long';

    /** Not a single article was found in it */
    case NoArticles = 'no_articles';

    /** More than RuleTextParser::MAX_ARTICLES articles */
    case TooManyArticles = 'too_many_articles';

    public function message(): string
    {
        $max = match ($this) {
            self::TooLong => RuleTextParser::MAX_LENGTH,
            self::TooManyArticles => RuleTextParser::MAX_ARTICLES,
            default => null,
        };

        return (string) __('transparency::messages.rules.refusals.'.$this->value, $max === null ? [] : ['max' => Number::format($max)]);
    }
}
