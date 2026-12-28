<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Treasury;

use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\EnterpriseRestriction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An amount at a bank that may not be used, why, since when, and the paper it stands in. */
final class RestrictRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'decimal:0,3', 'gt:0', 'max:999999999999'], 'currency' => ['required', 'string', new CurrencyInUse], 'reason' => ['required', 'string', Rule::in(EnterpriseRestriction::REASONS)],
            'about' => ['required', 'string', 'max:300'], 'paper' => ['nullable', 'string', 'max:200'], 'from_day' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'until_day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_day', 'before:2100-01-01'], 'is_left_out' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{currency: string, amount: string, reason: string, about: string, paper: ?string, from_day: string, until_day: ?string, is_left_out: bool} */
    public function said(): array
    {
        return [
            'currency' => $this->validated('currency'), 'amount' => (string) $this->validated('amount'), 'reason' => $this->validated('reason'), 'about' => $this->validated('about'), 'paper' => $this->validated('paper'),
            'from_day' => $this->validated('from_day'), 'until_day' => $this->validated('until_day'), 'is_left_out' => $this->boolean('is_left_out'),
        ];
    }
}
