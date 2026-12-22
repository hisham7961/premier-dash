<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Reporting\ReportExecutor;
use App\Models\Journal;
use Illuminate\Validation\Rule;

/**
 * Running one report from the Reports Centre.
 *
 * Everything here is an override of a declared report: which page, how it is sorted, which
 * grouping, which tax presentation. The report itself decides what may be overridden —
 * a dimension not in its own optional list is dropped rather than honoured — so this is a
 * shape check, not an authorisation one.
 */
class ReportRunRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.ReportExecutor::MAX_PER_PAGE],
            ...self::optionRules(),
        ];
    }

    /**
     * How a report is to be run, as distinct from which days and which currency.
     *
     * One list, because two endpoints run the same reports and an export that validated its
     * own shorter list silently dropped every one of these: the file then answered the
     * report's declared default question while the screen it was exported from answered the
     * reader's. Paging is not here — a file is not paged — and neither is the range, the
     * currency or the company set, which the export resolves its own way.
     *
     * @return array<string, mixed>
     */
    public static function optionRules(): array
    {
        return [
            'sort' => ['sometimes', 'nullable', 'string', 'max:64'],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'grain' => ['sometimes', 'nullable', Rule::in(Grain::all())],
            'tax' => ['sometimes', Rule::in(TaxPresentation::all())],
            'dimensions' => ['sometimes', 'array', 'max:3'],
            'dimensions.*' => ['string', 'max:64'],

            // Record-report filters. A report that does not offer one ignores it; offering a
            // filter a report cannot honour is how a reader concludes there is no data.
            'warehouse_id' => ['sometimes', 'nullable', 'integer'],
            'kind' => ['sometimes', 'nullable', Rule::in(['outgoing', 'incoming', 'internal'])],
            'account' => ['sometimes', 'nullable', 'string', 'max:64'],
            'journal' => ['sometimes', 'nullable', Rule::in(Journal::TYPES)],
        ];
    }

    /** The option names themselves, for a caller that carries them rather than validates them. */
    public static function optionNames(): array
    {
        return ['sort', 'direction', 'grain', 'tax', 'dimensions', 'warehouse_id', 'kind', 'account', 'journal'];
    }

    /**
     * The overrides, as the executor takes them.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return array_filter(
            $this->only([
                'page', 'per_page', 'sort', 'direction', 'grain', 'tax',
                'dimensions', 'warehouse_id', 'kind', 'account', 'journal',
            ]),
            static fn (mixed $value): bool => $value !== null && $value !== '',
        );
    }
}
