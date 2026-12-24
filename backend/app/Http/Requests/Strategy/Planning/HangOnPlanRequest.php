<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use App\Models\StrategyPlanLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A record of another piece, and what of the plan it belongs to. */
final class HangOnPlanRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'max:40'],
            'record_id' => ['required', 'integer', 'min:1'],
            'item' => ['required', Rule::in(StrategyPlanLink::ITEMS)],
            'item_key' => ['required', 'string', 'max:40'],
            'role' => ['required', Rule::in(StrategyPlanLink::ROLES)],
            'because' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
