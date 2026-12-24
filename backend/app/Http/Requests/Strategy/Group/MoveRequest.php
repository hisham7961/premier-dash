<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Group;

use App\Models\StrategyCapitalOption;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A record goes from one state to the next, with why, on top of the version that was read. */
final class MoveRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $states = $this->route('option') instanceof StrategyCapitalOption
            ? array_diff(StrategyCapitalOption::STATES, [StrategyCapitalOption::DRAFT])
            : ['kept', 'draft', 'proposed', 'idea', 'under_review', 'agreed', 'running', 'ended', 'set_aside'];

        return [
            'to' => ['required', 'string', Rule::in($states)],
            'because' => ['nullable', 'string', 'max:2000'],
            'despite' => ['nullable', 'string', 'max:2000'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
