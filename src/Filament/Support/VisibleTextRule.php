<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Transparency\Domain\ValueObjects\OneLineText;
use Modules\Transparency\Domain\VisibleText;

/**
 * What a text field of the panel takes: something that can be seen (VisibleText). One kept as it was
 * written, since no service cleans it later, must also be a plain line (`plainLine`). An empty field
 * is left alone: whether it may be empty is up to `required()`.
 */
final readonly class VisibleTextRule implements ValidationRule
{
    public function __construct(private bool $plainLine = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        if (! VisibleText::isIn($value)) {
            $fail((string) __('transparency::messages.nothing_to_see'));
        } elseif ($this->plainLine && preg_match(OneLineText::PLAIN_PATTERN, $value) !== 1) {
            $fail('validation.regex')->translate();
        }
    }
}
