<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Enterprise\Connecting\ConnectedSystem;
use App\Domain\Enterprise\Planning\Limits;
use App\Domain\Enterprise\Planning\PlanReading;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The dimensions that had no score of their own: money, advertising, selling and the machines. Each part is one figure
 * of the registry or one count that a page of its area shows, put on a scale by one of three rules that are told beside
 * it: a share is what it is, a share of what went wrong is what is left of a hundred, and an amount is held against the
 * same number of days before, where as much as before or more is a hundred. Nobody says here what would be good.
 */
final readonly class HealthParts
{
    public const FINANCE = 'tower.finance';

    public const MARKETING = 'tower.marketing';

    public const COMMERCE = 'tower.commerce';

    public const TECHNOLOGY = 'tower.technology';

    private const LEAST = '40';

    private const WEIGHTS = [
        self::FINANCE => ['collected' => '3', 'profit_held' => '3', 'in_budget' => '2', 'received_held' => '1'],
        self::MARKETING => ['efficiency_held' => '3', 'new_customers_held' => '2', 'in_budget' => '1'],
        self::COMMERCE => ['sales_held' => '3', 'not_cancelled' => '2', 'not_returned' => '2', 'paid' => '1'],
        self::TECHNOLOGY => ['up' => '3', 'without_errors' => '2', 'sources_read' => '2'],
    ];

    private const SHARE = 'share';

    private const WHAT_IS_LEFT = 'left';

    private const HELD = 'held';

    /** The figures a part is read from, the first that is told, and by which rule. */
    private const FIGURES = [
        self::FINANCE => ['collected' => [self::SHARE, 'collection_rate'], 'profit_held' => [self::HELD, 'gross_profit'], 'received_held' => [self::HELD, 'received', 'collections']],
        self::MARKETING => ['efficiency_held' => [self::HELD, 'marketing_efficiency'], 'new_customers_held' => [self::HELD, 'store_new_customers']],
        self::COMMERCE => ['sales_held' => [self::HELD, 'store_sales_kept', 'store_sales', 'revenue'], 'not_cancelled' => [self::WHAT_IS_LEFT, 'store_cancel_rate'], 'not_returned' => [self::WHAT_IS_LEFT, 'store_return_rate', 'return_rate'], 'paid' => [self::WHAT_IS_LEFT, 'payment_failure_rate']],
        self::TECHNOLOGY => ['up' => [self::SHARE, 'service_uptime'], 'without_errors' => [self::WHAT_IS_LEFT, 'service_error_rate']],
    ];

    public function __construct(private FigureNow $figures, private PlanReading $plans, private SystemsNow $systems, private EntityClock $clock) {}

    /** @return list<ScoreModel> */
    public static function models(): array
    {
        return array_map(static fn (string $one): ScoreModel => new ScoreModel($one, self::WEIGHTS[$one], self::LEAST, 'enterprise_tower.health.parts.'.substr($one, strlen('tower.')), 'enterprise_tower.health.names.'.substr($one, strlen('tower.'))), array_keys(self::WEIGHTS));
    }

    /**
     * @return array{inputs: array<string, string|Said>, doubts: array<string, Said>, figures: list<string>, needs: list<string>, hidden: bool}
     */
    public function of(string $model, LegalEntity $company, DateRange $days, User $reader): array
    {
        [$inputs, $used, $doubts, $hidden] = [[], [], [], false];
        // A day that is still running is no whole day, and is not held against one.
        $yesterday = $this->clock->today($company)->subDay()->toDateString();
        $days = $days->endDate() > $yesterday && $days->startDate() <= $yesterday ? DateRange::of($days->startDate(), $yesterday, $days->preset) : $days;
        $currency = FigureNow::currencyOf($company);

        foreach (self::FIGURES[$model] as $part => $asked) {
            $rule = array_shift($asked);
            $open = MetricRegistry::readableBy($reader, $asked);
            $hidden = $hidden || count($open) < count($asked);
            $inputs[$part] = self::say($open === [] ? 'health.closed' : 'health.not_told');

            foreach ($open as $figure) {
                [$grade, $doubt] = $this->grade($rule, $figure, (int) $company->id, $days, $currency);

                if ($grade !== null) {
                    [$inputs[$part], $used[$part], $doubts[$part]] = [$grade, $figure, $doubt];

                    break;
                }

                $inputs[$part] = $doubt ?? $inputs[$part];
            }
        }

        if ($model === self::FINANCE || $model === self::MARKETING) {
            [$inputs['in_budget'], $isHidden] = $this->inBudget($company, $reader, $model === self::MARKETING);
            $hidden = $hidden || $isHidden;
        }

        $model === self::TECHNOLOGY && $inputs['sources_read'] = $this->sourcesRead((int) $company->id);

        return [
            'inputs' => array_replace(array_intersect_key(self::WEIGHTS[$model], $inputs), $inputs), 'doubts' => array_filter($doubts), 'figures' => array_values($used), 'hidden' => $hidden,
            'needs' => MetricRegistry::permissionsBehind(array_values($used)),
        ];
    }

    /**
     * The grade of one figure over the days it is known for, and what has to be said beside it, or why there is none. Where
     * it was not read for all of them, only days that are known on both sides are held against each other, and where those
     * are fewer than half there is no grade: sales nobody read are not sales that fell.
     *
     * @return array{?string, ?Said}
     */
    private function grade(string $rule, string $figure, int $company, DateRange $days, string $currency): array
    {
        $ask = fn (DateRange $over): Metric => $this->figures->of($company, [$figure], $over->startDate(), $over->endDate(), $currency)[$figure];
        $before = $rule === self::HELD ? $days->previous() : null;
        [$now, $then, $all] = [$ask($days), $before === null ? null : $ask($before), $days->days()];
        [$first, $last] = self::knownOf($now, $days);
        [$first, $last] = $then === null ? [$first, $last] : [max($first, self::knownOf($then, $before)[0]), min($last, self::knownOf($then, $before)[1])];
        $known = max(0, $last - $first + 1);
        $doubt = null;

        if ($known < $all) {
            $doubt = Said::of('enterprise_tower.health.'.($known * 2 < $all ? 'days_missing' : 'fewer_days'), ['known' => $known, 'all' => $all]);

            if ($known * 2 < $all) {
                return [null, $doubt];
            }

            [$now, $then] = [$ask(self::some($days, $first, $last)), $before === null ? null : $ask(self::some($before, $first, $last))];
        }

        $grade = $now->isRange() || $then?->isRange() ? null : match ($rule) {
            self::SHARE => self::within($now->decimal()),
            self::WHAT_IS_LEFT => $now->decimal() === null ? null : self::within(bcsub('100', $now->decimal(), 4)),
            self::HELD => self::held($now, $then),
        };

        return [$grade, match (true) {
            $grade === null => null,
            $doubt === null && ($now->isEstimated() || $then?->isEstimated()) => self::say('health.estimated'),
            default => $doubt,
        }];
    }

    /** What has to be said beside a figure that is no more than an estimate, or is not known for all of these days. */
    public static function doubtOf(Metric $figure, DateRange $days): ?Said
    {
        [$first, $last] = self::knownOf($figure, $days);
        $known = max(0, $last - $first + 1);

        return match (true) {
            ! $figure->isAvailable() => null,
            $known < $days->days() => Said::of('enterprise_tower.health.fewer_days', ['known' => $known, 'all' => $days->days()]),
            $figure->isEstimated() => self::say('health.estimated'),
            default => null,
        };
    }

    /** From which of these days to which a figure is known, counted from nought. @return array{int, int} */
    private static function knownOf(Metric $figure, DateRange $days): array
    {
        $at = static fn (?string $day, int $else): int => $day === null ? $else : (int) CarbonImmutable::parse($days->startDate())->diffInDays(CarbonImmutable::parse($day), false);

        return [max(0, $at($figure->meta['known_from'] ?? null, 0)), min($days->days() - 1, $at($figure->meta['known_to'] ?? null, $days->days() - 1))];
    }

    private static function some(DateRange $days, int $first, int $last): DateRange
    {
        $start = CarbonImmutable::parse($days->startDate());

        return DateRange::of($start->addDays($first)->toDateString(), min($start->addDays($last)->toDateString(), $days->endDate()));
    }

    /** What an amount is beside the days before: as much or more is a hundred, and out of nothing no share can be told. */
    private static function held(Metric $now, Metric $before): ?string
    {
        [$is, $was] = [$now->decimal(), $before->decimal()];

        if ($is === null || $was === null || bccomp($was, '0', 4) <= 0 || $now->money()?->currency !== $before->money()?->currency) {
            return null;
        }

        return self::within(bcdiv(bcmul($is, '100', 6), $was, 4));
    }

    private static function within(?string $grade): ?string
    {
        return match (true) {
            $grade === null => null,
            bccomp($grade, '0', 4) < 0 => '0',
            bccomp($grade, '100', 4) > 0 => '100',
            default => $grade,
        };
    }

    /** Of the budgets somebody approved for these days, the share of which no limit is passed. @return array{string|Said, bool} */
    private function inBudget(LegalEntity $company, User $reader, bool $isOfAds): array
    {
        $today = $this->clock->today($company)->toDateString();
        ['lines' => $lines, 'hidden' => $hidden] = $this->plans->of([(int) $company->id => $company], $today, $today, $reader->hasPermission(...),
            isWanted: static fn (mixed $one): bool => $one->isApproved() && ! $one->isBeside && $one->direction() === BudgetMeasure::DIRECTION_SPEND && (! $isOfAds || $one->subject->measure === 'ad_spend'));

        return $lines === [] ? [self::say($hidden > 0 ? 'health.closed' : 'health.no_budget'), $hidden > 0]
            : [bcdiv((string) (100 * count(array_filter($lines, static fn (mixed $one): bool => Limits::of($one) === null))), (string) count($lines), 4), $hidden > 0];
    }

    private function sourcesRead(int $company): string|Said
    {
        $asked = array_filter($this->systems->of([$company]), static fn (ConnectedSystem $one): bool => ! in_array($one->state, [ConnectedSystem::ENDED, ConnectedSystem::NOT_HERE, ConnectedSystem::BY_FILE], true));

        return $asked === [] ? self::say('health.nothing_connected') : bcdiv((string) (100 * count(array_filter($asked, static fn (ConnectedSystem $one): bool => $one->isWell()))), (string) count($asked), 4);
    }

    private static function say(string $what): Said
    {
        return Said::of('enterprise_tower.'.$what);
    }
}
