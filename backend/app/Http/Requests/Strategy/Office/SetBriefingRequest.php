<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Office\BriefKinds;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SetBriefingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rhythms' => ['sometimes', 'required', 'array:'.implode(',', BriefKinds::WITH_A_RHYTHM)],
            'rhythms.*' => ['array:is_on,hour,weekdays,weekday,day,month'],
            'rhythms.*.is_on' => ['sometimes', 'required', 'boolean'],
            'rhythms.*.hour' => ['sometimes', 'required', 'integer', 'between:0,23'],
            'rhythms.daily.weekdays' => ['sometimes', 'required', 'array', 'min:1', 'max:7'],
            'rhythms.daily.weekdays.*' => ['integer', 'distinct', 'between:0,6'],
            'rhythms.*.weekday' => ['sometimes', 'required', 'integer', 'between:0,6'],
            'rhythms.*.day' => ['sometimes', 'required', 'integer', 'between:1,28'],
            'rhythms.*.month' => ['sometimes', 'required', 'integer', 'between:1,12'],
            'puts_first' => ['sometimes', 'present', 'array', 'max:20'],
            'puts_first.*' => ['string', 'distinct', 'max:40', 'regex:/^[a-z][a-z0-9_.]*$/'],
            'language' => ['sometimes', 'nullable', Rule::in(['en', 'ar'])],
            'tells_from' => ['sometimes', 'required', Rule::in([Severity::CRITICAL, Severity::HIGH, 'none'])],
            'answer_within_hours' => ['sometimes', 'nullable', 'integer', 'between:1,72', 'required_with:stand_in_id'],
            'stand_in_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'paused_until' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }
}
