<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ValueType;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What came of something that was said or done: the same figure over the same number of days, before and
 * after, and a forecast laid beside what came in.
 */
final readonly class HowItTurnedOut
{
    public const REACHED = 'reached';

    public const PARTLY = 'partly';

    public const MISSED = 'missed';

    public const WORSE = 'worse';

    public const UNKNOWN = 'unknown';

    /** Of what was expected. Four fifths of it is as good as reached: the days before and after never match. */
    private const AS_GOOD_AS_REACHED = '0.8';

    /** A figure that moved by less has not moved. */
    private const STILL = '2';

    public function __construct(private Reading $reading, private Ahead $ahead) {}

    /**
     * @param  string  $better  `up` or `down`: the way it had to go
     * @param  string|null  $expected  by how many of a hundred, where that was assumed
     * @return array{change: string|null, in_points: bool, outcome: string}
     */
    public function compare(string $metric, Metric $before, Metric $after, string $better, ?string $expected): array
    {
        $inPoints = MetricRegistry::has($metric) && MetricRegistry::get($metric)->valueType === ValueType::PERCENT;
        [$was, $is] = [$this->reading->amount($before), $this->reading->amount($after)];
        $change = $inPoints ? ($was === null || $is === null ? null : $is->minus($was)) : $this->reading->change($is, $was);

        if ($change === null || ($was !== null && $before->money()?->currency !== $after->money()?->currency)) {
            return ['change' => null, 'in_points' => $inPoints, 'outcome' => self::UNKNOWN];
        }

        $towards = $better === 'up' ? $change : $change->negated();
        $needed = $expected === null ? null : BigDecimal::of($expected)->abs()->multipliedBy(self::AS_GOOD_AS_REACHED);

        return ['change' => (string) $change->toScale(1, RoundingMode::HalfUp), 'in_points' => $inPoints, 'outcome' => match (true) {
            $towards->isLessThanOrEqualTo('-'.self::STILL) => self::WORSE,
            $towards->isLessThan(self::STILL) => self::MISSED,
            $needed === null || $towards->isGreaterThanOrEqualTo($needed) => self::REACHED,
            default => self::PARTLY,
        }];
    }

    /**
     * How far a forecast was off, and whether what came in lay between the edges it named.
     *
     * @return array{off: string|null, within: bool|null}
     */
    public function off(Metric $expected, Metric $actual, ?Metric $low, ?Metric $high): array
    {
        [$said, $is] = [$this->reading->amount($expected), $this->reading->amount($actual)];
        $off = $said === null || $is === null || $is->isZero() ? null : $said->minus($is)->abs()->multipliedBy(100)->dividedBy($is->abs(), 1, RoundingMode::HalfUp);
        [$from, $to] = [$low === null ? null : $this->reading->amount($low), $high === null ? null : $this->reading->amount($high)];

        return ['off' => $off === null ? null : (string) $off, 'within' => $from === null || $to === null || $is === null ? null : ! ($is->isLessThan($from) || $is->isGreaterThan($to))];
    }

    /**
     * What a figure is expected to come to over the next whole months, or null where nothing honest can be
     * said.
     *
     * @return array<string, mixed>|null
     */
    public function forecast(string $metric, int $months, MetricContext $context): ?array
    {
        $told = $this->ahead->of($metric, $months, $context, null);

        if ($told['expected'] === null) {
            return null;
        }

        $in = static fn (?BigDecimal $amount): ?array => $amount === null ? null
            : (MetricRegistry::get($metric)->valueType === ValueType::MONEY ? Metric::ok(Money::of($amount, $context->reportingCurrency)) : Metric::ok($amount))->toKept();
        $projection = $told['projection'];

        return [
            'metric' => $metric, 'days_from' => $told['from'], 'days_to' => $told['to'], 'expected' => $in($told['expected']), 'low' => $in($told['low']), 'high' => $in($told['high']),
            'past' => $in($told['past']), 'method' => (string) $projection->method, 'method_version' => $projection->methodVersion(), 'observations' => $told['known'], 'folds' => $projection->accuracy->folds,
            'error_percent' => $projection->accuracy->mape === null ? null : (string) $projection->accuracy->mape->toScale(2, RoundingMode::HalfUp),
            'made_on' => CarbonImmutable::now(BusinessTime::zone())->toDateString(),
        ];
    }
}
