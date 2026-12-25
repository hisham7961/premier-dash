<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Board;

use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\Stage;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the list of work is narrowed to. */
final class OrdersRequest extends FormRequest
{
    public const MOST_ROWS = 100;

    protected function prepareForValidation(): void
    {
        $this->has('overdue') && $this->merge(['overdue' => $this->boolean('overdue')]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'stage' => ['sometimes', Rule::in([...array_keys(OrderList::GROUPS), ...array_column(Stage::cases(), 'value')])],
            'who' => ['sometimes', 'regex:/^(me|nobody|[du][1-9][0-9]{0,14})$/D'],
            'department' => ['sometimes', 'integer', 'min:1'],
            'role' => ['sometimes', 'string', 'max:64'],
            'project' => ['sometimes', 'integer', 'min:1'],
            'parent' => ['sometimes', 'integer', 'min:1'],
            'entity' => ['sometimes', 'integer', 'min:1'],
            'kind' => ['sometimes', Rule::in(WorkforceOrder::KINDS)],
            'risk' => ['sometimes', Rule::in(WorkforceOrder::RISKS)],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'overdue' => ['sometimes', 'boolean'],
            'words' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sort' => ['sometimes', Rule::in(OrderList::SORTS)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MOST_ROWS],
        ];
    }
}
