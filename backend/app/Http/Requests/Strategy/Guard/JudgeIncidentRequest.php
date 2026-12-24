<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use App\Models\StrategyIncident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class JudgeIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'verdict' => ['required', 'string', Rule::in(StrategyIncident::VERDICTS)],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
