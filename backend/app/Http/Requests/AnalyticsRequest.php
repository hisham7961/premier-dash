<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The query every analytics endpoint accepts.
 *
 * The company list is validated but NOT trusted: ResolveCompanyContext has already
 * intersected it with the user's granted companies, so asking for a company you cannot see
 * narrows your scope rather than widening it.
 *
 * The range is capped at five years. An uncapped range invites a query that scans the whole
 * ledger and times out, and no dashboard card needs more.
 */
class AnalyticsRequest extends FormRequest
{
    private const MAX_RANGE_DAYS = 1830;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'range' => ['sometimes', 'string', Rule::in([...DateRange::presets(), 'custom'])],
            'start' => ['required_if:range,custom', 'nullable', 'date_format:Y-m-d'],
            'end' => ['required_if:range,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
            'currency' => ['sometimes', ...Currency::codeRules()],
            'companies' => ['sometimes'],
            'companies.*' => ['integer', 'min:1'],
            'tax_basis' => ['sometimes', Rule::in(['including_tax', 'excluding_tax'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'start.required_if' => (string) __('requests.custom_needs_a_start'),
            'end.required_if' => (string) __('requests.custom_needs_an_end'),
            'end.after_or_equal' => (string) __('requests.ends_before_it_starts'),
        ];
    }

    public function dateRange(): DateRange
    {
        $preset = (string) $this->input('range', 'last_30_days');

        if ($preset !== 'custom') {
            return DateRange::preset($preset);
        }

        $range = DateRange::of(
            CarbonImmutable::parse((string) $this->input('start')),
            CarbonImmutable::parse((string) $this->input('end')),
            'custom',
        );

        if ($range->days() > self::MAX_RANGE_DAYS) {
            abort(422, 'That date range is longer than five years. Please narrow it.');
        }

        return $range;
    }

    public function metricContext(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class),
            $this->dateRange(),
            $this->filled('currency') ? strtoupper((string) $this->input('currency')) : null,
            $this->input('tax_basis') === 'including_tax',
        );
    }
}
