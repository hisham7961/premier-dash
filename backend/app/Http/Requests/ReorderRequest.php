<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\Reorder\ReorderEngine;
use Illuminate\Validation\Rule;

/**
 * Which products to size an order for, and how to lay the answer out.
 *
 * No date range is read. A replenishment question is about today — what is on the shelf, how long
 * the supplier takes, what the last two years of demand suggest comes next — and a window chosen on
 * the dashboard has no bearing on any of it. The range rules are inherited so a client that sends
 * one is not refused for it, and the engine ignores what it sends.
 */
class ReorderRequest extends AnalyticsRequest
{
    /** One band may be written on its own, as the phone writes it. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('risk')) && $this->input('risk') !== '') {
            $this->merge(['risk' => [$this->input('risk')]]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'products' => ['sometimes', 'array', 'max:'.ReorderEngine::MAX_PRODUCTS],
            'products.*' => ['integer', 'min:1'],
            'group_by' => ['sometimes', Rule::in(['none', 'supplier'])],
            'risk' => ['sometimes', 'array', 'max:5'],
            'risk.*' => ['string', 'max:24'],
            'actionable_only' => ['sometimes', 'boolean'],
        ];
    }

    /** @return list<int> */
    public function productIds(): array
    {
        return array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $this->input('products', []),
        )));
    }

    public function groupBy(): string
    {
        return (string) $this->input('group_by', 'none');
    }

    /** @return list<string> */
    public function risks(): array
    {
        return array_values(array_map(
            static fn (mixed $risk): string => (string) $risk,
            (array) $this->input('risk', []),
        ));
    }

    public function actionableOnly(): bool
    {
        return $this->boolean('actionable_only');
    }
}
