<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Transparency\Application\Services\RuleSearchInterface;

/**
 * What somebody looks for in the rules they read: a text of a few characters, trimmed by the framework.
 */
final class SearchRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may search is EnsurePortalPartIsOpen's, ahead of this, and what they find, the search's
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:'.RuleSearchInterface::MIN_LENGTH, 'max:'.RuleSearchInterface::MAX_LENGTH],
        ];
    }

    public function searchQuery(): string
    {
        $query = $this->validated('q');

        return is_string($query) ? $query : '';
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['q' => (string) __('transparency::messages.rules.search.field')];
    }
}
