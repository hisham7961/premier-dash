<?php

declare(strict_types=1);

namespace App\Domain\Dashboards;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Currency;
use Illuminate\Support\Facades\Validator;

/**
 * A dashboard's widgets, checked and made safe to store — V3 §38.
 *
 * §38: *"Use structured validated configuration. No executable custom JavaScript or SQL."*
 * Everything that survives this class is an identifier from a registry, a number inside a
 * declared bound, or a string the owner typed into a title. Anything else is dropped rather
 * than stored, so a configuration that reaches the renderer cannot carry an instruction.
 *
 * What is deliberately NOT stored:
 *
 *  - Companies. §38: *"Prevent shared dashboards from granting access to restricted
 *    companies or metrics."* A widget that remembered a company would hand that company to
 *    whoever opened the dashboard next. The scope comes from the request, every time.
 *  - A permission, a role, or any other grant.
 *  - The endpoint a panel widget reads. That is named in `WidgetKind`, so a stored widget
 *    cannot aim at a path somebody chose.
 *  - Results. The layout is a question, like a saved analysis; the answer is computed for the
 *    reader who opens it.
 *
 * A metric the reader cannot see is NOT rejected here. Validation is about the shape of the
 * configuration; authorisation is the renderer's job, on every execution, against whoever is
 * running it — which is the only way a shared dashboard can be safe at all.
 */
final class DashboardLayout
{
    public const VERSION = 1;

    public const MAX_WIDGETS = 24;

    public const MAX_WIDTH = 4;

    public const MAX_HEIGHT = 3;

    /**
     * @param  array<int, mixed>  $widgets
     * @return list<array<string, mixed>>
     *
     * @throws InvalidWidget
     */
    public static function validate(array $widgets): array
    {
        if (count($widgets) > self::MAX_WIDGETS) {
            throw new InvalidWidget(
                'widgets',
                'A dashboard holds at most '.self::MAX_WIDGETS.' widgets.',
                'أكبر عدد من العناصر في اللوحة الواحدة هو '.self::MAX_WIDGETS.'.',
            );
        }

        $clean = [];
        $seen = [];

        foreach (array_values($widgets) as $index => $widget) {
            if (! is_array($widget)) {
                throw new InvalidWidget("widgets.{$index}", 'A widget must be an object.', 'عنصر في اللوحة أُرسل بصيغة غير مفهومة.');
            }

            $row = self::one($widget, $index);

            if (isset($seen[$row['id']])) {
                throw new InvalidWidget(
                    "widgets.{$index}.id",
                    'Two widgets share the identifier '.$row['id'].'.',
                    'لعنصرين في اللوحة المعرّف نفسه: '.$row['id'].'.',
                );
            }

            $seen[$row['id']] = true;
            $clean[] = $row;
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>
     *
     * @throws InvalidWidget
     */
    private static function one(array $widget, int $index): array
    {
        $at = "widgets.{$index}";
        $kind = is_string($widget['kind'] ?? null) ? $widget['kind'] : '';

        if (! WidgetKind::has($kind)) {
            throw new InvalidWidget("{$at}.kind", "Unknown widget '{$kind}'.", "لا يوجد عنصر باسم '{$kind}'.");
        }

        $spec = WidgetKind::get($kind);

        $row = [
            'id' => self::identifier($widget['id'] ?? null, $index),
            'kind' => $kind,
            'title' => self::title($widget['title'] ?? null),
            'title_ar' => self::title($widget['title_ar'] ?? null),
            'width' => self::bounded($widget['width'] ?? null, 1, self::MAX_WIDTH, $spec['size']['w']),
            'height' => self::bounded($widget['height'] ?? null, 1, self::MAX_HEIGHT, $spec['size']['h']),
            'range' => self::range($widget['range'] ?? null, $at),
        ];

        if ($kind === WidgetKind::ENTERPRISE_VIEW) {
            return [...$row, 'view' => self::named($widget['view'] ?? null, '/^[a-z_]+\.[a-z0-9_]+$/', "{$at}.view"), 'block' => self::named($widget['block'] ?? null, '/^[a-z0-9_.-]+$/', "{$at}.block")];
        }

        if (! WidgetKind::isQuery($kind)) {
            // A panel widget has no query of its own: it shows an engine's answer, and which
            // engine is decided by its kind. Nothing else about it is configurable, which is
            // why there is nothing else to check.
            return $row;
        }

        $metrics = self::metrics($widget['metrics'] ?? [], $spec['metrics'], $at);
        $grain = $spec['grain'] ? self::grain($widget['grain'] ?? null, $at) : null;

        self::drawable($kind, $metrics, $grain, $at);

        return [
            ...$row,
            'metrics' => $metrics,
            'dimensions' => self::dimensions($widget['dimensions'] ?? [], $spec['dimensions'], $at),
            'grain' => $grain,
            'compare' => self::compare($widget['compare'] ?? null, $at),
            'tax' => self::tax($widget['tax'] ?? null, $at),
            'currency' => self::currency($widget['currency'] ?? null, $at),
            'limit' => self::bounded($widget['limit'] ?? null, 1, 50, 10),
            'sort' => self::sort($widget['sort'] ?? null, $widget['metrics'] ?? [], $at),
            'direction' => in_array($widget['direction'] ?? null, ['asc', 'desc'], true)
                ? $widget['direction']
                : 'desc',
        ];
    }

    /**
     * The name of a page or of a part of it, or null while nobody chose one. Whether there is such a page, and whether
     * it is this reader's, is said by the center each time it is drawn.
     *
     * @throws InvalidWidget
     */
    private static function named(mixed $given, string $spelled, string $at): ?string
    {
        if ($given === null || $given === '') {
            return null;
        }

        if (! is_string($given) || strlen($given) > 100 || preg_match($spelled, $given) !== 1) {
            throw new InvalidWidget($at, 'This is not the name of a page of the connectivity center.', 'هذا ليس اسم صفحة في مركز التكاملات.');
        }

        return $given;
    }

    private static function identifier(mixed $given, int $index): string
    {
        $value = is_string($given) ? trim($given) : '';

        // The identifier is the client's handle for a widget while it is being dragged about.
        // Anything that is not a plain token is replaced rather than refused: it carries no
        // meaning worth arguing over, and a generated one always works.
        return preg_match('/^[A-Za-z0-9_-]{1,40}$/', $value) === 1 ? $value : 'w'.($index + 1);
    }

    private static function title(mixed $given): ?string
    {
        if (! is_string($given)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', $given) ?? '');

        return $value === '' ? null : mb_substr($value, 0, 80);
    }

    private static function bounded(mixed $given, int $min, int $max, int $fallback): int
    {
        if (! is_numeric($given)) {
            return $fallback;
        }

        return max($min, min($max, (int) $given));
    }

    /**
     * @param  array{0: int, 1: int}  $bounds
     * @return list<string>
     *
     * @throws InvalidWidget
     */
    private static function metrics(mixed $given, array $bounds, string $at): array
    {
        $list = self::tokens($given);

        foreach ($list as $metric) {
            if (! MetricRegistry::has($metric)) {
                throw new InvalidWidget("{$at}.metrics", "Unknown metric '{$metric}'.", "لا يوجد مقياس باسم '{$metric}'.");
            }
        }

        [$min, $max] = $bounds;

        if (count($list) < $min || count($list) > $max) {
            throw new InvalidWidget(
                "{$at}.metrics",
                $min === $max
                    ? "This widget takes exactly {$min} ".($min === 1 ? 'figure.' : 'figures.')
                    : "This widget takes between {$min} and {$max} figures.",
                $min === $max
                    ? "عدد الأرقام في هذا العنصر يجب أن يكون {$min}."
                    : "عدد الأرقام في هذا العنصر يجب أن يكون بين {$min} و{$max}.",
            );
        }

        return $list;
    }

    /**
     * @param  array{0: int, 1: int}  $bounds
     * @return list<string>
     *
     * @throws InvalidWidget
     */
    private static function dimensions(mixed $given, array $bounds, string $at): array
    {
        $list = self::tokens($given);

        foreach ($list as $dimension) {
            if (! DimensionRegistry::has($dimension)) {
                throw new InvalidWidget("{$at}.dimensions", "Unknown grouping '{$dimension}'.", "لا يوجد تقسيم باسم '{$dimension}'.");
            }
        }

        [$min, $max] = $bounds;

        if (count($list) < $min || count($list) > $max) {
            throw new InvalidWidget(
                "{$at}.dimensions",
                $max === 0
                    ? 'This widget takes no grouping.'
                    : "This widget takes between {$min} and {$max} groupings.",
                $max === 0
                    ? 'لا يقبل هذا العنصر أي تقسيم.'
                    : "عدد التقسيمات في هذا العنصر يجب أن يكون بين {$min} و{$max}.",
            );
        }

        return $list;
    }

    /** @return list<string> */
    private static function tokens(mixed $given): array
    {
        if (! is_array($given)) {
            return [];
        }

        $out = [];

        foreach ($given as $value) {
            if (is_string($value) && trim($value) !== '') {
                $out[] = trim($value);
            }
        }

        return array_values(array_unique($out));
    }

    /** @throws InvalidWidget */
    /**
     * Whether the engine will actually draw this widget, asked at the moment it is saved.
     *
     * The builder validated every part of a widget and never whether the parts go together, so
     * the owner could save a chart the engine refuses to run: a balance on a time axis, or a
     * donut of a figure whose slices do not add up to its own total. Nothing wrong was ever
     * SHOWN — the engine refuses at run time and says why — but a widget that can only ever
     * print its own refusal is not a saved dashboard, and the owner finds out after saving it
     * rather than while choosing it. Both web pickers already gate on these two predicates; this
     * closes the saved-layout path and the API path behind them.
     *
     * @param  list<string>  $metrics
     */
    private static function drawable(string $kind, array $metrics, ?string $grain, string $at): void
    {
        if ($grain !== null) {
            foreach ($metrics as $metric) {
                if (($refusal = AnalyticsQuery::refusesTimeGrain($metric, $grain)) !== null) {
                    throw new InvalidWidget("{$at}.grain", $refusal['en'], $refusal['ar']);
                }
            }
        }

        if ($kind !== WidgetKind::DONUT_CHART) {
            return;
        }

        foreach ($metrics as $metric) {
            $definition = MetricRegistry::get($metric);

            if (! Aggregation::totalsBySum($definition->aggregation)) {
                // A donut states each slice as a share of the whole, so the slices have to add
                // up to the whole. An average, a percentage or a distinct count does not: the
                // ring would be drawn out of figures whose sum is not a quantity of anything.
                throw new InvalidWidget(
                    "{$at}.metrics",
                    "'{$definition->label}' ({$definition->labelAr}) is not a figure whose parts add up "
                        .'to the whole, so it cannot be shown as shares of a total. Choose a figure that '
                        .'is summed, such as a total amount or a count.',
                    "'{$definition->labelAr}' ليس رقماً تُجمع أجزاؤه إلى الكل، فلا يُعرض حصصاً من إجمالي. "
                        .'اختر رقماً يُجمع، مثل مبلغ إجمالي أو عدد.',
                );
            }
        }
    }

    private static function grain(mixed $given, string $at): ?string
    {
        if ($given === null || $given === '') {
            return Grain::MONTH;
        }

        if (! is_string($given) || ! in_array($given, Grain::all(), true)) {
            throw new InvalidWidget("{$at}.grain", 'That is not a period this chart can be drawn over.', 'لا يُرسم هذا المخطط على هذا التقسيم الزمني.');
        }

        return $given;
    }

    /** @throws InvalidWidget */
    private static function compare(mixed $given, string $at): string
    {
        if ($given === null || $given === '') {
            return ComparisonMode::NONE;
        }

        if (! is_string($given) || ! in_array($given, ComparisonMode::all(), true)) {
            throw new InvalidWidget("{$at}.compare", 'That is not a comparison this product offers.', 'لا تقدّم المنصة هذه المقارنة.');
        }

        // A custom comparison needs two dates, which a widget has nowhere to keep: a dashboard
        // is re-run whenever it is opened, and a pair of fixed dates would quietly age.
        return $given === ComparisonMode::CUSTOM ? ComparisonMode::PREVIOUS : $given;
    }

    /** @throws InvalidWidget */
    private static function tax(mixed $given, string $at): ?string
    {
        if ($given === null || $given === '') {
            return null;
        }

        if (! is_string($given) || ! in_array($given, TaxPresentation::all(), true)) {
            throw new InvalidWidget("{$at}.tax", 'That is not a tax presentation.', 'هذه ليست طريقة لعرض الضريبة.');
        }

        return $given;
    }

    /**
     * The currency this widget reports in, or null to follow the reader's own.
     *
     * Checked against the currencies this installation has actually synchronised, through
     * `Currency::codeRules()` — the one currency validation in the codebase — rather than
     * against a three-letter pattern, because a code with no rate behind it produces a widget
     * that fails every time it is drawn.
     *
     * @throws InvalidWidget
     */
    private static function currency(mixed $given, string $at): ?string
    {
        if ($given === null || $given === '') {
            return null;
        }

        $value = is_string($given) ? mb_strtoupper(trim($given)) : '';

        $failed = Validator::make(
            ['currency' => $value],
            ['currency' => Currency::codeRules()],
        )->fails();

        if ($failed) {
            throw new InvalidWidget("{$at}.currency", 'That is not a currency this installation has synchronised.', 'لم تصل إلى المنصة أي مبالغ بهذه العملة.');
        }

        return $value;
    }

    /**
     * The period this widget asks about.
     *
     * A preset is stored by name, never as two dates, so "this month" is still this month when
     * the dashboard is opened in March. A custom range is the one case where dates are kept,
     * because that is what the owner asked for.
     *
     * @return array<string, string>|null
     *
     * @throws InvalidWidget
     */
    private static function range(mixed $given, string $at): ?array
    {
        if (! is_array($given)) {
            // No range of its own: the widget follows the dashboard's own period selector.
            return null;
        }

        $preset = is_string($given['preset'] ?? null) ? $given['preset'] : null;

        if ($preset === null || $preset === '') {
            return null;
        }

        if ($preset === 'custom') {
            $start = self::date($given['start'] ?? null);
            $end = self::date($given['end'] ?? null);

            if ($start === null || $end === null || $start > $end) {
                throw new InvalidWidget(
                    "{$at}.range",
                    'A fixed period needs a start and an end, in that order.',
                    'تحتاج الفترة المحددة إلى بداية ونهاية بعدها.',
                );
            }

            return ['preset' => 'custom', 'start' => $start, 'end' => $end];
        }

        if (! in_array($preset, DateRange::presets(), true)) {
            throw new InvalidWidget("{$at}.range", "Unknown period '{$preset}'.", "لا توجد فترة باسم '{$preset}'.");
        }

        return ['preset' => $preset];
    }

    private static function date(mixed $given): ?string
    {
        if (! is_string($given) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $given) !== 1) {
            return null;
        }

        [$y, $m, $d] = array_map('intval', explode('-', $given));

        return checkdate($m, $d, $y) ? $given : null;
    }

    /** @throws InvalidWidget */
    private static function sort(mixed $given, mixed $metrics, string $at): ?string
    {
        if (! is_string($given) || trim($given) === '') {
            return null;
        }

        $value = trim($given);

        // Sorting is by one of the widget's own figures. Naming a metric the widget does not
        // draw would make the order unexplainable from what is on the screen.
        if (! in_array($value, self::tokens($metrics), true)) {
            throw new InvalidWidget("{$at}.sort", 'A widget is ordered by one of the figures it shows.', 'يُرتَّب العنصر بأحد الأرقام التي يعرضها.');
        }

        return $value;
    }
}
