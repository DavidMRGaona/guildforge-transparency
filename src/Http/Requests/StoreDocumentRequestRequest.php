<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Transparency\Domain\ValueObjects\RequestText;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * What a member asks the board for, with more details or without them. Length limits count code points; the texts are cleaned of
 * control characters again in the service, so this only refuses what
 * asks for nothing or is too long.
 */
final class StoreDocumentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may ask (a member) is EnsureAssociationMember's, ahead of this
        return true;
    }

    /**
     * @return array<string, list<string|int>>
     */
    public function rules(): array
    {
        return [
            'document' => ['required', 'string', 'max:'.RequestText::DOCUMENT_MAX_LENGTH],
            'purpose' => ['nullable', 'string', 'max:'.RequestText::PURPOSE_MAX_LENGTH],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Clean first, so «only invisible characters» counts as empty
        // Only texts are cleaned: anything else (a number, a list) is left for the `string` rule to refuse
        $document = $this->input('document');
        $purpose = $this->input('purpose');

        $this->merge([
            'document' => is_string($document) ? RequestText::line($document, PHP_INT_MAX)->value : $document,
            'purpose' => is_string($purpose) ? RequestText::paragraphs($purpose, PHP_INT_MAX)->value : $purpose,
        ]);
    }

    protected function failedValidation(Validator $validator): void
    {
        // Nothing was saved: the hit the limiter counted goes back
        TransparencyServiceProvider::refundRequestHit($this);

        parent::failedValidation($validator);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'document' => __('transparency::messages.requests.fields.document'),
            'purpose' => __('transparency::messages.requests.fields.purpose'),
        ];
    }
}
