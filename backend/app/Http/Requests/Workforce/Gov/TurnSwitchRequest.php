<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Gov;

use App\Domain\Workforce\Governance\SwitchDesk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TurnSwitchRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'what' => ['required', Rule::in(array_keys(SwitchDesk::TAKES))],
            'id' => ['nullable', 'integer', 'min:1'],
            'on' => ['required', 'boolean'],
            'why' => ['required', 'string', 'max:1000'],
            'confirmed' => ['nullable', 'array', 'max:5'],
            'confirmed.*' => ['string', 'max:64'],
        ];
    }
}
