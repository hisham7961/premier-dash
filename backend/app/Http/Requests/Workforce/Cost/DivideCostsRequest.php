<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Cost;

use App\Models\WorkforceCostShare;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How a group divides what it spent, from which day on, and why. */
final class DivideCostsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'how' => ['required', 'string', Rule::in(WorkforceCostShare::WAYS)],
            // By the number of the company. Which numbers belong to the group is said by the desk, in one sentence for all.
            'parts' => ['required_if:how,by_parts', 'prohibited_unless:how,by_parts', 'array', 'max:200'],
            'parts.*' => ['integer', 'min:0', 'max:1000000'],
            'from_on' => ['required', 'date_format:Y-m-d'],
            'because' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
