<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * What the steps of a process came to: the numbers {@see Mining} counted, and each of them as a figure that says how sure
 * it is. It is kept as it is told, so that a million steps are read once.
 *
 * @phpstan-type Told array<string, mixed>
 */
final readonly class Mined
{
    /** The shape of what is kept: one of another shape is worked out again. */
    public const SHAPE = 2;

    /** Fewer than so many cases say what they were and not what is usual. */
    public const FEW = 5;

    /** @param  Told  $told */
    public function __construct(public array $told) {}

    public function cases(string $what = 'all'): int
    {
        return $this->told['cases'][$what];
    }

    /** How long a whole case takes, in the middle. Of a handful it says of how many. */
    public function usual(): Metric
    {
        $time = $this->told['time'];

        return $time['median'] === null ? $this->whyNoTime() : self::hours($time['median'], $time['number'], $time['of_a_day'] > 0);
    }

    /** The same on days people work, unknown where nobody recorded which those are. */
    public function usualOnWorkingDays(): Metric
    {
        $time = $this->told['time'];

        return match (true) {
            $time['median'] === null => $this->whyNoTime(),
            $time['working'] === null => Metric::missing(Unavailable::NOBODY_RECORDED_IT, 'The days people work where the company is are not on record.', 'أيام العمل في بلد الشركة غير مسجّلة.'),
            default => self::hours($time['working'], $time['number'], $time['of_a_day'] > 0),
        };
    }

    /** The middle with those that are still open, which were longer already than some that are done. */
    public function usualWithTheOpen(): Metric
    {
        $time = $this->told['time'];

        return match (true) {
            $time['with_the_open'] !== null => self::hours($time['with_the_open'], $time['number'] + $time['open_number'], $time['of_a_day'] > 0),
            $time['number'] + $time['open_number'] === 0 => $this->whyNoTime(),
            default => Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'Fewer than half of the cases are done, so nobody can say how long the middle one takes.', 'أقل من نصف الحالات اكتمل، فلا يمكن معرفة كم تستغرق الحالة الوسطى.'),
        };
    }

    public function mostlyUnder(): Metric
    {
        $time = $this->told['time'];

        return match (true) {
            $time['most'] === null => $this->whyNoTime(),
            $time['number'] < self::FEW => Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'There are too few cases to say what nine of ten stay under.', 'الحالات قليلة جداً لمعرفة المدة التي لا تتجاوزها تسع من كل عشر.'),
            default => self::hours($time['most'], $time['number'], $time['of_a_day'] > 0),
        };
    }

    /** Out of 100 cases that could be judged by an agreed time, those that kept it. Without an agreement there is none. */
    public function inTime(): Metric
    {
        [$kept, $judged] = [0, 0];

        foreach ($this->told['agreed'] as $one) {
            $kept += $one['kept'];
            $judged += $one['kept'] + $one['late'] + $one['open_late'];
        }

        return $this->told['agreed'] === []
            ? Metric::missing(Unavailable::NO_TARGET_SET, 'No time was agreed for this process.', 'لم يُتفق على زمن لهذه العملية.')
            : self::share($kept, $judged);
    }

    /** Out of 100 cases, those in which something was done again, of those alone of which somebody would have told it. */
    public function doneAgain(): Metric
    {
        return $this->ofThoseTold($this->told['back'], $this->told['again']['told']);
    }

    /** Out of 100 cases that came to an end, those in which nothing had failed or was done again. One under way is not right yet. */
    public function rightFirst(): Metric
    {
        return $this->ofThoseTold($this->told['again']['right'], $this->told['again']['judged']);
    }

    private function ofThoseTold(int $part, int $of): Metric
    {
        [$told, $all] = [$this->told['again']['told'], $this->cases()];

        return $all > 0 && $told === 0
            ? Metric::missing(Unavailable::NO_SOURCE_TELLS_IT, 'No source says whether a step of this process failed or was done again.', 'لا يوضح أي مصدر إن كانت خطوة من هذه العملية قد فشلت أو أُعيدت.')
            : self::shareOfTold($part, $of, $told, $all);
    }

    /** A share of cases, of which it is told for only so many of all whether something was done again. */
    public static function shareOfTold(int $part, int $of, int $told, int $all): Metric
    {
        $share = self::share($part, $of);

        return $told < $all && $share->isAvailable()
            ? Metric::estimated(BigDecimal::of((string) $share->decimal()), "Of {$told} of {$all} cases it is told whether something was done again.", ['unit' => 'percent', 'of' => $of], "لا يُعرف ذلك إلا عن {$told} من أصل {$all} حالة.")
            : $share;
    }

    /**
     * The teams as far as they may be shown. Beside one that is too small the others are not shown either: what they leave
     * of the whole would be its own.
     *
     * @return list<array{key: string, number: int, median: ?int}>
     */
    public function teams(): array
    {
        return $this->told['teams_not_shown'] === 0 || $this->told['people_not_shown'] >= Template::LEAST_PEOPLE ? $this->told['teams'] : [];
    }

    /** Out of 100 cases that could be judged, those that went as the process is meant to go. */
    public function asMeant(): Metric
    {
        return $this->told['meant']['is_known']
            ? self::share($this->told['meant']['as_meant'], $this->told['meant']['judged'])
            : Metric::missing(Unavailable::NO_TARGET_SET, 'Nobody has said how this process is meant to go.', 'لم يحدد أحد كيف يفترض أن تسير هذه العملية.');
    }

    /** Where most of the time between steps passes, the share of all time between steps beside it. */
    public function mostTimePasses(): array
    {
        $all = array_sum(array_column($this->told['ways'], 'total'));

        return array_map(static fn (array $one): array => [...$one, 'share' => self::share($one['total'], $all)], $this->told['ways']);
    }

    /** What a part is out of 100, with one place. Of nothing there is no share. */
    public static function share(int $part, int $of): Metric
    {
        return $of === 0
            ? Metric::unavailable(Unavailable::NO_ACTIVITY)
            : Metric::ok(BigRational::of($part)->multipliedBy(100)->dividedBy($of)->toScale(1, RoundingMode::HalfUp), ['unit' => 'percent', 'of' => $of]);
    }

    /** Seconds as hours with one place, or as days from three days on. A step of which only the day is known makes it an estimate. */
    public static function hours(?int $seconds, int $of = PHP_INT_MAX, bool $isOfADay = false): Metric
    {
        if ($seconds === null) {
            return Metric::unavailable(Unavailable::NO_ACTIVITY);
        }

        $isLong = $seconds >= 3 * 86_400;
        $value = BigDecimal::of($seconds)->dividedBy($isLong ? 86_400 : 3_600, 1, RoundingMode::HalfUp);
        $meta = ['unit' => $isLong ? 'days' : 'hours'];

        return match (true) {
            $of < self::FEW => Metric::estimated($value, "Number of cases: {$of}. This is what they took, and not what is usual.", $meta, "عدد الحالات: {$of}. هذا ما استغرقته، وليس المعتاد."),
            $isOfADay => Metric::estimated($value, 'Of some steps only the day is known, not the hour.', $meta, 'يُعرف يوم بعض الخطوات فقط دون الساعة.'),
            default => Metric::ok($value, $meta),
        };
    }

    private function whyNoTime(): Metric
    {
        $cases = $this->told['cases'];

        return match (true) {
            $cases['all'] === 0 => Metric::unavailable(Unavailable::NO_ACTIVITY),
            $cases['end_unknown'] === $cases['all'] => Metric::missing(Unavailable::NO_SOURCE_TELLS_IT, 'No source says when a case of this process is done.', 'لا يوضح أي مصدر متى تنتهي حالة من هذه العملية.'),
            $cases['ended_here'] === 0 => Metric::missing(Unavailable::NO_ACTIVITY, 'No case was finished in these days.', 'لم تنتهِ أي حالة في هذه الأيام.'),
            default => Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'Nobody saw how the finished cases began, or they ended early.', 'لم تُعرف بداية الحالات المنتهية، أو أنها انتهت مبكراً.'),
        };
    }
}
