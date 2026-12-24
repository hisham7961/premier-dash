<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Models\StrategyPartnerCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One point about a possible partner. Some are only settled by a paper. */
final class AnswerCheckRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'answer' => ['required', Rule::in(StrategyPartnerCheck::ANSWERS)],
            'note' => ['nullable', 'string', 'max:1000'],
            'evidence_id' => ['nullable', 'integer', 'min:1'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
