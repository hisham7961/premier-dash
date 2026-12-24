<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Domain\Strategy\Contracts\Severity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ChangeDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'holder_id' => ['sometimes', 'integer', 'min:1'],
            'severity' => ['sometimes', Rule::in(Severity::ALL)],
            'decide_by' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'why' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }
}
