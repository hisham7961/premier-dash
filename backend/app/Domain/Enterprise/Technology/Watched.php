<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;

/** What was seen of the services of one company in some days. Two watchers of one service are told apart: they stand at two places. */
final readonly class Watched
{
    public function __construct(private SubscribedFigures $clock) {}

    /** @return list<WatchedService>|null those that were down longest first; null where nobody watches */
    public function of(LegalEntity $company, DateRange $days): ?array
    {
        return ReadOnce::of("services of company {$company->id} ".$days->key(), function () use ($company, $days): ?array {
            $rows = Told::rows(ToldSources::SERVICE_CHECKS, (int) $company->id, $days);

            if ($rows === null) {
                return null;
            }

            $projects = Projects::of((int) $company->id);
            $whole = max(0, (int) $this->clock->dawn($company, $days->startDate())->diffInSeconds($this->clock->close($company, $days->endDate())));

            return $rows->selectRaw('f.connect_source_id as source, f.service_key, max(f.name) as name, max(f.project_key) as project_key, coalesce(sum(f.watched_seconds), 0) as watched, coalesce(sum(f.down_seconds), 0) as down, sum(f.calls) as calls, sum(f.errors) as errors,
                    round(avg(f.p50_ms)) as middle, max(f.p95_ms) as slow')
                ->groupBy('f.connect_source_id', 'f.service_key')->orderByRaw('down desc, name, f.service_key')->get()
                ->map(static fn (object $one): WatchedService => new WatchedService($one->source.':'.$one->service_key, (int) $one->source, $one->service_key, $one->name ?? $one->service_key, $projects->meant((int) $one->source, $one->project_key), $whole, (int) $one->watched, (int) $one->down,
                    $one->calls === null ? null : (int) $one->calls, $one->errors === null ? null : (int) $one->errors, $one->middle === null ? null : (int) $one->middle, $one->slow === null ? null : (int) $one->slow))->all();
        });
    }
}
