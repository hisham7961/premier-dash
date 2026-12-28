<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Metrics\OfServices;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** How services and apps of one company were used. Two measures are never added, and nothing told is not nought. */
final class Used
{
    /** @return list<UsedOf>|null null where nobody counts */
    public static function of(int $company, DateRange $days): ?array
    {
        return ReadOnce::of("use of company {$company} ".$days->key(), static function () use ($company, $days): ?array {
            $rows = Told::rows(ToldSources::USAGE_DAYS, $company, $days);

            if ($rows === null) {
                return null;
            }

            $projects = Projects::of($company);
            $anew = "f.measure in ('".implode("','", OfServices::COUNTED_ANEW)."') or f.measure like 'feature:%'";

            return $rows->selectRaw("f.connect_source_id as source, f.project_key, f.plan_key, f.platform, f.measure, case when bool_or({$anew}) then sum(f.value) else (array_agg(f.value order by f.on_day desc, f.country is null desc, f.value desc))[1] end as value,
                    max(case when f.limit > 0 then f.value * 100 / f.limit end) as of_limit, max(f.on_day)::text as last_day")
                ->groupBy('f.connect_source_id', 'f.project_key', 'f.plan_key', 'f.platform', 'f.measure')->orderBy('f.measure')->orderBy('f.connect_source_id')->orderBy('f.project_key')->orderBy('f.platform')->get()
                ->map(static fn (object $one): UsedOf => new UsedOf((int) $one->source, $projects->meant((int) $one->source, $one->project_key), $one->plan_key, $one->platform, $one->measure, (string) $one->value, $one->of_limit === null ? null : (string) $one->of_limit, $one->last_day))->all();
        });
    }

    /**
     * How often each feature was used on those days of two spans on which its source told of both: a day it was silent on is
     * no day without use. The first day of one is held against the first of the other, and so on.
     *
     * @return array<string, array{now: string, before: string, days: int, of: int}> by {@see UsedOf::which()}; `of` are the days there are in the later span
     */
    public static function onDaysToldInBoth(int $company, DateRange $days, DateRange $before): array
    {
        return ReadOnce::of("use of company {$company} in both ".$days->key().' '.$before->key(), static function () use ($company, $days, $before): array {
            $projects = Projects::of($company);
            [$told, $used] = [[], []];

            foreach (['now' => $days, 'before' => $before] as $when => $span) {
                $nth = 'f.on_day - '.DB::escape($span->startDate()).'::date';
                $rows = Told::rows(ToldSources::USAGE_DAYS, $company, $span)?->selectRaw("f.connect_source_id as source, f.project_key, f.platform, {$nth} as nth, f.plan_key, f.measure, sum(f.value) filter (where f.measure like 'feature:%') as value")
                    ->groupByRaw('1, 2, 3, 4, 5, 6')->orderByRaw('1, 2, 3, 4, 5, 6')->get() ?? [];

                foreach ($rows as $one) {
                    // Whatever it told of a project on a day shows that it told of that day.
                    $told[$one->source.'|'.$one->project_key.'|'.$one->platform][$when][(int) $one->nth] = true;
                    $one->value === null || $used[$one->source.'|'.$one->project_key.'|'.$one->platform][implode('|', [$one->source, $projects->meant((int) $one->source, $one->project_key), $one->platform, $one->plan_key, $one->measure])][$when][(int) $one->nth] = (string) $one->value;
                }
            }

            $found = [];

            foreach ($used as $where => $features) {
                $both = array_intersect_key($told[$where]['now'] ?? [], $told[$where]['before'] ?? []);

                foreach ($features as $which => $its) {
                    $sum = static fn (string $when): string => array_reduce(array_intersect_key($its[$when] ?? [], $both), static fn (string $all, string $one): string => bcadd($all, $one, 6), '0');
                    $found[$which] = ['now' => $sum('now'), 'before' => $sum('before'), 'days' => count($both), 'of' => (int) CarbonImmutable::parse($days->startDate())->diffInDays(CarbonImmutable::parse($days->endDate())) + 1];
                }
            }

            return $found;
        });
    }
}
