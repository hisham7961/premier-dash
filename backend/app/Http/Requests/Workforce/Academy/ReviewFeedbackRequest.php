<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use App\Models\WorkforceFeedback;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What becomes of what somebody said. */
final class ReviewFeedbackRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'accepts' => ['required', 'boolean'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'becomes' => ['nullable', 'required_if_accepted:accepts', 'string', Rule::in(WorkforceFeedback::BECAME)],
            'note' => ['nullable', 'string', 'max:1000'],
            'text' => ['nullable', 'string', 'max:4000'],
            'terms' => ['nullable', 'required_if:becomes,terms', 'array', 'max:30'],
            'terms.also' => ['nullable', 'string', 'max:2000'],
            'exercise' => ['nullable', 'required_if:becomes,exercise', 'array'],
            ...collect((new WriteExerciseRequest)->rules())->except('lock_version', 'replaces')
                ->mapWithKeys(static fn (array $rules, string $key): array => ['exercise.'.$key => array_map(static fn (mixed $rule): mixed => in_array($rule, ['required', 'present'], true) && ! str_contains($key, '*') ? 'required_with:exercise' : $rule, $rules)])->all(),
        ];
    }
}
