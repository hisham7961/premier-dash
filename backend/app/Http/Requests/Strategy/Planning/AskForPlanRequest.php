<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use App\Domain\Intelligence\Goals\GoalSpan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A wish with a number in it: which figure, how much of it, and until when. */
final class AskForPlanRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:5', 'max:300'],
            'name' => ['nullable', 'string', 'min:3', 'max:200'],
            'language' => ['required', Rule::in(['en', 'ar'])],
            'metric' => ['required', 'string', 'max:80'],
            'over' => ['required', Rule::in(GoalSpan::ALL)],
            'how' => ['required', Rule::in(['times', 'percent', 'value'])],
            'by' => ['required', 'string', 'regex:/^-?\d{1,14}(\.\d{1,6})?$/'],
            'until' => ['required', 'date_format:Y-m-d'],
            'countries' => ['sometimes', 'array', 'max:12'], 'countries.*' => ['string', 'regex:/^[A-Z]{2}$/', 'distinct'],
        ];
    }
}
