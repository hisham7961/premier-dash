<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Analytics\Kpi\CustomerDirectory;
use Illuminate\Validation\Rule;

/**
 * The customer list query: the analytics range and currency, plus list controls.
 *
 * Extends AnalyticsRequest rather than restating its rules, so a customer's revenue is
 * computed over exactly the range, currency and tax basis the dashboard would use. Two
 * screens that quietly disagree about the period are how an owner stops trusting both.
 */
class CustomerListRequest extends AnalyticsRequest
{
    public const SORTABLE = ['revenue', 'name', 'orders', 'last_order', 'balance'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['sometimes', 'string', 'max:120'],
            'sort' => ['sometimes', Rule::in(self::SORTABLE)],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'company_id' => ['sometimes', 'integer', 'min:1'],
            'view' => ['sometimes', Rule::in(CustomerDirectory::VIEWS)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
            // Overrides the analytics default of 100. The segmentation answer carries one row
            // per scored customer rather than a page of them, because the panel filters by
            // segment in the browser; the cap is what the engine will actually fold.
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ];
    }
}
