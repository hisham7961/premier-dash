<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Group;

use App\Models\StrategyCapitalTie;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What two options have to do with each other, in the words of whoever says it. */
final class TieRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->isMethod('delete') ? ['because' => ['required', 'string', 'max:2000']] : [
            'option_id' => ['required', 'integer', 'min:1'],
            'other_option_id' => ['required', 'integer', 'min:1'],
            'kind' => ['required', Rule::in(StrategyCapitalTie::KINDS)],
            'because' => ['required', 'string', 'max:2000'],
            'language' => ['required', Rule::in(['ar', 'en'])],
        ];
    }
}
