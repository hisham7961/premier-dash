<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Turn;
use App\Domain\Legal\Officer\OfficerMandates;
use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Registry\LegalRecords;
use App\Domain\Legal\Worded;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the legal officer did, as somebody reads it.
 *
 * A run lists records by their numbers. Each is looked up again as the reader, and what they may not
 * open is counted and not named, so a run says the same amount to everybody and no more than each of
 * them would find on the pages themselves.
 */
final class OfficerView
{
    /** Loaded with every run that is shown. */
    public const RUN_WITH = ['grantor:id,name', 'asker:id,name', 'legalEntity'];

    /** Loaded with every suggestion that is shown. */
    public const PROPOSAL_WITH = [...OfficerProposals::SAID_FROM, 'decider:id,name', 'task:id,state,subject_type,subject_id', 'risk:id,legal_entity_id'];

    public function __construct(
        private readonly EntityClock $clock,
        private readonly OfficerMandates $mandates,
        private readonly CompanyContext $companies,
        private readonly RecordNames $names,
    ) {}

    /** @return array<string, mixed>|null */
    public function leave(?LegalOfficerMandate $mandate, LegalEntity $entity): ?array
    {
        return $mandate === null ? null : [
            'stands' => (bool) $mandate->enabled,
            'given_by' => $mandate->grantor?->only(['id', 'name']),
            'given_at' => $mandate->granted_at?->toIso8601String(),
            'operations' => array_values((array) $mandate->operations),
            'cadence' => Worded::of('cadence', (string) $mandate->cadence),
            'hour' => (int) $mandate->hour,
            'weekday' => $mandate->weekday,
            'zone' => $this->clock->zoneOf($entity)['zone'],
            'next_at' => $this->mandates->nextAt($mandate, $entity, CarbonImmutable::now())?->toIso8601String(),
            'ended_by' => $mandate->ender?->only(['id', 'name']),
            'ended_at' => $mandate->ended_at?->toIso8601String(),
        ];
    }

    /**
     * One line of the list of runs.
     *
     * @param  array<int, array<string, int>>|null  $counts  how much of each part, by run
     * @return array<string, mixed>
     */
    public function run(LegalOfficerRun $run, ?array $counts = null): array
    {
        $counts ??= self::counts([(int) $run->id]);
        $parts = $counts[(int) $run->id] ?? [];

        return [
            'id' => (int) $run->id,
            'cause' => OfficerWords::of('cause', (string) $run->cause),
            'state' => OfficerWords::of('run_state', (string) $run->state),
            'why' => $run->why === null ? null : OfficerWords::why((string) $run->why),
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            // The day it was due, where it was begun on a later one.
            'late_since' => $run->due_on === null || $run->legalEntity === null ? null : Turn::lateSince(
                $run->due_on->toDateString(), $run->started_at?->toImmutable()->setTimezone($this->clock->zoneOf($run->legalEntity)['zone']),
            ),
            'on_authority_of' => $run->grantor?->only(['id', 'name']),
            'asked_by' => $run->asker?->only(['id', 'name']),
            // More than once where it was cut off and went on.
            'times_taken_up' => (int) $run->taken_up,
            'read' => $parts[LegalOfficerItem::READ] ?? 0,
            'made' => $parts[LegalOfficerItem::MADE] ?? 0,
            'moved' => $parts[LegalOfficerItem::MOVED] ?? 0,
            'to' => RecordPage::of(RecordPage::about($run), (int) $run->legal_entity_id),
        ];
    }

    /** @return array<string, mixed> the run with each step it took and what came of it */
    public function whole(LegalOfficerRun $run, User $reader): array
    {
        $steps = $run->steps()->with('items')->get();
        $names = $this->named($steps->flatMap(static fn (LegalOfficerStep $step): Collection => $step->items), $reader);
        $nameable = $this->companies->nameableCompanyIds();
        $companies = array_map(intval(...), (array) $run->company_ids);
        $known = Company::query()->whereKey(array_intersect($companies, $nameable))->orderBy('id')->pluck('name', 'id');

        return $this->run($run) + [
            'companies' => $known->map(static fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'companies_not_named' => count($companies) - $known->count(),
            'left_out' => $this->leftOut((array) $run->left_out, $nameable),
            'asked_a_model' => (array) $run->models !== [],
            'steps' => $steps->map(fn (LegalOfficerStep $step): array => $this->step($step, $names))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function proposal(LegalOfficerProposal $row, User $reader): array
    {
        $said = OfficerProposals::say($row);
        $needs = (string) $row->needs_permission;
        $entity = (int) $row->legal_entity_id;

        return [
            'id' => (int) $row->id,
            'kind' => OfficerWords::of('proposal_kind', (string) $row->kind),
            'gap' => (string) $row->gap,
            'title' => $said['title']['en'],
            'title_ar' => $said['title']['ar'],
            'act' => $said['act']['en'],
            'act_ar' => $said['act']['ar'],
            'state' => OfficerWords::of('proposal_state', (string) $row->state),
            'about' => RecordPage::of(RecordPage::about($row->obligation), $entity),
            'found_at' => $row->created_at?->toIso8601String(),
            'run' => ['id' => (int) $row->legal_officer_run_id, 'to' => RecordPage::PAGES[LegalOfficerRun::class].$row->legal_officer_run_id.'?entity='.$entity],
            // Two things are needed to decide: the right to change what is owed, and what the act itself takes.
            'may_decide' => $row->isWaiting() && $reader->hasPermission('legal.manage_obligations') && $reader->hasPermission($needs),
            'decided_by' => $row->decider?->only(['id', 'name']),
            'decided_at' => $row->decided_at?->toIso8601String(),
            'decision_note' => $row->decision_note,
            'became' => match (true) {
                $row->risk !== null => ['kind' => LegalRecords::get('risk')->label, 'kind_ar' => LegalRecords::get('risk')->labelAr, 'to' => RecordPage::of(RecordPage::about($row->risk), $entity)],
                $row->task !== null => ['kind' => LegalRecords::get('task')->label, 'kind_ar' => LegalRecords::get('task')->labelAr, 'to' => RecordPage::of('/legal/inbox?task='.$row->task->id, $entity)],
                default => null,
            },
        ];
    }

    /**
     * How much of each part every one of these runs has on it.
     *
     * @param  list<int>  $runs
     * @return array<int, array<string, int>>
     */
    public static function counts(array $runs): array
    {
        $counts = [];

        foreach (LegalOfficerItem::query()->whereIn('legal_officer_run_id', $runs)
            ->selectRaw('legal_officer_run_id, part, count(*) as n')->groupBy('legal_officer_run_id', 'part')->get() as $row) {
            $counts[(int) $row->legal_officer_run_id][(string) $row->part] = (int) $row->getAttribute('n');
        }

        return $counts;
    }

    /**
     * @param  array<string, array<int, array{title: ?string, title_ar: ?string, to: ?string}>>  $names
     * @return array<string, mixed>
     */
    private function step(LegalOfficerStep $step, array $names): array
    {
        $shown = $step->items->filter(static fn (LegalOfficerItem $item): bool => isset($names[$item->kind][$item->record_id]));

        return [
            'key' => (string) $step->step,
            'name' => OfficerWords::of('step', (string) $step->step),
            'state' => OfficerWords::of('step_state', (string) $step->state),
            'why' => $step->why === null ? null : OfficerWords::why((string) $step->why),
            // The entry of the list of what it may do alone that it ran under, and what that list said then.
            'operation' => OfficerWords::of('operation', (string) $step->operation),
            'class' => OfficerWords::of('class', (string) $step->autonomy),
            'seen' => array_map(static fn (array $one): array => [
                ...OfficerWords::of('seen', (string) $one['what']), 'count' => (int) $one['count'],
            ], (array) $step->seen),
            'not_done' => array_map(static fn (array $one): array => [
                ...OfficerWords::why((string) $one['code']), 'count' => (int) $one['count'],
            ], (array) $step->left_undone),
            'items' => $shown->map(fn (LegalOfficerItem $item): array => $this->item($item, $names))->values()->all(),
            'items_not_named' => $step->items->count() - $shown->count(),
        ];
    }

    /**
     * @param  array<string, array<int, array{title: ?string, title_ar: ?string, to: ?string}>>  $names
     * @return array<string, mixed>
     */
    private function item(LegalOfficerItem $item, array $names): array
    {
        $kind = LegalRecords::get((string) $item->kind);
        $rests = $item->rests_on_kind === null ? null : ($names[$item->rests_on_kind][$item->rests_on_id] ?? null);

        return [
            'part' => OfficerWords::of('part', (string) $item->part),
            'kind' => ['code' => $kind->key, 'en' => $kind->label, 'ar' => $kind->labelAr],
            'id' => (int) $item->record_id,
            ...$names[$item->kind][$item->record_id],
            'stands_as' => $item->stands_as === null ? null : OfficerWords::of('stands_as', (string) $item->stands_as),
            'rests_on' => $item->rests_on_kind === null ? null : [
                'en' => LegalRecords::get((string) $item->rests_on_kind)->label,
                'ar' => LegalRecords::get((string) $item->rests_on_kind)->labelAr,
                'title' => $rests['title'] ?? null,
                'title_ar' => $rests['title_ar'] ?? null,
                'to' => $rests['to'] ?? null,
            ],
        ];
    }

    /**
     * @param  Collection<int, LegalOfficerItem>  $items
     * @return array<string, array<int, array{title: ?string, title_ar: ?string, to: ?string}>>
     */
    private function named(Collection $items, User $reader): array
    {
        $asked = [];

        foreach ($items as $item) {
            $asked[(string) $item->kind][] = (int) $item->record_id;

            if ($item->rests_on_kind !== null) {
                $asked[(string) $item->rests_on_kind][] = (int) $item->rests_on_id;
            }
        }

        $names = [];

        foreach ($asked as $kind => $ids) {
            $names[$kind] = $this->names->of($kind, $ids, $reader);
        }

        return $names;
    }

    /**
     * The companies whose books were not read, and why. One the reader may not name is only counted.
     *
     * @param  list<array<string, mixed>>  $leftOut
     * @param  list<int>  $nameable
     * @return list<array<string, mixed>>
     */
    private function leftOut(array $leftOut, array $nameable): array
    {
        $names = Company::query()->whereKey(array_intersect(array_column($leftOut, 'company_id'), $nameable))->pluck('name', 'id');

        return array_map(static fn (array $one): array => [
            'company' => $names[$one['company_id']] ?? null,
            'why' => OfficerWords::why((string) ($one['why'] ?? $one['reason'] ?? 'refused_by_its_register')),
        ], $leftOut);
    }
}
