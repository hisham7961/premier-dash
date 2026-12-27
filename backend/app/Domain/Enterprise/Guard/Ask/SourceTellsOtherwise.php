<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\ConnectSource;
use App\Models\FabricDrift;
use App\Models\LegalEntity;

/** A source uses words nobody described, leaves out what it told, or tells of days that look nothing like the others. Figures that rest on it are in doubt until somebody looked. */
final class SourceTellsOtherwise extends OverACompany
{
    protected const USUAL = ['at_most' => '5'];

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $names = ConnectSource::query()->where('legal_entity_id', $company->id)->where('state', ConnectSource::GIVEN)->pluck('name', 'id');

        if ($names->isEmpty()) {
            return self::cannot('no_accounts');
        }

        return FabricDrift::query()->where('legal_entity_id', $company->id)->where('state', FabricDrift::OPEN)->whereIn('connect_source_id', $names->keys())->orderBy('from_day')->orderBy('id')->get()->groupBy('connect_source_id')
            ->map(function ($its, int $source) use ($names): ?Insight {
                $its = collect($this->stands()->stillToSay($its->all(), static fn (FabricDrift $one): string => 'otherwise:'.$one->id));

                if ($its->isEmpty()) {
                    return null;
                }

                $datasets = $its->pluck('dataset')->unique()->values()->all();
                $named = static fn (string $in): string => implode($in === 'ar' ? '، ' : ', ', array_map(static fn (string $one): string => (string) __('strategy_guard.sources.'.$one, [], $in), $datasets));

                return $this->found('otherwise', ['name' => (string) $names[$source], 'n' => $its->count(), 'day' => $its->first()->from_day->toDateString(), 'datasets' => ['en' => $named('en'), 'ar' => $named('ar')]], Insight::NOTABLE, ['number' => $its->count(), 'from' => $its->first()->from_day->toDateString()], $its->count(),
                    ['/enterprise/integrations/sources/'.$source, []], 'source:'.$source,
                    happened: $its->map(static fn (FabricDrift $one): array => ['id' => 'otherwise:'.$one->id, 'on' => null])->values()->all());
            })->filter()->sortByDesc('weight')->take((int) $this->at('at_most'))->values()->all();
    }
}
