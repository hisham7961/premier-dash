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
     * @return array{inputs: array<string, string|Said>, figures: list<string>, needs: list<string>, hidden: bool}
     */
    public function of(string $model, LegalEntity $company, DateRange $days, User $reader): array
    {
        [$inputs, $used, $hidden] = [[], [], false];
        $before = $days->previous();
        $currency = FigureNow::currencyOf($company);

        foreach (self::FIGURES[$model] as $part => $asked) {
            $rule = array_shift($asked);
            $open = MetricRegistry::readableBy($reader, $asked);
            $hidden = $hidden || count($open) < count($asked);
            $inputs[$part] = self::say($open === [] ? 'health.closed' : 'health.not_told');

            foreach ($open as $figure) {
                $now = $this->figures->of((int) $company->id, [$figure], $days->startDate(), $days->endDate(), $currency)[$figure];
                $grade = match ($rule) {
                    self::SHARE => self::within($now->decimal()),
                    self::WHAT_IS_LEFT => $now->decimal() === null ? null : self::within(bcsub('100', $now->decimal(), 4)),
                    self::HELD => self::held($now, $this->figures->of((int) $company->id, [$figure], $before->startDate(), $before->endDate(), $currency)[$figure]),
                };

                if ($grade !== null && ! $now->isRange()) {
                    $inputs[$part] = $grade;
                    $used[$part] = $figure;

                    break;
                }
            }
        }

        if ($model === self::FINANCE || $model === self::MARKETING) {
            [$inputs['in_budget'], $isHidden] = $this->inBudget($company, $reader, $model === self::MARKETING);
            $hidden = $hidden || $isHidden;
        }

        $model === self::TECHNOLOGY && $inputs['sources_read'] = $this->sourcesRead((int) $company->id);

        return [
            'inputs' => array_replace(array_intersect_key(self::WEIGHTS[$model], $inputs), $inputs), 'figures' => array_values($used), 'hidden' => $hidden,
            'needs' => MetricRegistry::permissionsBehind(array_values($used)),
        ];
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
