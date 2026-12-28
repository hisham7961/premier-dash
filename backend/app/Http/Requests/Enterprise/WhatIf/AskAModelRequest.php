<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\WhatIf;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Models\Currency;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Of whom, over which days and in which currency a model is asked, and what somebody supposes. The values themselves are judged by the model. */
class AskAModelRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'range' => ['sometimes', 'string', Rule::in(DateRange::presets())], 'start' => ['required_with:end', 'date_format:Y-m-d'], 'end' => ['required_with:start', 'date_format:Y-m-d', 'after_or_equal:start', self::atMostAYear(...)],
            'currency' => ['sometimes', 'nullable', 'string', Rule::in(Currency::codes())],
            'of' => ['sometimes', 'array:by,article,process'], 'of.*' => ['nullable', 'string', 'max:160'],
            'from' => ['sometimes', 'array', 'max:24'], 'from.*' => ['integer', 'min:1', 'distinct'],
            'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.BusinessTime::today()->subYear()->toDateString(), 'before_or_equal:'.BusinessTime::today()->addYear()->toDateString()],
            ...self::values(''), ...self::values('careful.'), ...self::values('hopeful.'), 'careful' => ['sometimes', 'array:whole,parts'], 'hopeful' => ['sometimes', 'array:whole,parts'],
            'parts' => ['sometimes', 'array', 'list', 'max:24'], 'parts.*' => ['array:key,name,values'], 'parts.*.key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_:.-]{0,79}$/i', 'distinct'], 'parts.*.name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'parts.*.values' => ['sometimes', 'array', 'max:24'], 'parts.*.values.*' => ['nullable', 'string', 'max:24'],
            'by' => ['sometimes', 'nullable', 'string', 'max:40'], 'bounds' => ['sometimes', 'array', 'max:24'], 'bounds.*' => ['array:least,most'], 'bounds.*.*' => ['nullable', 'string', 'regex:/^\d{1,13}(\.\d{1,6})?$/'],
        ];
    }

    public function asked(EnterpriseScope $scope): Asked
    {
        $days = $this->filled('start') ? DateRange::of((string) $this->input('start'), (string) $this->input('end')) : DateRange::preset((string) $this->input('range', 'last_30_days'));

        return new Asked($this->user(), $scope->ids(), $days, (string) ($this->input('currency') ?? FigureNow::currencyOf($scope->companies->first())), array_filter($this->validated('of', []), is_string(...)), array_map(intval(...), $this->validated('from', [])));
    }

    /** @return array<string, mixed> what the model is told, with the numbers as they were written */
    public function said(): array
    {
        return array_intersect_key($this->validated(), array_flip(['whole', 'parts', 'careful', 'hopeful', 'by', 'bounds', 'starts_on']));
    }

    /** @return array<string, mixed> */
    private static function values(string $under): array
    {
        return [$under.'whole' => ['sometimes', 'array', 'max:24'], $under.'whole.*' => ['nullable', 'string', 'max:24'], ...($under === '' ? [] : [$under.'parts' => ['sometimes', 'array', 'max:24'], $under.'parts.*' => ['array', 'max:24'], $under.'parts.*.*' => ['nullable', 'string', 'max:24']])];
    }

    private static function atMostAYear(string $attribute, mixed $value, Closure $fail): void
    {
        $start = request()->input('start');
        is_string($start) && is_string($value) && strtotime($start) && strtotime($value) && (strtotime($value) - strtotime($start)) / 86400 > 366 && $fail((string) __('enterprise_whatif.refused.at_most_a_year'));
    }
}
