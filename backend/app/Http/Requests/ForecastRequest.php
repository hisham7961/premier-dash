<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\TaxPresentation;
use Illuminate\Validation\Rule;

/**
 * A question about what comes next: one metric, one grain, a horizon.
 *
 * Deliberately narrower than an analytics query. A projection reads a single run of buckets,
 * so there are no dimensions here — a forecast of eleven product lines at once is eleven
 * forecasts, and asking for them one at a time keeps each one's accuracy its own.
 */
class ForecastRequest extends AnalyticsRequest
{
    /** The furthest ahead a projection may be asked for, in buckets. */
    public const MAX_HORIZON = 24;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'metric' => ['required', 'string', 'max:64'],
            'grain' => ['sometimes', 'nullable', Rule::in(Grain::all())],
            'tax' => ['sometimes', Rule::in(TaxPresentation::all())],
            'horizon' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_HORIZON],
            'method' => ['sometimes', 'nullable', Rule::in(ForecastMethod::ALL)],
            'threshold' => ['sometimes', 'numeric', 'min:1', 'max:20'],
            'filters' => ['sometimes', 'array'],
        ];
    }

    /** The historical question whose answer is projected forward. */
    public function historyQuery(string $grain): AnalyticsQuery
    {
        return AnalyticsQuery::fromArray(
            [
                'metrics' => [$this->string('metric')->toString()],
                'grain' => $grain,
                'tax' => $this->input('tax'),
                'filters' => $this->input('filters', []),
                // A projection reads every bucket in the window, in order, and the engine's
                // default page would silently truncate a two-year monthly history.
                'limit' => AnalyticsQuery::MAX_LIMIT,
                /*
                 * Descending, and reversed by the controller before anything is fitted.
                 *
                 * 500 buckets is two years of months and sixteen months of days, and the page
                 * is sliced after the sort: ascending, a 600-day window returned days 1 to 500
                 * and threw away the hundred days nearest the question. The forecast was then
                 * projected forward from a point three months in the past, with the chart
                 * ending there and nothing in the answer saying why. Taking the page from the
                 * recent end keeps the part a projection is about; the controller reverses it
                 * and reports how many buckets fell off the far end.
                 */
                'direction' => 'desc',
                'totals' => false,
            ],
            $this->user(),
            $this->dateRange(),
        );
    }

    public function horizon(): int
    {
        return (int) $this->input('horizon', 3);
    }

    public function method(): ?string
    {
        $method = $this->input('method');

        return is_string($method) && $method !== '' ? $method : null;
    }

    public function threshold(): ?string
    {
        $threshold = $this->input('threshold');

        return $threshold === null ? null : (string) $threshold;
    }
}
