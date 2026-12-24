<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Domain\Strategy\Contracts\Severity;
use App\Models\StrategyDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OpenDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(StrategyDecision::KINDS)],
            'language' => ['required', Rule::in(['en', 'ar'])],
            'why' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'severity' => ['sometimes', Rule::in(Severity::ALL)],
            'decide_by' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'holder_id' => ['sometimes', 'integer', 'min:1'],
            // The conversation it was offered in, where it came from one. Only the asker's own is taken.
            'conversation_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ...ContentOfADecision::rules(),
            'question' => ['required', 'string', 'max:300'],
        ];
    }
}
