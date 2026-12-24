<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Models\StrategyItemMatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideMatchRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'offer' => ['required', 'string', 'max:200'],
            'item' => ['required', 'integer', 'min:1'],
            'verdict' => ['required', Rule::in([StrategyItemMatch::EXACT, StrategyItemMatch::SUBSTITUTE, StrategyItemMatch::REFUSED])],
            'because' => ['nullable', 'required_if:verdict,refused', 'string', 'min:3', 'max:1000'],
        ];
    }
}
