<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\Money;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What to look at first. Six things are weighed: what hangs on it, how many days are left, whether it is a matter of law,
 * how sure it is, how little it costs to settle and how many engines tell of it. The weights are those of the company,
 * changed by proposal and approval like every score of the center.
 *
 * What is critical and open stands before everything, whatever its score, and behind it what is critical and put off. What is not known takes its weight out and is
 * named, and of an alert of which too little is known there is no score: it stands by its severity after the others of it.
 */
final readonly class Priority
{
    public const MODEL = 'tower.priority';

    private const WEIGHTS = ['effect' => '3', 'days_left' => '2', 'law' => '2', 'sure' => '1', 'effort' => '1', 'together' => '1'];

    private const LEAST = '50';

    private const OF_SEVERITY = [Severity::CRITICAL => '100', Severity::HIGH => '75', Severity::MEDIUM => '50'];

    /** From this share of the sales of a month on an amount counts so much, in percent. */
    private const OF_MONEY = ['5' => '100', '1' => '75', '0.1' => '50'];

    private const OF_DAYS = [0 => '100', 4 => '90', 8 => '75', 31 => '50'];

    private const OF_SURE = ['high' => '100', 'medium' => '60', 'low' => '30'];

    private const OF_EFFORT = ['small' => '100', 'low' => '100', 'medium' => '60', 'large' => '25', 'high' => '25'];

    /** The sales of a month, by the books first and by the shops where there are none. */
    private const SALES = ['revenue', 'store_sales'];

    public function __construct(private ScoreDesk $desk, private EntityClock $clock, private FigureNow $figures, private InOneCurrency $currencies) {}

    public static function model(): ScoreModel
    {
        return new ScoreModel(self::MODEL, self::WEIGHTS, self::LEAST, 'enterprise_tower.priority.parts', 'enterprise_tower.priority.name');
    }

    /**
     * @param  list<Alert>  $alerts
     * @return list<Ranked> what comes first is first
     */
    public function of(array $alerts, User $reader): array
    {
        $companies = TheseCompanies::of(array_values(array_unique(array_map(static fn (Alert $one): int => $one->company(), $alerts))));
        [$today, $scores, $ranked] = [[], [], []];

        foreach ($alerts as $one) {
            $company = $companies[$one->company()] ?? null;

            if ($company === null) {
                continue;
            }

            $today[$company->id] ??= $this->clock->today($company)->toDateString();
            [$inputs, $because] = $this->inputs($one, $company, $today[$company->id], $reader);
            // Thousands of them are alike in what is weighed, and the same is worked out once.
            $score = $scores[$company->id.'|'.implode('|', array_map(static fn (string|Said $part): string => $part instanceof Said ? $part->key : $part, $inputs))] ??= $this->desk->work(self::MODEL, $inputs, $company);
            $ranked[] = [new Ranked($one, $score, $because), ! $one->isCritical() ? 2 : ($one->state() !== Signal::PUT_OFF ? 0 : 1), self::placeOf($score->value, $one->severity()), Severity::rank($one->severity()), $one->since() ?? Alert::NO_DAY, $one->key()];
        }

        usort($ranked, static fn (array $one, array $other): int => [$one[1], $one[2], $one[3], $one[4], $one[5]] <=> [$other[1], $other[2], $other[3], $other[4], $other[5]]);

        return array_column($ranked, 0);
    }

    /** One without a score stands where the severity alone would put it, and never before one that is known to be worse. */
    private static function placeOf(?string $score, string $severity): int
    {
        $its = $score === null ? BigDecimal::of(self::OF_SEVERITY[$severity] ?? '25')->dividedBy(2, 4, RoundingMode::HalfUp) : BigDecimal::of($score);

        return -$its->multipliedBy(10000)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    /** @return array{array<string, string|Said>, array<string, Said>} */
    private function inputs(Alert $one, LegalEntity $company, string $today, User $reader): array
    {
        [$severity, $due, $sure, $effort, $count] = [$one->severity(), $one->due(), $one->sure(), $one->effort(), count($one->from())];
        $severe = self::OF_SEVERITY[$severity] ?? '25';
        [$money, $ofSales] = $this->ofMoney($one, $company, $today, $reader);
        $left = $due === null ? null : (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($due), false);
        $isMoney = $money !== null && BigDecimal::of($money)->isGreaterThan($severe);

        return [[
            'effect' => $isMoney ? $money : $severe,
            'days_left' => $left === null ? self::say('priority.no_day') : self::gradeOf(self::OF_DAYS, $left),
            'law' => $one->isLaw() ? '100' : '0',
            'sure' => self::OF_SURE[$sure] ?? self::say('priority.not_said_how_sure'),
            'effort' => self::OF_EFFORT[$effort] ?? self::say('priority.no_effort_told'),
            'together' => (string) [1 => 0, 50, 75, 100][min(4, $count)],
        ], array_filter([
            'effect' => $isMoney ? self::say('priority.why.money', ['share' => $ofSales]) : self::say('priority.why.severity', ['severity' => Said::of('strategy_guard.severity.'.$severity)]),
            'days_left' => match (true) {
                $left === null => null,
                $left < 0 => self::say('priority.why.past', ['day' => $due]),
                $left === 0 => self::say('priority.why.today'),
                default => self::say('priority.why.until', ['day' => $due]),
            },
            'law' => self::say('priority.why.law'),
            'sure' => $sure === null ? null : self::say('priority.why.sure_'.$sure),
            'effort' => $effort === null || ! isset(self::OF_EFFORT[$effort]) ? null : self::say('priority.why.effort_'.['100' => 'small', '60' => 'medium', '25' => 'large'][self::OF_EFFORT[$effort]]),
            'together' => self::say('priority.why.together', ['n' => $count]),
        ])];
    }

    /** @return array{?string, ?string} the grade, and the share of the sales of a month it was read from */
    private function ofMoney(Alert $one, LegalEntity $company, string $today, User $reader): array
    {
        $worth = $one->worth();
        $sales = $worth === null ? null : $this->salesOf($company, $today, $reader);

        if ($sales === null) {
            return [null, null];
        }

        $here = $this->currencies->of($company, $worth, $sales->currency, $today)['amount']->money();

        if ($here === null || $here->currency !== $sales->currency) {
            return [null, null];
        }

        $share = bcdiv(bcmul(ltrim((string) $here->amount, '-'), '100', 6), (string) $sales->amount, 4);

        foreach (self::OF_MONEY as $from => $grade) {
            if (bccomp($share, (string) $from, 4) >= 0) {
                return [$grade, bccomp($share, '1', 4) >= 0 ? bcadd($share, '0.5', 0) : bcadd($share, '0.05', 1)];
            }
        }

        return ['25', bccomp($share, '0.05', 4) < 0 ? '0.1' : bcadd($share, '0.05', 1)];
    }

    /** Of the thirty days before today, and only where this reader may know them. */
    private function salesOf(LegalEntity $company, string $today, User $reader): ?Money
    {
        return ReadOnce::of("the sales of a month of {$company->id} for {$reader->id} before {$today}", function () use ($company, $today, $reader): ?Money {
            $day = CarbonImmutable::parse($today);

            foreach (MetricRegistry::readableBy($reader, self::SALES) as $figure) {
                /** @var Metric $told */
                $told = $this->figures->of((int) $company->id, [$figure], $day->subDays(30)->toDateString(), $day->subDay()->toDateString(), FigureNow::currencyOf($company))[$figure];

                if ($told->money()?->isPositive()) {
                    return $told->money();
                }
            }

            return null;
        });
    }

    /** @param  array<int, string>  $grades  by the number of days from which the next one holds */
    private static function gradeOf(array $grades, int $left): string
    {
        foreach ($grades as $under => $grade) {
            if ($left < $under) {
                return $grade;
            }
        }

        return '25';
    }

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_tower.'.$what, $with);
    }
}
