<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Markets\EntryDesk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A plan to be worked out and kept nowhere. The engine names whatever is wrong with it. */
final class TryEntryRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'array:currency,starts_on,months,rates_on,discount_rate,lines,cases'],
            'plan.lines' => ['required', 'array', 'min:1', 'max:60'],
            'plan.lines.*' => ['array'],
            'plan.lines.*.key' => ['required', 'string', 'distinct', 'regex:/^[a-z0-9_-]{1,40}$/'],
            'plan.lines.*.what_for' => ['required', Rule::in(EntryDesk::WHAT_FOR)],
            'plan.lines.*.basis' => ['required', Rule::in(['verified', 'quoted', 'observed', 'assumed'])],
        ];
    }
}
