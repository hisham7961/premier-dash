<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Intelligence\Technology\PlannedItem;
use App\Domain\Intelligence\Technology\ProjectProgress;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseProjectPlan;
use App\Models\EnterpriseProjectPlanItem;
use App\Models\FabricWorkItem;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What was worked on the software of one company: counts, states and days. No code, no words of a change and nobody's name
 * is ever read, and how much was done says nothing about how far a project is.
 */
final readonly class SoftwareWork
{
    public function __construct(private SubscribedFigures $clock) {}

    /**
     * What happened in each project in some days, and what is open now.
     *
     * @return array<int, array{opened: int, closed: int, merged: int, passed: int, failed: int, released: int, open_issues: int, open_changes: int, last_release: ?string, last_seen: ?string}> by project, 0 for what names none that is known
     */
    public function done(LegalEntity $company, DateRange $days): array
    {
        return ReadOnce::of("work of company {$company->id} ".$days->key(), function () use ($company, $days): array {
            [$from, $to] = [$this->clock->dawn($company, $days->startDate())->toIso8601String(), $this->clock->close($company, $days->endDate())->toIso8601String()];
            $in = static fn (string $what, string $column): string => "count(*) filter (where {$what} and {$column} >= ? and {$column} < ?)";
            $rows = Read::of('work_items', [(int) $company->id])->toBase()->select([])->selectRaw(implode(', ', ['connect_source_id as source', 'project_key',
                $in("kind = 'issue'", 'made_at').' as opened', $in("kind = 'issue' and state in ('closed', 'cancelled')", 'closed_at').' as closed', $in("kind = 'change'", 'merged_at').' as merged',
                $in("kind = 'run' and state = 'passed'", 'made_at').' as passed', $in("kind = 'run' and state = 'failed'", 'made_at').' as failed', $in("kind = 'release' and state = 'published' and is_prerelease is not true", 'made_at').' as released',
                "count(*) filter (where kind = 'issue' and state = 'open') as open_issues", "count(*) filter (where kind = 'change' and state = 'open') as open_changes",
                "max(made_at) filter (where kind = 'release' and state = 'published' and is_prerelease is not true) as last_release", 'max(greatest(made_at, merged_at, closed_at)) as last_seen',
            ]), array_merge(...array_fill(0, 6, [$from, $to])))->groupBy('connect_source_id', 'project_key')->get();
            $projects = Projects::of((int) $company->id);
            $found = [];

            foreach ($rows as $row) {
                $project = $projects->meant((int) $row->source, $row->project_key) ?? 0;

                foreach (['opened', 'closed', 'merged', 'passed', 'failed', 'released', 'open_issues', 'open_changes'] as $one) {
                    $found[$project][$one] = ($found[$project][$one] ?? 0) + (int) $row->{$one};
                }

                foreach (['last_release', 'last_seen'] as $one) {
                    $found[$project][$one] = max($found[$project][$one] ?? null, $row->{$one} === null ? null : CarbonImmutable::parse($row->{$one})->utc()->toIso8601String());
                }
            }

            return $found;
        });
    }

    /**
     * How far each project with a plan is. What is not read is not told: it is never taken for undone.
     *
     * @param  array<int, EnterpriseProjectPlan>  $plans  by project, with their items
     * @return array<int, ProjectProgress>
     */
    public function progress(LegalEntity $company, array $plans): array
    {
        $calls = Projects::of((int) $company->id)->calls();

        return array_map(function (EnterpriseProjectPlan $plan) use ($company, $calls): ProjectProgress {
            $its = $calls[$plan->fabric_entity_id] ?? [];
            $work = $this->shown((int) $company->id, $its, $plan->items->pluck('shown_by')->flatten()->all());

            return ProjectProgress::of($plan->items->map(static fn (EnterpriseProjectPlanItem $one): PlannedItem => self::item($one, $work))->values()->all());
        }, $plans);
    }

    /**
     * What the project's own sources tell of what its plan names.
     *
     * @param  list<array{source: int, key: ?string}>  $calls
     * @param  list<string>  $named
     * @return array{is_read: bool, tells_runs: bool, change: Collection<string, FabricWorkItem>, run: Collection<string, FabricWorkItem>, release: Collection<string, FabricWorkItem>, runs_of: Collection<string, FabricWorkItem>, releases: Collection<int, FabricWorkItem>, features: list<string>}
     */
    private function shown(int $company, array $calls, array $named): array
    {
        $none = new Collection;
        $of = static fn (string $kind): array => array_values(array_map(static fn (string $one): string => substr($one, strlen($kind) + 1), array_filter($named, static fn (string $one): bool => str_starts_with($one, $kind.':'))));
        $its = static fn (string $dataset) => Read::of($dataset, [$company])->where(static function ($any) use ($calls): void {
            foreach ($calls as $call) {
                $any->orWhere(static fn ($one) => $one->where('connect_source_id', $call['source'])->when($call['key'] !== null, static fn ($its) => $its->where('project_key', $call['key'])));
            }
        });

        if ($calls === [] || ! $its('work_items')->exists()) {
            return ['is_read' => false, 'tells_runs' => false, 'change' => $none, 'run' => $none, 'release' => $none, 'runs_of' => $none, 'releases' => $none, 'features' => $this->used($its, $calls, $of('feature'))];
        }

        $find = static fn (string $kind, string $by): Collection => $of($kind) === [] ? new Collection : $its('work_items')->where('kind', $kind)->whereIn($by, $of($kind))->orderBy('made_at')->get()->keyBy($by);
        $changes = $find('change', 'number');
        $runs = $changes->isEmpty() ? $none : $its('work_items')->where('kind', 'run')->whereIn('parent_key', $changes->pluck('key'))->orderBy('made_at')->orderBy('id')->get()->keyBy('parent_key');

        return [
            'is_read' => true, 'tells_runs' => $runs->isNotEmpty() || $its('work_items')->where('kind', 'run')->whereNotNull('parent_key')->exists(), 'change' => $changes, 'run' => $find('run', 'number'), 'release' => $find('release', 'version'), 'runs_of' => $runs,
            'releases' => $its('work_items')->where('kind', 'release')->where('state', 'published')->whereRaw('is_prerelease is not true')->orderBy('made_at')->get(), 'features' => $this->used($its, $calls, $of('feature')),
        ];
    }

    /**
     * @param  list<array{source: int, key: ?string}>  $calls
     * @param  list<string>  $features
     * @return list<string> those somebody used since they are counted
     */
    private function used(callable $its, array $calls, array $features): array
    {
        return $calls === [] || $features === [] ? [] : $its('usage_days')->whereIn('measure', array_map(static fn (string $one): string => 'feature:'.$one, $features))->where('value', '>', 0)->distinct()->toBase()->pluck('measure')
            ->map(static fn (string $one): string => substr($one, 8))->all();
    }

    /** @param  array<string, mixed>  $work  of `shown()` */
    private static function item(EnterpriseProjectPlanItem $item, array $work): PlannedItem
    {
        $named = ['change' => [], 'run' => [], 'release' => [], 'feature' => []];

        foreach ($item->shown_by as $one) {
            [$kind, $what] = explode(':', $one, 2);
            $named[$kind][] = $what;
        }

        $steps = array_fill_keys(PlannedItem::STEPS, null);
        $inferred = [];
        $changes = array_map(static fn (string $one): ?FabricWorkItem => $work['change'][$one] ?? null, $named['change']);

        if ($changes !== [] && $work['is_read']) {
            $steps['committed'] = array_all($changes, static fn (?FabricWorkItem $one): bool => $one !== null && ! ($one->state !== 'merged' && in_array($one->state, ['closed', 'cancelled'], true)));
            $steps['merged'] = array_all($changes, static fn (?FabricWorkItem $one): bool => $one?->state === 'merged');
            $runs = array_map(static fn (?FabricWorkItem $one): ?string => $one === null ? null : ($work['runs_of'][$one->key] ?? null)?->state, $changes);
            // Where no run says what it was for, whether a change was tested is not told. The last run of each has the word.
            $steps['tested'] = $work['tells_runs'] ? array_all($runs, static fn (?string $one): bool => $one === 'passed') : null;
        }

        if ($named['run'] !== [] && $work['is_read']) {
            $steps['tested'] = array_all($named['run'], static fn (string $one): bool => ($work['run'][$one] ?? null)?->state === 'passed');
        }

        if ($named['release'] !== [] && $work['is_read']) {
            $steps['released'] = array_all($named['release'], static fn (string $one): bool => ($its = $work['release'][$one] ?? null) !== null && $its->state === 'published' && $its->is_prerelease !== true);
        } elseif ($steps['merged'] !== null) {
            // A release that came after everything was merged most likely carries it. Nobody says so.
            $merged = $steps['merged'] ? max(array_map(static fn (?FabricWorkItem $one) => $one?->merged_at ?? $one?->closed_at, $changes)) : null;
            $steps['released'] = $merged !== null && $work['releases']->contains(static fn (FabricWorkItem $one): bool => $one->made_at >= $merged);
            $steps['released'] && $inferred[] = 'released';
        }

        if ($item->seen_at !== null) {
            $steps['seen'] = true;
        } elseif ($named['feature'] !== []) {
            $steps['seen'] = array_all($named['feature'], static fn (string $one): bool => in_array($one, $work['features'], true)) ? true : null;
        } else {
            // Nobody has said that they saw it, and that is asked of a person and not of a source.
            $steps['seen'] = false;
        }

        return new PlannedItem($item->code, $item->title, $item->weight, $item->needs, $steps, $inferred);
    }
}
