<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * Every decision ever taken about one product in one company.
 *
 * Both are required. A log is only readable one product at a time — "every decision in the company,
 * newest first" is a feed, not an answer — and the company cannot be inferred, for the same reason
 * it cannot be inferred when a decision is filed.
 */
class ReorderHistoryRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'company' => ['required', 'integer', 'min:1'],
            'product' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'company.required' => 'Name the company whose log you want to read.',
            'product.required' => 'Name the product whose log you want to read.',
        ];
    }

    public function companyId(): int
    {
        return (int) $this->input('company');
    }

    public function productId(): int
    {
        return (int) $this->input('product');
    }
}
