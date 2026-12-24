<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Insights\Watch\HowItTurnedOut;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\WhenItWasRead;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyForecast;
use App\Models\StrategyGuardian;
use Carbon\CarbonImmutable;

/**
 * Every forecast the guardians rest on, kept as it was said and checked when its days are over.
 *
 * A forecast that is worked out afresh each morning is never wrong. The first one said of a span is the one
 * that is kept.
 */
final readonly class ForecastBook
{
    /** The figure each guardian looks ahead with. */
    public const OF = [Guardians::REVENUE => 'revenue', Guardians::PROFIT => 'operating_expenses', Guardians::CASH => 'collections'];

    /** The next month, and the next three. */
    private const MONTHS = [1, 3];

    /** A reading of the last day comes after it, and an invoice is often written later still. */
    private const CHECKED_AFTER_DAYS = 3;

    private const GIVEN_UP_AFTER_DAYS = 60;

    public function __construct(private HowItTurnedOut $outcome, private CompanyFigures $figures, private WhenItWasRead $reading) {}

    /** Inside the books it is about. */
    public function make(StrategyGuardian $guardian, string $metric, MetricContext $context, ?CarbonImmutable $asOf): int
    {
        $made = 0;

        foreach (self::MONTHS as $months) {
            $told = $this->outcome->forecast($metric, $months, $context);

            if ($told === null || StrategyForecast::query()->whateverItNeeds()->where('legal_entity_id', $guardian->legal_entity_id)
                ->where('metric', $metric)->whereDate('days_from', $told['days_from'])->whereDate('days_to', $told['days_to'])->exists()) {
                continue;
            }

            StrategyForecast::query()->create([
                ...$told, 'legal_entity_id' => $guardian->legal_entity_id, 'guardian_id' => $guardian->id,
                'needs' => array_values(array_unique([Permissions::STRATEGY_VIEW_FINANCE, ...MetricRegistry::permissionsBehind([$metric])])),
            ]);
            $made++;
        }

        return $made;
    }

    /** Lays what came in beside what was said, for every span that is over. */
    public function check(Knowledge $who, CarbonImmutable $today): int
    {
        $checked = 0;
        $due = StrategyForecast::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyForecast::WAITING)
            ->where('days_to', '<=', $today->subDays(self::CHECKED_AFTER_DAYS)->toDateString())->orderBy('days_to')->get();

        foreach ($due as $one) {
            $days = DateRange::of($one->days_from, $one->days_to);
            $waits = $this->reading->waitsFor($who, $one->metric, $days);
            $actual = $waits === null ? $this->figures->metric($who->company, $one->metric, $days)->metric : Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
            $isKnown = $actual->isAvailable();

            if (! $isKnown && $one->days_to->addDays(self::GIVEN_UP_AFTER_DAYS)->greaterThan($today)) {
                $one->forceFill(['waits' => $waits?->toKept()])->save();

                continue;
            }

            $off = $isKnown ? $this->outcome->off(Metric::fromKept($one->expected), $actual, self::metric($one->low), self::metric($one->high)) : ['off' => null, 'within' => null];
            $one->forceFill([
                'state' => $isKnown ? StrategyForecast::CHECKED : StrategyForecast::UNKNOWN, 'actual' => $actual->toKept(),
                'off_percent' => $off['off'], 'was_within' => $off['within'], 'checked_at' => now(), 'waits' => null,
            ])->save();
            $checked++;
        }

        return $checked;
    }

    /**
     * How well the forecasts of one figure did, out of those that were checked. Under three it says nothing.
     *
     * @return array{checked: int, off_on_average: string|null, within: int}
     */
    public static function reliability(int $company, string $metric): array
    {
        $checked = StrategyForecast::query()->where('legal_entity_id', $company)->where('metric', $metric)->where('state', StrategyForecast::CHECKED)
            ->whereNotNull('off_percent')->orderByDesc('days_to')->limit(24)->get(['off_percent', 'was_within']);
        $sum = $checked->reduce(static fn (string $sum, StrategyForecast $one): string => bcadd($sum, (string) $one->off_percent, 4), '0');

        return [
            'checked' => $checked->count(), 'within' => $checked->where('was_within', true)->count(),
            'off_on_average' => $checked->count() < 3 ? null : bcdiv($sum, (string) $checked->count(), 1),
        ];
    }

    /** @param  array<string, mixed>|null  $kept */
    private static function metric(?array $kept): ?Metric
    {
        return $kept === null ? null : Metric::fromKept($kept);
    }
}
