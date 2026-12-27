<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Intelligence\Technology\PlannedItem;
use App\Domain\Intelligence\Technology\ProjectProgress;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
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
    /** So many days without a newer word, and what is not found may be there by now. */
    private const int FRESH_DAYS = 3;

    public function __construct(private SubscribedFigures $clock, private SaysHowFarItIsRead $read) {}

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
     * @param  array<int, EnterpriseProjectPlan>  $plans  by whatever they are asked for under, with their items
     * @return array<int, ProjectProgress>
     */
    public function progress(LegalEntity $company, array $plans): array
    {
        $projects = Projects::of((int) $company->id);
        $calls = $projects->calls();

        return array_map(function (EnterpriseProjectPlan $plan) use ($company, $projects, $calls): ProjectProgress {
            $its = $calls[$projects->now((int) $plan->fabric_entity_id)] ?? [];
            $work = $this->shown((int) $company->id, $its, $plan->items->pluck('shown_by')->flatten()->all()) + ['read_since' => $this->readSince((int) $company->id)];

            return ProjectProgress::of($plan->items->map(static fn (EnterpriseProjectPlanItem $one): PlannedItem => self::item($one, $work))->values()->all());
        }, $plans);
    }

    /**
     * What the project's own sources tell of what its plan names. A number belongs to one repository and that of a run to one
     * workflow, so there may be several under one number.
     *
     * @param  list<array{source: int, key: ?string}>  $calls
     * @param  list<string>  $named
     * @return array{change: array<string, list<FabricWorkItem>>, run: array<string, list<FabricWorkItem>>, release: array<string, list<FabricWorkItem>>, runs_of: array<string, array<string, FabricWorkItem>>, releases: Collection<int, FabricWorkItem>, features: list<string>}
     */
    private function shown(int $company, array $calls, array $named): array
    {
        $of = static fn (string $kind): array => array_values(array_map(static fn (string $one): string => substr($one, strlen($kind) + 1), array_filter($named, static fn (string $one): bool => str_starts_with($one, $kind.':'))));
        $its = static fn (string $dataset) => Read::of($dataset, [$company])->where(static function ($any) use ($calls): void {
            foreach ($calls as $call) {
                $any->orWhere(static fn ($one) => $one->where('connect_source_id', $call['source'])->when($call['key'] !== null, static fn ($its) => $its->where('project_key', $call['key'])));
            }
        });
        $find = static fn (string $kind, string $by): array => $calls === [] || $of($kind) === [] ? [] : $its('work_items')->where('kind', $kind)->whereIn($by, $of($kind))->orderBy('made_at')->orderBy('id')->get()->groupBy($by)->map(static fn (Collection $same): array => $same->all())->all();
        $changes = $find('change', 'number');
        $runs = [];

        // The last run of each workflow has the word, and only for a change of its own repository.
        foreach ($changes === [] ? [] : $its('work_items')->where('kind', 'run')->whereIn('parent_key', array_map(static fn (FabricWorkItem $one): string => $one->key, array_merge(...array_values($changes))))->orderBy('made_at')->orderBy('id')->get() as $one) {
            $runs[$one->connect_source_id.'|'.$one->parent_key][(string) $one->title] = $one;
        }

        return [
            'change' => $changes, 'run' => $find('run', 'number'), 'release' => $find('release', 'version'), 'runs_of' => $runs,
            'releases' => $changes === [] ? new Collection : $its('work_items')->where('kind', 'release')->where('state', 'published')->whereRaw('is_prerelease is not true')->orderBy('made_at')->get(), 'features' => $this->used($its, $calls, $of('feature')),
        ];
    }

    /**
     * From which day on everything a source did was read: only what lies behind it and is not found is not there.
     *
     * @return array<int, string> by source, without those that were not asked lately
     */
    private function readSince(int $company): array
    {
        return array_column(array_filter($this->read->of([$company], 'work_items'), static fn (Reach $one): bool => ! $one->isNothingYet() && $one->to >= now()->subDays(self::FRESH_DAYS)->toDateString()), 'from', 'source');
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
        $told = static fn (string $kind, callable $is): ?bool => self::all(array_map(static fn (string $one): ?bool => self::agreed($work[$kind][$one] ?? [], $is), $named[$kind]));

        if ($named['change'] !== []) {
            $steps['committed'] = $told('change', static fn (FabricWorkItem $one): bool => ! in_array($one->state, ['closed', 'cancelled'], true));
            $steps['merged'] = $told('change', static fn (FabricWorkItem $one): bool => $one->state === 'merged');
            // Where no run says that it was for this change, whether it was tested is not told.
            $steps['tested'] = $told('change', static fn (FabricWorkItem $one): ?bool => ($runs = $work['runs_of'][$one->connect_source_id.'|'.$one->key] ?? []) === [] ? null : array_all($runs, static fn (FabricWorkItem $run): bool => $run->state === 'passed'));
        }

        if ($named['run'] !== []) {
            $steps['tested'] = $told('run', static fn (FabricWorkItem $one): bool => $one->state === 'passed');
        }

        if ($named['release'] !== []) {
            // One that is not found may come yet, or be older than what was read.
            $steps['released'] = $told('release', static fn (FabricWorkItem $one): bool => $one->state === 'published' && $one->is_prerelease !== true);
        } elseif ($named['change'] !== []) {
            // A release of the same repository that came after a change was merged most likely carries it. Nobody says so.
            $steps['released'] = $told('change', static fn (FabricWorkItem $one): ?bool => match (true) {
                $one->state !== 'merged' => false,
                $work['releases']->contains(static fn (FabricWorkItem $its): bool => $its->connect_source_id === $one->connect_source_id && $its->project_key === $one->project_key && $its->made_at >= self::mergedAt($one)) => true,
                default => ($work['read_since'][$one->connect_source_id] ?? '9999') <= (string) self::mergedAt($one)?->toDateString() ? false : null,
            });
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

    /**
     * What is true of whatever stands under one number. Several that differ leave it open which of them is meant.
     *
     * @param  list<FabricWorkItem>  $found
     * @param  callable(FabricWorkItem): ?bool  $is
     */
    private static function agreed(array $found, callable $is): ?bool
    {
        $said = array_map($is, $found);

        return $said === [] || array_any($said, static fn (?bool $one): bool => $one !== $said[0]) ? null : $said[0];
    }

    /** @param  list<?bool>  $said  one that is not so is enough for no, and one that is not told leaves a yes open */
    private static function all(array $said): ?bool
    {
        return in_array(false, $said, true) ? false : (in_array(null, $said, true) ? null : true);
    }

    private static function mergedAt(FabricWorkItem $one): ?CarbonImmutable
    {
        return $one->merged_at ?? $one->closed_at ?? $one->made_at;
    }
}
