<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Commerce;

use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\EnterprisePriceRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProposePriceRuleRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $ofAFloor = $this->input('kind') === EnterprisePriceRule::FLOOR;

        return [
            'kind' => ['required', 'string', Rule::in(EnterprisePriceRule::KINDS)],
            'article' => [$ofAFloor ? 'required' : 'required_without:store', 'nullable', 'integer', 'min:1'], 'store' => ['nullable', 'integer', 'min:1'],
            'amount' => $ofAFloor ? ['required', 'decimal:0,6', 'gt:0', 'max:9999999999'] : ['prohibited'], 'currency' => $ofAFloor ? ['required', 'string', new CurrencyInUse] : ['prohibited'],
            'percent' => $ofAFloor ? ['prohibited'] : ['required', 'decimal:0,2', 'gt:0', 'max:100'],
            'reason' => ['required', 'string', Rule::in(EnterprisePriceRule::REASONS)], 'why' => ['required', 'string', 'min:10', 'max:500'], 'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:2100-01-01'],
        ];
    }

    /** @return array{kind: string, article: ?int, store: ?int, amount: ?string, currency: ?string, percent: ?string, reason: string, why: string, until: ?string} */
    public function said(): array
    {
        $given = $this->validated();
        $words = static fn (string $key): ?string => isset($given[$key]) ? (string) $given[$key] : null;
        $number = static fn (string $key): ?int => isset($given[$key]) ? (int) $given[$key] : null;

        return ['kind' => $given['kind'], 'article' => $number('article'), 'store' => $number('store'), 'amount' => $words('amount'), 'currency' => $words('currency'), 'percent' => $words('percent'), 'reason' => $given['reason'], 'why' => $given['why'], 'until' => $words('until')];
    }
}
