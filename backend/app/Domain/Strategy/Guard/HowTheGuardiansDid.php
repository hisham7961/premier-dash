<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Contracts\Account;
use App\Domain\Strategy\Contracts\AnswersForItself;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyForecast;
use App\Models\StrategyIncident;
use App\Models\User;

/** How the forecasts of the guardians came out, and what people said of the incidents they raised. */
final readonly class HowTheGuardiansDid implements AnswersForItself
{
    public function __construct(private CompanyFigures $figures) {}

    public function accounts(LegalEntity $company, User $reader): array
    {
        $told = [];

        foreach (StrategyForecast::query()->where('legal_entity_id', $company->id)->distinct()->orderBy('metric')->pluck('metric') as $metric) {
            if (array_any($this->figures->needs($company, [$metric]), static fn (string $one): bool => ! CompanyAuthority::holdsForEntity($reader, $one, (int) $company->id))) {
                continue;
            }

            $did = ForecastBook::reliability((int) $company->id, $metric);
            $told[] = new Account(
                'guard.forecast.'.$metric, Said::of('strategy_guard.account.forecast', ['name' => self::nameOf($metric)]), ['within' => $did['within'], 'outside' => $did['checked'] - $did['within']],
                'strategy_guard.account.forecasts', $did['off_on_average'], $did['off_on_average'] === null ? Said::of('strategy_guard.account.too_few', ['count' => $did['checked']]) : null, GuardPages::ALL.'?entity='.$company->id,
            );
        }

        $verdicts = StrategyIncident::query()->where('legal_entity_id', $company->id)->whereNotNull('verdict')->toBase()->selectRaw('verdict, count(*) as many')->groupBy('verdict')->orderBy('verdict')->pluck('many', 'verdict');
        $told[] = new Account(
            'guard.incidents', Said::of('strategy_guard.account.incidents'), $verdicts->map(static fn (mixed $one): int => (int) $one)->all(), 'strategy_guard.verdicts',
            whyNone: $verdicts->isEmpty() ? Said::of('strategy_guard.account.nobody_judged') : null, link: GuardPages::INCIDENTS.'?entity='.$company->id,
        );

        return $told;
    }

    /** @return array{en: string, ar: string} */
    private static function nameOf(string $metric): array
    {
        return MetricRegistry::has($metric)
            ? ['en' => MetricRegistry::get($metric)->label, 'ar' => MetricRegistry::get($metric)->labelAr] : ['en' => $metric, 'ar' => $metric];
    }
}
