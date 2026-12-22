<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportColumn;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\SavedAnalysis;
use JsonSerializable;

/**
 * A report somebody set up the way they want it, kept.
 *
 * What is stored is a choice of declared report plus the overrides that report itself
 * offers — a grouping from its own optional list, a bucket size, a tax presentation, a sort,
 * a page size, how it is drawn, and optionally a period. It is configuration, never SQL and
 * never a result: the brief's rule is that report and analysis definitions are stored as
 * versioned structured configuration, and that nothing executable is stored at all.
 *
 * It carries no authority. Saving one records what to ask, not permission to ask it: the
 * report's own permission, the reader's companies and each column's sensitivity are all
 * resolved again at execution, against whoever is running it. That is what makes sharing
 * safe — two readers running the same saved report see two different answers when their
 * access differs, and a reader who may not run the report at all gets a 404 from their own
 * saved copy of it.
 *
 * Validation is strict rather than forgiving. The executor silently drops an override a
 * report does not offer, which is right for a URL somebody typed; a save is deliberate, so
 * an override that would be dropped is refused here instead of being stored as a promise
 * the report will not keep.
 */
final class SavedReport implements JsonSerializable
{
    /** The shape of the stored configuration, so a later format change can migrate it. */
    public const VERSION = 1;

    /**
     * @param  array<string, mixed>  $options  Overrides, exactly as ReportExecutor takes them.
     */
    private function __construct(
        public readonly string $report,
        public readonly array $options,
        public readonly ?string $visualisation,
        public readonly ?string $range,
        public readonly ?string $start,
        public readonly ?string $end,
    ) {}

    /**
     * Build from what a reader sent, refusing anything the report does not declare.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws InvalidAnalyticsQuery
     */
    public static function fromInput(array $input): self
    {
        $id = is_string($input['report'] ?? null) ? $input['report'] : '';

        if (! ReportCatalogue::has($id)) {
            throw new InvalidAnalyticsQuery('report', "There is no report called '{$id}'.");
        }

        $report = ReportCatalogue::get($id);
        $options = [];

        foreach (self::dimensions($report, $input) as $key => $value) {
            $options[$key] = $value;
        }

        if (($grain = self::text($input, 'grain')) !== null) {
            if (! in_array('grain', $report->filters, true)) {
                throw new InvalidAnalyticsQuery('grain', 'This report does not offer a bucket size.', arabic: 'لا تُقسَّم أرقام هذا التقرير على فترات.');
            }

            if (! in_array($grain, Grain::all(), true)) {
                throw new InvalidAnalyticsQuery('grain', "There is no bucket size called '{$grain}'.");
            }

            $options['grain'] = $grain;
        }

        if (($tax = self::text($input, 'tax')) !== null) {
            if (! $report->respondsToTaxSwitch) {
                throw new InvalidAnalyticsQuery('tax', 'The tax switch does not change this report.', arabic: 'لا يتغير هذا التقرير باختيار المبالغ مع الضريبة أو من دونها.');
            }

            if (! in_array($tax, TaxPresentation::all(), true)) {
                throw new InvalidAnalyticsQuery('tax', "There is no tax presentation called '{$tax}'.");
            }

            $options['tax'] = $tax;
        }

        if (($sort = self::text($input, 'sort')) !== null) {
            $allowed = self::sortable($report);

            if (! in_array($sort, $allowed, true)) {
                throw new InvalidAnalyticsQuery('sort', "This report cannot be sorted by '{$sort}'.");
            }

            $options['sort'] = $sort;
        }

        if (($direction = self::text($input, 'direction')) !== null) {
            if (! in_array($direction, ['asc', 'desc'], true)) {
                throw new InvalidAnalyticsQuery('direction', 'A sort runs ascending or descending.');
            }

            $options['direction'] = $direction;
        }

        if (isset($input['per_page'])) {
            $perPage = (int) $input['per_page'];

            if ($perPage < 1 || $perPage > ReportExecutor::MAX_PER_PAGE) {
                throw new InvalidAnalyticsQuery(
                    'per_page',
                    'A page holds between 1 and '.ReportExecutor::MAX_PER_PAGE.' rows.',
                );
            }

            $options['per_page'] = $perPage;
        }

        $visualisation = self::text($input, 'visualisation');

        if ($visualisation !== null && ! in_array($visualisation, ReportDefinition::VISUALISATIONS, true)) {
            throw new InvalidAnalyticsQuery('visualisation', "There is no view called '{$visualisation}'.");
        }

        if ($visualisation !== null && $visualisation !== 'table' && ! $report->isAnalysis()) {
            throw new InvalidAnalyticsQuery('visualisation', 'A register of records is drawn as a table.', arabic: 'يُعرض هذا التقرير جدولاً فقط، لأنه قائمة سجلات.');
        }

        [$range, $start, $end] = self::period($input);

        return new self(
            report: $id,
            options: $options,
            visualisation: $visualisation,
            range: $range,
            start: $start,
            end: $end,
        );
    }

    /** Read back a stored row, which was validated when it was written. */
    public static function fromStored(SavedAnalysis $row): self
    {
        $stored = is_array($row->definition) ? $row->definition : [];

        return self::fromInput($stored);
    }

    /**
     * The overrides the executor takes, with the reader's own page on top.
     *
     * A saved report remembers how many rows to a page, never which page: a page number is
     * where somebody had got to, not part of the question.
     *
     * @param  array<string, mixed>  $live  Overrides from this execution, which win.
     * @return array<string, mixed>
     */
    public function options(array $live = []): array
    {
        $merged = [...$this->options, ...array_filter(
            $live,
            static fn (mixed $value): bool => $value !== null && $value !== '',
        )];

        unset($merged['visualisation']);

        return $merged;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return array_filter([
            'report' => $this->report,
            ...$this->options,
            'visualisation' => $this->visualisation,
            'range' => $this->range,
            'start' => $this->start,
            'end' => $this->end,
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->jsonSerialize();
    }

    /**
     * The groupings a saved report may pin: the report's own, or one it offers as a swap.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws InvalidAnalyticsQuery
     */
    private static function dimensions(ReportDefinition $report, array $input): array
    {
        $asked = $input['dimensions'] ?? null;

        if (! is_array($asked) || $asked === []) {
            return [];
        }

        $asked = array_values(array_filter($asked, 'is_string'));
        $offered = [...$report->dimensions, ...$report->optionalDimensions];

        foreach ($asked as $dimension) {
            if (! in_array($dimension, $offered, true)) {
                throw new InvalidAnalyticsQuery(
                    'dimensions',
                    "This report cannot be grouped by '{$dimension}'.",
                    arabic: 'لا يمكن تجميع هذا التقرير بهذه الطريقة.',
                );
            }
        }

        return ['dimensions' => $asked];
    }

    /**
     * What this report can be sorted by.
     *
     * An analysis sorts by one of its own figures, or by the thing each row names. A record
     * report sorts by a column that declared itself sortable — and the list is the report's,
     * not the reader's, because a column they may not see is not a column they may order by.
     *
     * @return list<string>
     */
    private static function sortable(ReportDefinition $report): array
    {
        if ($report->isAnalysis()) {
            return [...$report->metrics, 'time', 'label'];
        }

        return array_values(array_filter(array_map(
            static fn (ReportColumn $column): ?string => $column->sortsAs(),
            $report->columns,
        )));
    }

    /**
     * The period a saved report remembers, if it pins one.
     *
     * Stored by name wherever possible — "last month" is a different window every month,
     * and a saved report that answers for last month is far more use than one frozen on the
     * dates last month happened to have. Only a custom range stores dates, and then both of
     * them, because half a range is not a range.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?string, 1: ?string, 2: ?string}
     *
     * @throws InvalidAnalyticsQuery
     */
    private static function period(array $input): array
    {
        $range = self::text($input, 'range');

        if ($range === null) {
            return [null, null, null];
        }

        if (! in_array($range, [...DateRange::presets(), 'custom'], true)) {
            throw new InvalidAnalyticsQuery('range', "There is no period called '{$range}'.");
        }

        if ($range !== 'custom') {
            return [$range, null, null];
        }

        $start = self::text($input, 'start');
        $end = self::text($input, 'end');

        foreach (['start' => $start, 'end' => $end] as $field => $value) {
            if ($value === null) {
                throw new InvalidAnalyticsQuery($field, 'A custom period needs a start and an end date.', arabic: 'أدخل تاريخ بداية الفترة وتاريخ نهايتها.');
            }

            if (! self::isDate($value)) {
                throw new InvalidAnalyticsQuery($field, 'A date is written as YYYY-MM-DD.');
            }
        }

        if ($start > $end) {
            throw new InvalidAnalyticsQuery('end', 'The end date cannot be before the start date.', arabic: 'لا يجوز أن تنتهي الفترة قبل أن تبدأ.');
        }

        return [$range, $start, $end];
    }

    private static function isDate(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }

    /** @param  array<string, mixed>  $input */
    private static function text(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
