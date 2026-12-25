<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use App\Domain\Strategy\Guard\CostOfAWay;
use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CostOfAWayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/'],
            'currency' => ['required', 'string', new CurrencyInUse],
            'every' => ['required', Rule::in(CostOfAWay::EVERY)],
            'basis' => ['required', Rule::in(CostOfAWay::BASES)],
            'from' => ['required', 'string', 'min:2', 'max:300'],
            'on' => ['required', 'string', 'date_format:Y-m-d'],
            'holds_until' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:on'],
        ];
    }

    /** @return array{amount: string, currency: string, every: string, basis: string, from: string, on: string, holds_until: string|null} */
    public function cost(): array
    {
        return ['holds_until' => null, ...$this->validated()];
    }
}
