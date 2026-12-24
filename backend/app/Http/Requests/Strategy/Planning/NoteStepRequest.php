<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use App\Models\StrategyPlanStep;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How a piece of work, or a milestone of it, stands. */
final class NoteStepRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'initiative' => ['required', 'string', 'max:40'],
            'milestone' => ['nullable', 'string', 'max:40'],
            'state' => ['required', Rule::in(StrategyPlanStep::STATES)],
            'on' => ['required', 'date_format:Y-m-d'],
            'note' => ['required_if:state,held_up,dropped', 'nullable', 'string', 'max:2000'],
        ];
    }
}
