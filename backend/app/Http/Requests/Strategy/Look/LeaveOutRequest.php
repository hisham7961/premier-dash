<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Look;

use App\Models\StrategyResearchExclusion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LeaveOutRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(StrategyResearchExclusion::KINDS)],
            'name' => ['required', 'string', 'min:2', 'max:200'],
            'because' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
