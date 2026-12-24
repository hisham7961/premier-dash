<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Markets\GapDesk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Something that is asked for and not well served, in the words of whoever saw it. */
final class EnterGapRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(GapDesk::BY_HAND)],
            'subject' => ['required', 'string', 'min:2', 'max:300'],
            'subject_ar' => ['nullable', 'string', 'max:300'],
            'market_id' => ['nullable', 'integer', 'min:1'],
            'offer_key' => ['nullable', 'string', 'max:160'],
            'asked' => ['required', 'string', 'min:3', 'max:1000'],
            'offered' => ['nullable', 'string', 'max:1000'],
            'could' => ['nullable', 'string', 'max:1000'],
            'against' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'language' => ['nullable', 'string', 'regex:/^[a-z]{2,3}$/'],
        ];
    }
}
