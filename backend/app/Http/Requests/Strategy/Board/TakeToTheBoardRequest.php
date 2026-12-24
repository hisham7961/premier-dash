<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Models\StrategyDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TakeToTheBoardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'max:64', 'regex:/^[a-z_.]+$/'],
            'record_id' => ['required', 'integer', 'min:1'],
            'as' => ['required', Rule::in(StrategyDecision::KINDS)],
        ];
    }
}
