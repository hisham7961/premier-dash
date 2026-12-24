<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Presence;

use App\Models\StrategyPresenceAdvice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MoveAdviceRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['required', Rule::in([StrategyPresenceAdvice::TAKEN, StrategyPresenceAdvice::DONE, StrategyPresenceAdvice::DROPPED])],
            'because' => ['nullable', 'required_if:state,'.StrategyPresenceAdvice::DROPPED, 'string', 'min:3', 'max:1000'],
        ];
    }
}
