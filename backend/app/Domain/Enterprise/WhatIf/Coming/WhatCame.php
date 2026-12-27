<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Coming;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\Grounds;
use App\Domain\Enterprise\WhatIf\Kept;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Intelligence\WhatIf\Models\CommerceSale;
use App\Domain\Intelligence\WhatIf\Models\MarketingBudget;
use App\Domain\Intelligence\WhatIf\Models\SaasMonth;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Domain\Intelligence\WhatIf\Models\Supposed;
use App\Domain\Strategy\Board\Calibrations;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Contracts\CountsWhatCame;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseForecast;
use App\Models\LegalEntity;
use App\Models\Scopes\LegalScenarioScope;
use App\Models\WhatIfScenario;

/**
 * Says before a period what may come, and after it what came: of the figures that are forecast, and of the scenarios that
 * were kept. Whether a kind misses so often that it is told as less sure is left to a person, in the calibration there is.
 */
final readonly class WhatCame implements CountsWhatCame
{
    /** So many days after the end the last of it is told, as a rule. */
    private const int DAYS_AFTER = 3;

    /** What a record counts itself. Margins and costs beside it are often estimated and told as that. */
    private const array COUNTED = ['spend', 'return', 'price', 'pieces', 'subscribers'];

    /** What came of the last so many counts; what was missed years ago says nothing of a method today. */
    private const int LAST = 26;

    public function __construct(private MayCome $may, private SubscribedFigures $subscribed, private Grounds $grounds, private Calibrations $calibrations, private LegalEntityContext $entities, private InsideOneCompany $inside) {}

    /** The night of one company. */
    public function look(LegalEntity $company): void
    {
        $this->inside->run($company, function () use ($company): void {
            $currency = FigureNow::currencyOf($company);
            $today = BusinessTime::today();
            $figures = AdFigures::within(MetricContext::from(app(CompanyContext::class), DateRange::of($today, $today), $currency), null);
            $told = [];

            foreach (ForecastFigure::all() as $figure) {
                $this->say($company, $figure, $figures);
                $this->fill($company, $figure, $figures) && $told[] = $figure;
            }

            foreach ($told as $figure) {
                $this->calibrations->lookAt((int) $company->id, 'forecast:'.$figure->key, $figure->needs());
            }
        });

        $this->ofScenarios($company);
    }

    /** Only on the first day of a period: later a part of it is known already, and earlier the last one is not over. */
    private function say(LegalEntity $company, ForecastFigure $figure, AdFigures $figures): void
    {
        $coming = $this->may->of($figure, $figures);
        $next = $coming->told->next();

        if ($next === null || substr($next['bucket'], 0, 10) !== BusinessTime::today()->toDateString()) {
            return;
        }

        $starts = BusinessTime::today();
        EnterpriseForecast::query()->insertOrIgnore([[
            'legal_entity_id' => $company->id, 'figure' => $figure->key, 'grain' => $figure->grain, 'currency' => $coming->currency, 'starts_on' => $starts->toDateString(),
            'ends_on' => ($figure->grain === 'week' ? $starts->addDays(6) : $starts->endOfMonth())->toDateString(), 'made_at' => now(), 'method' => $coming->told->method, 'version' => (string) $coming->told->version,
            'value' => (string) $next['value'], 'lower' => $next['lower'] === null ? null : (string) $next['lower'], 'upper' => $next['upper'] === null ? null : (string) $next['upper'], 'simple' => $coming->told->last,
            'created_at' => now(), 'updated_at' => now(),
        ]]);
    }

    /** @return bool whether more is known than before */
    private function fill(LegalEntity $company, ForecastFigure $figure, AdFigures $figures): bool
    {
        $isMore = false;

        foreach (EnterpriseForecast::query()->where('legal_entity_id', $company->id)->where('figure', $figure->key)->whereNull('came')->where('ends_on', '<=', BusinessTime::today()->subDays(self::DAYS_AFTER)->toDateString())->orderBy('id')->limit(12)->get() as $one) {
            $days = DateRange::of($one->starts_on->toDateString(), $one->ends_on->toDateString());
            $of = $one->currency === null ? $figures : $figures->in(trim($one->currency));
            $came = $figure->isFromTheRegistry ? $of->during($days)->totals([$figure->metric])[$figure->metric] : $this->subscribed->figures($company, $days, $of->currency())[$figure->key === 'revenue' ? 'monthly' : 'subscribers'];

            // One that is only partly told is asked again another night.
            if ($came->isAvailable() && ! $came->isEstimated() && $came->decimal() !== null) {
                $one->update(['came' => $came->decimal(), 'came_at' => now()]);
                $isMore = true;
            }
        }

        return $isMore;
    }

    /** Those whose first company it is, each with the rights of who kept it: what they may not see any more is not read for them. */
    private function ofScenarios(LegalEntity $company): void
    {
        $waiting = WhatIfScenario::query()->withoutGlobalScope(LegalScenarioScope::class)->with('user')->whereNotNull('model')->whereNull('came')->whereRaw('(companies ->> 0)::bigint = ?', [$company->id])
            ->whereBetween('ends_on', [BusinessTime::today()->subDays(90)->toDateString(), BusinessTime::today()->subDays(self::DAYS_AFTER)->toDateString()])->orderBy('id')->limit(50)->get();
        $models = [];

        foreach ($waiting as $one) {
            if ($one->user === null || ! $one->user->is_active || ! self::canBeTold($one) || $one->user->firstMissing($one->needs) !== null || array_diff($one->companies, OpenCompanies::of($one->user)) !== []) {
                continue;
            }

            $came = $this->entities->runOverThese($one->user, $one->companies, fn (): ?array => $this->cameOf($one));

            if ($came !== null) {
                WhatIfScenario::query()->withoutGlobalScope(LegalScenarioScope::class)->whereKey($one->id)->update(['came' => json_encode($came, JSON_THROW_ON_ERROR), 'came_at' => now()]);
                $models[$one->model] = array_values(array_unique([...($models[$one->model] ?? []), ...$one->needs]));
            }
        }

        foreach ($models as $model => $needs) {
            $this->calibrations->lookAt((int) $company->id, 'whatif:'.$model, $needs);
        }
    }

    /** Whether records can tell afterwards what the days of a scenario brought. What only advertising brought, beside all that was sold, no shop writes down. */
    public static function canBeTold(WhatIfScenario $one): bool
    {
        return match ($one->model) {
            MarketingBudget::KEY => array_all($one->assumed['middle']['parts'], static fn (array $part): bool => ($part['values']['top']['value'] ?? null) === null) && array_all($one->ground['parts'], static fn (array $part): bool => ! ($part['is_learned'] ?? false)),
            CommerceSale::KEY => true,
            SaasMonth::KEY => $one->starts_on->day === 1 && $one->ends_on->toDateString() === $one->starts_on->endOfMonth()->toDateString(),
            default => false,
        };
    }

    /** @return array<string, mixed>|null the lines of its model over what the facts tell of its own days */
    private function cameOf(WhatIfScenario $one): ?array
    {
        $tells = $this->grounds->find($one->model);
        $model = ScenarioModels::find($one->model);

        if ($tells === null || $model === null || $model->version() !== $one->model_version) {
            return null;
        }

        $ground = $tells->of(new Asked($one->user, $one->companies, DateRange::of($one->starts_on->toDateString(), $one->ends_on->toDateString()), trim($one->currency), ['came' => 'yes', ...array_filter((array) ($one->definition['of'] ?? []))]));

        foreach ([$ground->whole, ...array_column($ground->parts, 'values')] as $of) {
            foreach (array_intersect_key($of, array_flip(self::COUNTED)) as $value) {
                // Days a shop told only a part of would look like days that sold less.
                if ($value->state !== Present::READ) {
                    return null;
                }
            }
        }

        $told = $ground->supposed();
        $in = Supposed::fromKept($one->assumed['middle']);

        foreach ($in->whole as $lever => $value) {
            // What was sold at which price holds the reduction and what it did to the demand already.
            $came = in_array($lever, ['reduction', 'demand'], true) ? '0' : ($told->whole[$lever]['value'] ?? null);
            $in = $came === null || in_array($lever, ['weeks', 'months'], true) ? $in : $in->with($lever, $came, by: Supposed::READ);
        }

        foreach ([...$in->parts, ...$told->parts] as $key => $part) {
            foreach ($told->parts[$key]['values'] ?? ['spend' => ['value' => '0'], 'subscribers' => ['value' => '0']] as $lever => $value) {
                $in = $in->with($lever, $value['value'], (string) $key, Supposed::READ);
            }
        }

        $out = Kept::outcome($model->run($in));

        return $out['lines'][$model->lines()[0]->key]['value'] === null ? null : ['lines' => $out['lines'], 'on' => BusinessTime::today()->toDateString()];
    }

    /** Whether what came lies between the careful and the hopeful case. */
    public static function isInside(WhatIfScenario $one, string $line): string
    {
        [$careful, $hopeful, $came] = [$one->result['cases']['careful']['lines'][$line]['value'], $one->result['cases']['hopeful']['lines'][$line]['value'], $one->came['lines'][$line]['value'] ?? null];

        if ($careful === null || $hopeful === null || $came === null) {
            return 'not_known';
        }

        [$least, $most] = bccomp($careful, $hopeful, 6) > 0 ? [$hopeful, $careful] : [$careful, $hopeful];

        return match (true) {
            bccomp($came, $least, 6) < 0 => 'below', bccomp($came, $most, 6) > 0 => 'above', default => 'yes'
        };
    }

    public function of(int $company, string $kind): array
    {
        [$what, $key] = explode(':', $kind, 2);
        $found = ['inside' => [], 'outside' => []];

        if ($what === 'forecast') {
            foreach (EnterpriseForecast::query()->where('legal_entity_id', $company)->where('figure', $key)->whereNotNull('came')->orderByDesc('starts_on')->limit(self::LAST)->get() as $one) {
                $one->wasInside() === null || $found[$one->wasInside() ? 'inside' : 'outside'][] = (int) $one->id;
            }

            return $found;
        }

        $line = ScenarioModels::find($key)?->lines()[0]->key;
        $these = WhatIfScenario::query()->withoutGlobalScope(LegalScenarioScope::class)->where('model', $key)->whereNotNull('came')->whereRaw('(companies ->> 0)::bigint = ?', [$company])->orderByDesc('ends_on')->limit(self::LAST)->get();

        foreach ($line === null ? [] : $these as $one) {
            $is = self::isInside($one, $line);
            $is === 'not_known' || $found[$is === 'yes' ? 'inside' : 'outside'][] = (int) $one->id;
        }

        return $found;
    }

    public function called(string $kind): Said
    {
        [$what, $key] = explode(':', $kind, 2);

        return $what === 'forecast' ? Page::word('coming.kind', ['what' => Page::word('coming.figures.'.$key)]) : Page::word('questions.'.$key);
    }
}
