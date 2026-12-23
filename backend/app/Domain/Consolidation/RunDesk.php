<?php

declare(strict_types=1);

namespace App\Domain\Consolidation;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Consolidation\Working\DayByDay;
use App\Domain\Consolidation\Working\Prerequisites;
use App\Domain\Consolidation\Working\Taken;
use App\Domain\Support\CanonicalJson;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunCompany;
use App\Models\Scopes\ConsolidationScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Asking for a report: of which companies, over which days, and which of the two kinds.
 *
 * What it asked and the versions that governed it are kept with it. Where something has to be approved
 * first there is a report without figures that says what, so that the question and its answer are both
 * on record.
 */
final readonly class RunDesk
{
    /** A report nobody finished in this many minutes was lost with the worker that had it. */
    private const LOST_AFTER_MINUTES = 60;

    public function __construct(private Reach $reach, private Prerequisites $prerequisites, private AuditLogger $audit) {}

    /**
     * @param  list<int>  $ids
     * @return array{0: ConsolidationRun|null, 1: list<string>, 2: bool} the report, why there is none, and whether it has still to be worked out
     */
    public function ask(ConsolidationGroup $group, User $by, string $kind, string $reach, array $ids, string $from, string $to): array
    {
        [$companies, $problems] = $this->reach->of($group, $reach, $ids);

        if ($problems === []) {
            $problems = array_values(array_filter([
                $group->archived_at !== null ? 'group_is_put_away' : null,
                $kind === ConsolidationRun::FORMAL && $reach !== ConsolidationRun::WHOLE_GROUP ? 'formal_is_of_the_whole_group' : null,
                $to > BusinessTime::today()->toDateString() ? 'ends_after_today' : null,
            ]));
        }

        if ($problems !== []) {
            return [null, $problems, false];
        }

        $rests = $this->prerequisites->of((int) $group->id, (int) $group->company_id, $kind, $companies, $to, $from);
        $isFormal = $kind === ConsolidationRun::FORMAL;
        $asked = [
            'group' => (int) $group->id, 'kind' => $kind, 'reach' => $reach, 'companies' => $companies, 'from' => $from, 'to' => $to,
            'structure' => $isFormal ? $rests['structure']?->id : null, 'policy' => $rests['policy']?->id, 'chart' => $rests['chart']?->id,
            'structures' => $isFormal ? array_map(static fn (array $one): ?int => $one['structure']?->id, $rests['versions']) : [],
        ];
        $digest = CanonicalJson::digest($asked);

        return DB::transaction(function () use ($group, $by, $kind, $reach, $ids, $from, $to, $companies, $rests, $asked, $digest): array {
            ConsolidationGroup::query()->whereKey($group->id)->lockForUpdate()->first();
            self::unfinished()->where('consolidation_group_id', $group->id)->where('created_at', '<', now()->subMinutes(self::LOST_AFTER_MINUTES))
                ->update(self::failure());

            // The same question while the first is still being worked out is the same report.
            $going = ConsolidationRun::query()->where('asked_digest', $digest)
                ->whereIn('state', [ConsolidationRun::QUEUED, ConsolidationRun::RUNNING])->latest('id')->first();

            if ($going !== null) {
                return [$going, [], false];
            }

            $run = ConsolidationRun::query()->create([
                'consolidation_group_id' => $group->id, 'kind' => $kind, 'reach' => $reach, 'reach_ids' => array_values(array_unique($ids)),
                'period_from' => $from, 'period_to' => $to,
                'state' => $rests['missing'] === [] ? ConsolidationRun::QUEUED : ConsolidationRun::WITHHELD,
                'consolidation_structure_id' => $asked['structure'], 'consolidation_policy_id' => $asked['policy'], 'consolidation_chart_id' => $asked['chart'],
                'currency_code' => $rests['policy']?->currency_code, 'asked_digest' => $digest, 'withheld' => $rests['missing'],
                'requested_by' => $by->id, 'finished_at' => $rests['missing'] === [] ? null : now(),
            ]);

            foreach ($this->taken($kind, $companies, $rests, $from, $to) as $row) {
                ConsolidationRunCompany::query()->create(['consolidation_run_id' => $run->id, ...$row]);
            }

            $this->audit->log(
                'finance.consolidation.report_asked', $run, [],
                ['group' => (int) $group->id, 'kind' => $kind, 'reach' => $reach, 'companies' => $companies, 'from' => $from, 'to' => $to], $by, (int) $group->company_id,
            );

            return [$run, [], $rests['missing'] === []];
        });
    }

    /**
     * Takes a report up to work it out, once. Read past the scope, because a queue runs as nobody.
     *
     * @return array{report: ConsolidationRun, companies: list<int>}|null null where somebody has it already
     */
    public function begin(int $runId): ?array
    {
        $own = self::unfinished()->whereKey($runId);

        if ($own->where('state', ConsolidationRun::QUEUED)->update(['state' => ConsolidationRun::RUNNING, 'started_at' => now()]) === 0) {
            return null;
        }

        $companies = ConsolidationRunCompany::query()->withoutGlobalScope(ConsolidationScope::class)->where('consolidation_run_id', $runId)->pluck('company_id');

        return [
            'report' => ConsolidationRun::query()->withoutGlobalScope(ConsolidationScope::class)->findOrFail($runId),
            'companies' => $companies->map(static fn (int|string $id): int => (int) $id)->values()->all(),
        ];
    }

    public function gaveUp(int $runId): void
    {
        self::unfinished()->whereKey($runId)->update(self::failure());
    }

    /** @return Builder<ConsolidationRun> */
    private static function unfinished(): Builder
    {
        return ConsolidationRun::query()->withoutGlobalScope(ConsolidationScope::class)->whereIn('state', [ConsolidationRun::QUEUED, ConsolidationRun::RUNNING]);
    }

    /** @return array<string, mixed> */
    private static function failure(): array
    {
        return ['state' => ConsolidationRun::FAILED, 'failure' => 'it_was_cut_off', 'finished_at' => now()];
    }

    /**
     * How each company goes in. A combined view takes all of each, and leaves out the copy of one that is
     * kept twice. A formal one follows the structure, and keeps what its earlier versions said of the
     * other days of the period.
     *
     * @param  list<int>  $companies
     * @param  array<string, mixed>  $rests
     * @return list<array<string, mixed>>
     */
    private function taken(string $kind, array $companies, array $rests, string $from, string $to): array
    {
        $members = $rests['structure']?->members->keyBy(static fn (ConsolidationMember $one): int => (int) $one->company_id) ?? collect();
        $isFormal = $kind === ConsolidationRun::FORMAL;

        return array_map(static function (int $company) use ($members, $rests, $from, $to, $isFormal): array {
            $member = $isFormal ? $members->get($company) : null;
            $copied = isset($rests['copies'][$company]) ? Reason::of('counted_through_the_other', ['company' => $company, 'other' => $rests['copies'][$company]]) : null;
            $out = $copied ?? match (true) {
                ! $isFormal => null,
                $rests['structure'] === null => Reason::of('no_structure'),
                $member === null => Reason::of('not_in_the_structure', ['company' => $company]),
                default => Prerequisites::whyLeftOut($member, $to),
            };
            $method = $out !== null ? ConsolidationMember::EXCLUDED : ($member?->method ?? ConsolidationMember::FULL);
            $about = [
                ...$out === null ? [] : ['left_out' => $out],
                ...$member === null || $copied !== null ? [] : DayByDay::of($rests['versions'], $member, $out === null, $from, $to),
            ];

            return [
                'company_id' => $company,
                'method' => $method,
                'ownership' => $member?->ownership,
                'share' => Taken::shareBy($method, $member?->ownership),
                'coverage' => $about === [] ? null : $about,
            ];
        }, $companies);
    }
}
