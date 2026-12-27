<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Operations;

use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\EnterpriseTarget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProposeTargetRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $isShare = ! in_array($this->input('measure'), ['hours', 'cost_each'], true);

        return [
            'process' => ['required', 'string', 'max:130'], 'measure' => ['required', 'string', Rule::in(EnterpriseTarget::MEASURES)], 'value' => ['required', 'decimal:0,3', 'min:0', $isShare ? 'max:100' : 'max:999999999999'],
            'currency' => ['nullable', 'string', new CurrencyInUse], 'owner' => ['required', 'integer', 'min:1'], 'from_day' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'], 'until_day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_day', 'before:2100-01-01'],
            'why' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array{measure: string, value: string, currency: ?string, owner: int, from_day: string, until_day: ?string} */
    public function said(): array
    {
        return ['measure' => $this->validated('measure'), 'value' => (string) $this->validated('value'), 'currency' => $this->validated('currency'), 'owner' => (int) $this->validated('owner'), 'from_day' => $this->validated('from_day'), 'until_day' => $this->validated('until_day')];
    }
}
