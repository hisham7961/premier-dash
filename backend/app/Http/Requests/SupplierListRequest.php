<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * The supplier list query: the analytics range and currency, plus list controls.
 *
 * Extends AnalyticsRequest rather than restating its rules, so a supplier's committed figure
 * is computed over exactly the range, currency and tax basis the dashboard would use. Two
 * screens that quietly disagree about the period are how an owner stops trusting both.
 */
class SupplierListRequest extends AnalyticsRequest
{
    public const SORTABLE = ['committed', 'name', 'orders', 'last_order', 'payable'];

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
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ];
    }
}
