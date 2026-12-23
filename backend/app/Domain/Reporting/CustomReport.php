<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\SavedAnalysis;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * A report somebody put together for an authority that has no form of its own here: which figures,
 * cut by what, over which period, in which kind of file.
 *
 * It holds a question and no answer, and it names no company: whoever runs it is answered for the
 * companies and the figures that are theirs.
 *
 * Saving one and opening one read it the same way, and what is wrong is kept as a reason. A figure
 * that has been withdrawn stays in the list under the name it was chosen by, and the report says it
 * cannot be run: a table with one column fewer would be sent as if it were what was asked for.
 *
 * @phpstan-type Problem array{code: string, message: string, message_ar: string}
 */
final class CustomReport
{
    /** The shape of what is stored, so a later one is refused and not misread. */
    public const VERSION = 1;

    public const FORMATS = ReportDefinition::DATA_FORMATS;

    private const LONGEST_CUSTOM_PERIOD = 1830;

    /**
     * @param  list<string>  $figures
     * @param  list<string>  $grouping
     * @param  array<string, array{en: string, ar: string}>  $names  what each figure and grouping was called when it was chosen
     * @param  list<Problem>  $problems
     */
    private function __construct(
        public readonly array $figures,
        public readonly array $grouping,
        public readonly ?string $grain,
        public readonly string $range,
        public readonly ?string $start,
        public readonly ?string $end,
        public readonly string $format,
        private readonly array $names,
        private readonly array $problems,
    ) {}

    public static function fromStored(SavedAnalysis $row): self
    {
        $stored = is_array($row->definition) ? $row->definition : [];

        return self::read($stored, (int) $row->definition_version > self::VERSION
            ? [self::problem('written_by_a_later_version',
                'This report was saved by a newer version of Premier than this one.',
                'حُفظ هذا التقرير بإصدار من Premier أحدث من هذا الإصدار.')]
            : []);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<Problem>  $problems
     */
    public static function read(array $input, array $problems = []): self
    {
        $names = is_array($input['names'] ?? null) ? $input['names'] : [];
        $figures = self::ids($input['figures'] ?? []);
        $grouping = self::ids($input['grouping'] ?? []);

        if ($figures === [] || count($figures) > AnalyticsQuery::MAX_METRICS) {
            $problems[] = self::problem('no_figure_chosen',
                'Choose between 1 and '.AnalyticsQuery::MAX_METRICS.' figures.',
                'اختر من رقم واحد إلى '.AnalyticsQuery::MAX_METRICS.' رقماً.');
        }

        if (count($grouping) > AnalyticsQuery::MAX_DIMENSIONS) {
            $problems[] = self::problem('grouped_too_finely',
                'A report is grouped by '.AnalyticsQuery::MAX_DIMENSIONS.' things at most.',
                'يُجمَّع التقرير وفق '.AnalyticsQuery::MAX_DIMENSIONS.' أبعاد على الأكثر.');
        }

        foreach ($figures as $figure) {
            if (! MetricRegistry::has($figure)) {
                $name = self::calledThen($names, $figure);
                $problems[] = self::problem('a_figure_was_withdrawn',
                    '"'.$name['en'].'" is no longer worked out, so this report cannot be run. Choose another figure in its place.',
                    'لم يعد الرقم «'.$name['ar'].'» يُحتسب، فلا يمكن تشغيل هذا التقرير. اختر رقماً آخر مكانه.');

                continue;
            }

            $names[$figure] = ['en' => MetricRegistry::get($figure)->label, 'ar' => MetricRegistry::get($figure)->labelAr];
        }

        foreach ($grouping as $dimension) {
            if (! DimensionRegistry::has($dimension) || DimensionRegistry::get($dimension)->unavailable !== null) {
                $name = self::calledThen($names, $dimension);
                $problems[] = self::problem('a_grouping_was_withdrawn',
                    'Figures can no longer be grouped by "'.$name['en'].'".',
                    'لم يعد من الممكن تجميع الأرقام وفق «'.$name['ar'].'».');

                continue;
            }

            $names[$dimension] = ['en' => DimensionRegistry::get($dimension)->label, 'ar' => DimensionRegistry::get($dimension)->labelAr];
        }

        $grain = is_string($input['grain'] ?? null) && $input['grain'] !== '' ? $input['grain'] : null;

        if ($grain !== null && ! Grain::valid($grain)) {
            $problems[] = self::problem('unknown_interval',
                'There is no interval called "'.$grain.'".',
                'لا توجد فترة تجميع باسم «'.$grain.'».');
        }

        [$range, $start, $end, $problems] = self::period($input, $problems);
        $format = is_string($input['format'] ?? null) ? $input['format'] : 'xlsx';

        if (! in_array($format, self::FORMATS, true)) {
            $problems[] = self::problem('unknown_format',
                'This report can be written as PDF, Excel, CSV, XML or JSON.',
                'يمكن كتابة هذا التقرير بصيغة PDF أو Excel أو CSV أو XML أو JSON.');
        }

        return new self(
            figures: $figures,
            grouping: $grouping,
            grain: $grain,
            range: $range,
            start: $start,
            end: $end,
            format: $format,
            names: array_intersect_key($names, array_flip([...$figures, ...$grouping])),
            problems: $problems,
        );
    }

    /**
     * Why this reader cannot be answered. Empty means they can.
     *
     * What a role does not open is one sentence that names nothing. Whoever may read all of it here
     * and only not take it away in a file is told which permission that takes.
     *
     * @return list<Problem>
     */
    public function problemsFor(User $reader): array
    {
        if ($this->problems !== []) {
            return $this->problems;
        }

        if ($this->withheldFrom($reader) !== []) {
            $lacks = $this->whatAFileLacks($reader);
            [$needs, $needsAr] = $lacks === null ? [null, null] : MissingPermission::said($lacks, $reader);

            return [$lacks === null
                ? self::problem('not_all_yours_to_read',
                    'This report uses figures your access does not include.',
                    'يستخدم هذا التقرير أرقاماً لا تشملها صلاحيتك.')
                : self::problem('not_yours_to_take_away',
                    'You may read this report here and not take it away in a file. '.$needs,
                    'يمكنك قراءة هذا التقرير هنا دون إخراجه في ملف. '.$needsAr)];
        }

        try {
            $this->question($reader);
        } catch (InvalidAnalyticsQuery) {
            return [$this->whyTheyDoNotFit()];
        }

        return [];
    }

    /** The permission somebody who may read its figures lacks for a file of them. Null where they may not read them. */
    public function whatAFileLacks(User $reader): ?string
    {
        $needed = MetricRegistry::permissionsBehind($this->figures);

        return $reader->firstMissing($needed) === null ? $reader->firstMissing(Permissions::filesNeed($needed)) : null;
    }

    /** Whether what it is written as is read by a program and not by a person. */
    public function isForAProgram(): bool
    {
        return in_array($this->format, ReportDefinition::PROGRAM_FORMATS, true);
    }

    /** @throws InvalidAnalyticsQuery */
    public function question(User $reader, ?DateRange $over = null): AnalyticsQuery
    {
        return AnalyticsQuery::fromArray([
            'metrics' => $this->figures,
            'dimensions' => $this->grouping,
            'grain' => $this->grain,
            'sort' => $this->grain !== null ? 'time' : ($this->grouping === [] ? null : 'label'),
            'direction' => 'asc',
            'limit' => AnalyticsQuery::MAX_LIMIT,
        ], $reader, $over ?? $this->dateRange());
    }

    public function dateRange(): DateRange
    {
        return $this->range === 'custom'
            ? DateRange::of(CarbonImmutable::parse((string) $this->start), CarbonImmutable::parse((string) $this->end), 'custom')
            : DateRange::preset($this->range);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'figures' => $this->figures,
            'grouping' => $this->grouping,
            'grain' => $this->grain,
            'range' => $this->range,
            'start' => $this->start,
            'end' => $this->end,
            'format' => $this->format,
            'names' => $this->names,
        ];
    }

    /**
     * What it is made of, in words, for one reader.
     *
     * @return array{figures: list<array<string, mixed>>, grouping: list<array<string, mixed>>, grain: ?string, range: string, start: ?string, end: ?string, format: string}
     */
    public function describedTo(User $reader): array
    {
        $withheld = $this->withheldFrom($reader);
        $named = fn (string $id): array => in_array($id, $withheld, true)
            ? ['key' => null, 'label' => null, 'label_ar' => null, 'withheld' => true]
            : ['key' => $id, 'label' => self::calledThen($this->names, $id)['en'], 'label_ar' => self::calledThen($this->names, $id)['ar'], 'withheld' => false];

        return [
            'figures' => array_map($named, $this->figures),
            'grouping' => array_map($named, $this->grouping),
            'grain' => $this->grain,
            'range' => $this->range,
            'start' => $this->start,
            'end' => $this->end,
            'format' => $this->format,
        ];
    }

    /** @return list<string> the figures and groupings this reader's role does not open */
    private function withheldFrom(User $reader): array
    {
        $known = array_values(array_filter($this->figures, MetricRegistry::has(...)));

        return [
            ...array_diff($known, MetricRegistry::readableBy($reader, $known)),
            ...array_filter($this->grouping, static fn (string $dimension): bool => DimensionRegistry::has($dimension)
                && ! DimensionPermissions::permitted($dimension, $reader)),
        ];
    }

    /** @return Problem */
    private function whyTheyDoNotFit(): array
    {
        foreach ($this->figures as $figure) {
            $metric = MetricRegistry::get($figure);

            foreach ($this->grouping as $dimension) {
                if (! $metric->supportsDimension($dimension)) {
                    $by = DimensionRegistry::get($dimension);

                    return self::problem('a_figure_does_not_split_that_way',
                        '"'.$metric->label.'" cannot be grouped by "'.$by->label.'".',
                        'لا يمكن تجميع «'.$metric->labelAr.'» وفق «'.$by->labelAr.'».');
                }
            }

            if ($this->grain !== null && AnalyticsQuery::refusesTimeGrain($figure, $this->grain) !== null) {
                return self::problem('a_figure_is_not_measured_over_time',
                    '"'.$metric->label.'" cannot be split over time this way.',
                    'لا يمكن توزيع «'.$metric->labelAr.'» على الزمن بهذه الطريقة.');
            }
        }

        return self::problem('cannot_be_answered',
            'These choices cannot be put in one table. Choose a longer interval or fewer groupings.',
            'لا يمكن جمع هذه الاختيارات في جدول واحد. اختر فترة تجميع أطول أو أبعاداً أقل.');
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<Problem>  $problems
     * @return array{0: string, 1: ?string, 2: ?string, 3: list<Problem>}
     */
    private static function period(array $input, array $problems): array
    {
        $range = is_string($input['range'] ?? null) && $input['range'] !== '' ? $input['range'] : 'last_month';

        if ($range !== 'custom') {
            if (in_array($range, DateRange::presets(), true)) {
                return [$range, null, null, $problems];
            }

            return ['last_month', null, null, [...$problems, self::problem('unknown_period',
                'There is no period called "'.$range.'".',
                'لا توجد فترة باسم «'.$range.'».')]];
        }

        $start = self::day($input['start'] ?? null);
        $end = self::day($input['end'] ?? null);

        if ($start === null || $end === null || $start > $end
            || CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) > self::LONGEST_CUSTOM_PERIOD) {
            return ['last_month', null, null, [...$problems, self::problem('period_not_readable',
                'Give a first day and a last day, at most five years apart.',
                'اذكر يوم البداية ويوم النهاية، وبينهما خمس سنوات على الأكثر.')]];
        }

        return ['custom', $start, $end, $problems];
    }

    private static function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /** @return list<string> */
    private static function ids(mixed $value): array
    {
        return is_array($value)
            ? array_values(array_unique(array_filter($value, static fn (mixed $id): bool => is_string($id) && $id !== '')))
            : [];
    }

    /**
     * @param  array<string, mixed>  $names
     * @return array{en: string, ar: string}
     */
    private static function calledThen(array $names, string $id): array
    {
        $then = is_array($names[$id] ?? null) ? $names[$id] : [];

        return [
            'en' => is_string($then['en'] ?? null) ? $then['en'] : $id,
            'ar' => is_string($then['ar'] ?? null) ? $then['ar'] : $id,
        ];
    }

    /** @return Problem */
    private static function problem(string $code, string $message, string $messageAr): array
    {
        return ['code' => $code, 'message' => $message, 'message_ar' => $messageAr];
    }
}
