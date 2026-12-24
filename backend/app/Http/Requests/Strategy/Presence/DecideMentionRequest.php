<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Presence;

use App\Models\StrategyMention;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideMentionRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['required', Rule::in(StrategyMention::STATES)],
            'because' => ['nullable', 'required_if:state,'.StrategyMention::SET_ASIDE, 'string', 'min:3', 'max:1000'],
        ];
    }
}
