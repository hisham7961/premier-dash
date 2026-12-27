<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Metrics\OfServices;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Support\ReadOnce;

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
}
