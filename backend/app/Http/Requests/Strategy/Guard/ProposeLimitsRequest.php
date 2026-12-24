<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use App\Domain\Strategy\Guard\Watching;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProposeLimitsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // A suggestion of the center is asked for by its number and as it stands.
            'suggestion_id' => ['sometimes', 'required', 'integer', 'min:1', 'prohibits:sensitivity,limits,left_out,look_back_days,horizon_days'],
            'sensitivity' => ['sometimes', 'required', 'string', Rule::in(array_keys(Watching::SENSITIVITIES))],
            'look_back_days' => ['sometimes', 'required', 'integer', 'between:7,365'],
            'horizon_days' => ['sometimes', 'required', 'integer', 'between:7,365'],
            'left_out' => ['sometimes', 'present', 'array', 'max:40'],
            'left_out.*' => ['string', 'distinct', 'max:64', 'regex:/^[a-z_]+$/'],
            'limits' => ['sometimes', 'present', 'array', 'max:40'],
            'limits.*' => ['required', 'array', 'max:10'],
            'limits.*.*' => ['required', 'string', 'regex:/^\d{1,4}(\.\d{1,2})?$/'],
            'because' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $given = $this->safe()->only(Watching::SET_BY_TWO);

        foreach (['look_back_days', 'horizon_days'] as $days) {
            if (isset($given[$days])) {
                $given[$days] = (int) $given[$days];
            }
        }

        return $given;
    }
}
