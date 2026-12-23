<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\Outlook;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Support\Figures;
use App\Domain\Support\Redactor;

/**
 * What the measured history suggests comes next — computed by the engine, read by the model.
 *
 * §15's rule is the whole design: *"Do not delegate mathematical forecasting entirely to an
 * LLM."* So the model chooses nothing about the maths. It names a metric and a horizon; the
 * engine reads the history through `QueryEngine`, backtests the candidate methods its history
 * supports, picks the one with the smallest measured error, and returns the projection with that error attached. There is no
 * `method` argument, on purpose: a model allowed to force a method could pick the one whose
 * line it preferred, and the point of backtesting is that the choice is not a preference.
 *
 * It is one tool over `Outlook`, which is the same class `/analytics/forecast` calls. The
 * Outlook screen and the assistant therefore cannot project the same metric differently.
 *
 * Three things come back that a model would otherwise have to guess at, and each is a sentence
 * the answer is expected to carry: how many observations the fit had, how many buckets could
 * not be measured or had not finished, and the caveat that a projection is not a commitment.
 * *"Do not present forecasts as guaranteed future outcomes."*
 */
final class ForecastTool implements AiTool, OpensMore
{
    /** Buckets ahead. The HTTP endpoint allows 24; a sentence in a chat does not need them. */
    private const MAX_HORIZON = 12;

    public function __construct(private readonly Outlook $outlook) {}

    public function key(): string
    {
        return 'forecast';
    }

    public function purpose(): string
    {
        return 'Project one metric forward from its own measured history. The application reads the '
            .'history, backtests the candidate methods its history supports and returns the one with the '
            .'smallest measured error, '
            .'with that error and the band attached — do not choose a method, do not extend the '
            .'numbers yourself and do not present a projection as a commitment. It also returns what '
            .'the fit could not see: buckets that were never measured, buckets that have not finished, '
            .'and history that fell off the far end of the window. Say those rather than implying the '
            .'projection read everything.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'metric' => [
                    'type' => 'string',
                    'description' => 'One metric id from list_metrics, e.g. revenue.',
                ],
                'range' => [
                    'type' => 'string',
                    'description' => 'The history to read, as a named period such as last_365_days '
                        .'or this_year. Longer history makes a better fit. Defaults to last_365_days.',
                ],
                'grain' => [
                    'type' => 'string',
                    'enum' => Grain::all(),
                    'description' => 'The bucket size. Omit to let the application choose from the period.',
                ],
                'horizon' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => self::MAX_HORIZON,
                    'description' => 'How many buckets ahead to project. Defaults to 3.',
                ],
            ],
            'required' => ['metric'],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // One metric over time. No dimension, so no customer, supplier or product is named.
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        // The metric's own permission is checked inside `AnalyticsQuery::fromArray`, against
        // the reader. A metric this reader may not see is refused there, by name, as it is on
        // every other path. This is the other half: §27's key for seeing a projected figure at
        // all, which `/analytics/forecast` also requires, and which carries `dashboard.view`
        // with it through `Permissions::refinements()`.
        return Permissions::DASHBOARD_VIEW_FORECASTS;
    }

    public function opens(array $arguments): array
    {
        return MetricRegistry::permissionsBehind([$arguments['metric'] ?? null]);
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $metric = Argument::text($arguments, 'metric');

        if ($metric === null || $metric === '') {
            throw ToolRefused::badArguments('A metric is needed. Use list_metrics to find one.');
        }

        // A projection wants more history than a question about last month. A year of monthly
        // buckets is the shortest window in which the seasonal candidates can be backtested at
        // all, and `last_365_days` is how this system spells a year.
        $range = EngineReading::range($arguments, 'last_365_days');
        $grain = Argument::text($arguments, 'grain') ?? Grain::suggest($range);
        $range = $this->wholeBuckets($range, $grain);

        try {
            $query = AnalyticsQuery::fromArray([
                'metrics' => [$metric],
                'grain' => $grain,
                // Every bucket in the window, newest page first — the same construction
                // `ForecastRequest` makes, for the same reason: a page taken from the old end
                // would project forward from a point in the past.
                'limit' => AnalyticsQuery::MAX_LIMIT,
                'direction' => 'desc',
                'totals' => false,
            ], $context->user, $range);
        } catch (InvalidAnalyticsQuery $e) {
            throw ToolRefused::badArguments(Redactor::string($e->getMessage()));
        }

        $metricContext = MetricContext::from(
            app(CompanyContext::class),
            $range,
            $context->currency,
            false,
        );

        $outlook = $this->outlook->project(
            $query,
            $metricContext,
            $grain,
            Argument::whole($arguments, 'horizon', 3, 1, self::MAX_HORIZON),
        );

        $projection = EngineReading::plain($outlook['projection']);
        $meta = $outlook['meta'];

        return new ToolResult(
            data: [
                'metric' => $metric,
                'grain' => $grain,
                'period' => EngineReading::plain($meta['range'] ?? null),
                'currency' => $meta['currency'] ?? null,
                'columns' => $this->columns($metric),
                // History and projection in one table, each row saying which it is. A reader
                // looking at the answer can see where the measurement stops without reading a
                // sentence about it, and a model copying a figure out of it cannot turn a
                // projected bucket into a measured one by calling it last month's.
                'rows' => $this->rows($outlook, MetricRegistry::get($metric)->isMoney(), $context->isArabic()),
                'projection' => $projection,
                'anomalies' => EngineReading::plain($outlook['anomalies']),
                // §33's flag. Without it the assistant reads a month the shelf was empty as a
                // month demand fell, which is the one misreading of this table that sounds most
                // like analysis — "sales declined in March" about a March nobody could buy in.
                'stockouts' => EngineReading::plain($outlook['stockouts']),
                'observations' => $meta['observations'] ?? 0,
                'buckets_not_measured' => $meta['buckets_not_measured'] ?? 0,
                'buckets_estimated' => $meta['buckets_estimated'] ?? 0,
                'buckets_incomplete' => $meta['buckets_incomplete'] ?? 0,
                'buckets_dropped' => $meta['buckets_dropped'] ?? 0,
                'anomalies_unavailable' => EngineReading::plain($meta['anomalies_unavailable'] ?? null),
            ],
            classification: Classification::INTERNAL,
            note: $this->caveat($projection, $meta, EngineReading::plain($outlook['stockouts'])),
            direction: 'Say which method was chosen and what its measured error was. A projection '
                .'is the shape of past history extended; it is not a commitment and it knows nothing '
                .'of a promotion, a holiday, a lost customer or a won tender. Where `stockouts` '
                .'names buckets, those buckets record what could be sold rather than what was '
                .'wanted: do not describe them as a fall in demand, and say the projection built '
                .'through them is a floor. Where a row of the history has the state `estimated`, its '
                .'figure is an estimate: say so with every such figure you name, and never put a rise '
                .'or a fall between it and another month down to the business.',
        );
    }

    /**
     * The same window, beginning on a bucket boundary.
     *
     * `last_365_days` at a monthly grain starts in the middle of a month, and the engine
     * answers for the part of that month inside the window — a fortnight presented as a month.
     * A fit reads that stub as a collapse at the start of the series and tilts the whole line.
     * `Outlook` already trims the part-elapsed bucket off the *end* for exactly this reason;
     * this is the same trim at the beginning, and it is done here rather than in `Outlook`
     * because the Outlook screen's own ranges are chosen by the owner and may deliberately
     * begin mid-period.
     *
     * Only ever narrows: the window never reaches earlier than the reader asked for.
     */
    private function wholeBuckets(DateRange $range, string $grain): DateRange
    {
        $floor = Grain::bucketStart($grain, $range->start);

        if ($floor->isSameDay($range->start)) {
            return $range;
        }

        // The first moment of the next bucket: one microsecond past the end of the one the
        // window begins inside.
        $next = Grain::bucketEnd($grain, $floor->format('Y-m-d H:i:s'))->addMicrosecond();

        // A window shorter than two of its own buckets has nothing left once the stub comes
        // off, and a projection over no history at all is worse than one over a short one.
        // The engine's own refusal is the better answer there, so the window is left as asked.
        return $next->greaterThanOrEqualTo($range->end)
            ? $range
            : DateRange::of($next, $range->end, $range->preset);
    }

    /**
     * Period, then what the row is, then the figure.
     *
     * The metric column comes from `EngineReading`, so its label, value type and unit are the
     * same three strings every other table in the application writes for that metric. `basis`
     * is not a registered dimension — it is a property of the row rather than of the data — so
     * it is written here and placed where a reader meets it before the number.
     *
     * @return list<array<string, mixed>>
     */
    private function columns(string $metric): array
    {
        $columns = EngineReading::columns([], [$metric], true);

        array_splice($columns, 1, 0, [[
            'key' => 'basis',
            'kind' => 'dimension',
            'label' => 'Basis',
            'label_ar' => 'الأساس',
        ]]);

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $outlook
     * @return list<array<string, mixed>>
     */
    private function rows(array $outlook, bool $money, bool $arabic): array
    {
        $metric = (string) $outlook['meta']['metric'];
        $rows = [];

        foreach ($outlook['history'] as $point) {
            // A month of the history may be an estimate too, and then it was not measured.
            $estimated = ($point['state'] ?? 'ok') === 'estimated';

            $rows[] = [
                'period' => $point['bucket'],
                'group' => ['basis' => match (true) {
                    $estimated => $arabic ? 'تقدير' : 'estimate',
                    default => $arabic ? 'مقاس' : 'measured',
                }],
                'metrics' => [$metric => ['value' => $point['value'], 'state' => $estimated ? 'estimated' : 'ok', 'is_money' => $money]],
            ];
        }

        foreach ($outlook['projection']->points as $point) {
            $rows[] = [
                'period' => $point['bucket'],
                'group' => ['basis' => $arabic ? 'مُسقَط' : 'projected'],
                'metrics' => [$metric => [
                    'value' => (string) $point['value'],
                    // Estimated, not ok. The clients already write "(estimated)" beside such a
                    // figure, so a projected bucket is marked in the table itself rather than
                    // only in the column beside it.
                    'state' => 'estimated',
                    'is_money' => $money,
                ]],
            ];
        }

        return $rows;
    }

    /**
     * What the reader must be told about this projection, in the answer rather than in a footnote.
     *
     * @param  array<string, mixed>  $projection
     * @param  array<string, mixed>  $meta
     * @return array{en: string, ar: string}|null
     */
    private function caveat(array $projection, array $meta, mixed $stockouts = null): ?array
    {
        $said = array_filter([$this->aboutTheLine($projection, $meta, $stockouts), ...$meta['notes'] ?? []]);

        return $said === [] ? null : [
            'en' => implode(' ', array_column($said, 'en')),
            'ar' => implode(' ', array_column($said, 'ar')),
        ];
    }

    /**
     * @param  array<string, mixed>  $projection
     * @param  array<string, mixed>  $meta
     * @return array{en: string, ar: string}|null
     */
    private function aboutTheLine(array $projection, array $meta, mixed $stockouts): ?array
    {
        if (($projection['available'] ?? false) !== true) {
            // The engine says what it would have needed — "8 months are needed, 5 are
            // measured" — and that sentence is more use to a reader than the bare fact of a
            // refusal, so it is carried through rather than replaced.
            return [
                'en' => is_string($projection['reason'] ?? null)
                    ? $projection['reason']
                    : 'No projection could be made from this history.',
                'ar' => is_string($projection['reason_ar'] ?? null)
                    ? $projection['reason_ar']
                    : 'تعذّر إجراء إسقاط من هذا التاريخ.',
            ];
        }

        $holes = (int) ($meta['buckets_not_measured'] ?? 0)
            + (int) ($meta['buckets_incomplete'] ?? 0)
            + (int) ($meta['buckets_dropped'] ?? 0);

        /*
         * The stock-out note comes first and is not merged with the holes one.
         *
         * They are different warnings about the same history: a hole is a bucket the mirror could
         * not measure, and a flagged bucket is one it measured correctly where the figure is a
         * floor. Collapsing them into "not complete" would lose the only one the assistant can be
         * actively wrong about, because a bucket during which nothing was on the shelf still looks
         * like an ordinary measured low month.
         */
        $flagged = is_array($stockouts) ? (int) ($stockouts['buckets_flagged'] ?? 0) : 0;

        if ($flagged > 0) {
            return [
                'en' => $flagged.' '.($flagged === 1 ? 'bucket' : 'buckets').' of this history '
                    .'had nothing on the shelf, so '.($flagged === 1 ? 'it records' : 'they record')
                    .' what could be sold rather than what was wanted. The projection is a floor.'
                    .($holes > 0 ? ' The history is also not complete.' : ''),
                'ar' => ($flagged === 2 ? 'فترتان' : Figures::periods($flagged)).' من هذا التاريخ لم يكن فيها شيء على الرف، فهي تسجّل ما '
                    .'أمكن بيعه لا ما كان مطلوباً. والإسقاط حدٌّ أدنى.'
                    .($holes > 0 ? ' كما أن التاريخ غير مكتمل.' : ''),
            ];
        }

        if ($holes === 0) {
            return null;
        }

        return [
            'en' => 'The history behind this projection is not complete.',
            'ar' => 'التاريخ الذي بُني عليه هذا الإسقاط غير مكتمل.',
        ];
    }
}
