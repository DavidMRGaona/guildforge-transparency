<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Transparency\Domain\ProposalRules;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * What a member proposes for the agenda. Length limits count code points; the service cleans the
 * texts again, so this only refuses what is empty or too long.
 */
final class StoreAgendaProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may propose (a member) is EnsureAssociationMember's, ahead of this
        return true;
    }

    /**
     * @return array<string, list<string|int>>
     */
    public function rules(): array
    {
        return [
            'point' => ['required', 'string', 'max:'.ProposalRules::POINT_MAX_LENGTH],
            'reason' => ['required', 'string', 'max:'.ProposalRules::REASON_MAX_LENGTH],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Clean first, so «only invisible characters» counts as empty. Anything that is not a text
        // (a number, a list) is left for the `string` rule to refuse
        $point = $this->input('point');
        $reason = $this->input('reason');

        $this->merge([
            'point' => is_string($point) ? ProposalRules::point($point, PHP_INT_MAX) : $point,
            'reason' => is_string($reason) ? ProposalRules::reason($reason, PHP_INT_MAX) : $reason,
        ]);
    }

    protected function failedValidation(Validator $validator): void
    {
        // Nothing was saved: the hit the limiter counted goes back
        TransparencyServiceProvider::refundProposalHit($this);

        parent::failedValidation($validator);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'point' => __('transparency::messages.proposals.fields.point'),
            'reason' => __('transparency::messages.proposals.fields.reason'),
        ];
    }
}
