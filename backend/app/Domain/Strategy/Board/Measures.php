<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\WhenItWasRead;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOutcome;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * By what a decision is judged: one figure, over which days, and what is expected of it, agreed on before
 * anything is done. What it was before is read by the server and is never typed in.
 */
final readonly class Measures
{
    /** A figure no book holds, which a person tells with what they rest it on. */
    public const OWN = 'own';

    public function __construct(private CompanyFigures $figures, private WhenItWasRead $reading, private EntityClock $clock, private BooksOfACompany $books) {}

    /**
     * @param  array<string, mixed>  $given  metric, name, unit, expected, currency, higher_is_better, tolerance, from, to
     * @return array{0: array<string, mixed>|null, 1: list<string>}
     */
    public function plan(Knowledge $who, array $given, User $by): array
    {
        $isOwn = $given['metric'] === self::OWN;

        if (! $isOwn && ! in_array($given['metric'], CompanyFigures::ids(), true)) {
            return [null, ['figure_is_not_known']];
        }

        $needs = $isOwn ? [] : $this->figures->needs($who->company, [$given['metric']]);

        if (! Packet::mayRead($by, (int) $who->company->id, $needs)) {
            return [null, ['figure_is_not_open_to_you']];
        }

        $before = $isOwn ? null : $this->read($who, $given['metric'], self::before($this->clock->today($who->company), $given['from'], $given['to']));

        // In what it was expected is said by the books, whether or not its days have been read.
        $isMoney = ! $isOwn && (! MetricRegistry::has($given['metric']) || MetricRegistry::get($given['metric'])->isMoney());
        $currency = $isMoney ? $before['metric']?->money()?->currency ?? $this->books->of($who->company)->currency : null;

        if ($isMoney && $currency === null) {
            return [null, ['currency_is_not_known']];
        }

        return [[
            'metric' => $given['metric'], 'name' => $isOwn ? $given['name'] : null, 'unit' => $isOwn ? $given['unit'] ?? null : null,
            'expected' => (string) BigDecimal::of($given['expected'])->toScale(6, RoundingMode::HalfUp),
            'currency' => $currency,
            'higher_is_better' => (bool) $given['higher_is_better'], 'tolerance' => (string) ($given['tolerance'] ?? '10'), 'from' => $given['from'], 'to' => $given['to'],
            'before' => $before === null ? null : self::kept($before), 'needs' => $needs,
        ], []];
    }

    /** As many days as it is judged over, ending before it begins and no later than yesterday. */
    public static function before(CarbonImmutable $today, string $from, string $to): DateRange
    {
        $length = (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to));
        $end = min(CarbonImmutable::parse($from)->subDay()->toDateString(), $today->subDay()->toDateString());

        return DateRange::of(CarbonImmutable::parse($end)->subDays($length), $end);
    }

    /** @return array{metric: Metric|null, waits: Said|null, days: DateRange, needs: list<string>, digest: string|null} */
    public function read(Knowledge $who, string $metric, DateRange $days): array
    {
        $figure = $this->figures->metric($who->company, $metric, $days);
        $waits = $this->reading->waitsFor($who, $metric, $days);

        return [
            'metric' => $waits === null && $figure->metric->isAvailable() ? $figure->metric : null,
            'waits' => $waits ?? ($figure->metric->isAvailable() ? null : Said::of('strategy_board.outcome.figure_is_not_known', ['name' => PacketMaker::nameOf($metric)])),
            'days' => $days, 'needs' => $figure->needs, 'digest' => $figure->digest(),
        ];
    }

    /**
     * @param  array{metric: Metric|null, waits: Said|null, days: DateRange, digest: string|null}  $read
     * @return array<string, mixed>
     */
    public static function kept(array $read): array
    {
        return [
            'metric' => $read['metric']?->toKept(), 'value' => $read['metric']?->decimal(), 'waits' => $read['waits']?->toKept(),
            'from' => $read['days']->startDate(), 'to' => $read['days']->endDate(), 'digest' => $read['metric'] === null ? null : $read['digest'],
        ];
    }

    /**
     * What came of it against what was expected, by the span that was agreed on before.
     *
     * @param  array<string, mixed>  $measure
     * @return array{variance: string, off_percent: string|null, outcome: string}
     */
    public static function judge(array $measure, string $after): array
    {
        $expected = BigDecimal::of($measure['expected']);
        $variance = BigDecimal::of($after)->minus($expected);
        $span = $expected->abs()->multipliedBy($measure['tolerance'])->dividedBy(100, 6, RoundingMode::HalfUp);
        $isWithin = $variance->abs()->isLessThanOrEqualTo($span);

        return [
            'variance' => (string) $variance->toScale(6, RoundingMode::HalfUp),
            'off_percent' => $expected->isZero() ? null : (string) $variance->multipliedBy(100)->dividedBy($expected->abs(), 2, RoundingMode::HalfUp),
            'outcome' => $isWithin ? StrategyOutcome::AS_EXPECTED : ($variance->isPositive() === (bool) $measure['higher_is_better'] ? StrategyOutcome::BETTER : StrategyOutcome::WORSE),
        ];
    }
}
