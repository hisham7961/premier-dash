<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Work;

use App\Domain\Workforce\Orders\OrderDraft;
use App\Models\WorkforceDeliverable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ResultsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', Rule::in(WorkforceDeliverable::STATES)],
            'form' => ['sometimes', Rule::in(OrderDraft::FORMS)],
            'who' => ['sometimes', 'regex:/^d[1-9][0-9]{0,14}$/D'],
            'order' => ['sometimes', 'integer', 'min:1'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'words' => ['sometimes', 'nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
