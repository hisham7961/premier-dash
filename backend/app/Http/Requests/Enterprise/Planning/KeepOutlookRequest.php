<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Planning;

use Illuminate\Foundation\Http\FormRequest;

/** What a person sees coming of the periods that are not over. The rest is worked out. */
final class KeepOutlookRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'amounts' => ['nullable', 'array', 'list', 'max:12'], 'amounts.*.start' => ['required', 'date_format:Y-m-d', 'distinct'], 'amounts.*.amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'why' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array{amounts: array<string, string>, why: ?string} */
    public function said(): array
    {
        return ['amounts' => array_column($this->validated('amounts') ?? [], 'amount', 'start'), 'why' => $this->validated('why')];
    }
}
