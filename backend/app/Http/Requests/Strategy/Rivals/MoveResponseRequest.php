<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Models\StrategyRivalResponse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MoveResponseRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['required', Rule::in([StrategyRivalResponse::CARRIED_OUT, StrategyRivalResponse::LOOKED_AT, StrategyRivalResponse::DROPPED])],
            'on' => ['required_if:state,carried_out', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:2000'],
            // What was learned, or why it was not done after all.
            'lesson' => ['nullable', 'required_unless:state,carried_out', 'string', 'min:3', 'max:2000'],
        ];
    }
}
