<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Ties;

use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\FabricCase;
use App\Models\FabricCaseRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What difference may pass in one kind of case, and why. */
final class ProposeToleranceRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in([FabricCaseRule::BY_HAND, ...FabricCase::KINDS])], 'amount' => ['required', 'decimal:0,3', 'min:0', 'max:999999999'], 'currency' => ['required', 'string', new CurrencyInUse],
            'percent' => ['nullable', 'decimal:0,2', 'min:0', 'max:5'], 'why' => ['required', 'string', 'max:500'],
        ];
    }
}
