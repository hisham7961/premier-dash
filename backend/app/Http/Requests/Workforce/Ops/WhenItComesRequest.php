<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Ops;

use App\Domain\Workforce\Staff\Terms;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A rhythm somebody has in mind, and the schedule it would be of where that stands already. */
final class WhenItComesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $isOfAWeek = $this->input('every') === 'week';

        return [
            'every' => ['required', Rule::in(Terms::RHYTHMS)],
            'at' => ['required', 'date_format:H:i'],
            'on_day' => ['exclude_if:every,day,workday', 'required', 'integer', 'min:1', 'max:'.($isOfAWeek ? 7 : 28)],
            'from_on' => ['nullable', 'date_format:Y-m-d'],
            // What is urgent waits for no quiet hours.
            'priority' => ['nullable', Rule::in(WorkforceOrder::PRIORITIES)],
            'schedule' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> */
    public function rhythm(): array
    {
        return array_filter($this->safe()->only(['every', 'at', 'on_day', 'from_on', 'priority']), static fn (mixed $said): bool => $said !== null);
    }
}
