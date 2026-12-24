<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use App\Models\StrategyAnalysis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Another name, other axes, or that it is over. */
final class ChangeAnalysisRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:3', 'max:200'],
            'state' => ['sometimes', Rule::in([StrategyAnalysis::LIVE, StrategyAnalysis::ENDED])],
            ...OpenAnalysisRequest::frame(),
        ];
    }
}
