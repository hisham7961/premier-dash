<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Models\Approval;
use App\Models\LegalObligation;
use App\Models\StrategyIncident;
use App\Models\StrategyInitiative;
use App\Models\StrategyPlan;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;

/**
 * What nobody tells of by itself, looked for every few minutes, and only where an employee is set to hear of it. A
 * look writes nothing twice: what it finds has the same key each time.
 */
final readonly class WhatIsLookedFor
{
    /** As far back as a look goes. What an office was off for is not told to it when it is turned on. */
    private const HOURS_BACK = 26;

    private const AT_ONCE = 200;

    public function __construct(private Triggers $triggers, private SourcesStand $sources, private OfficeHours $hours) {}

    /** @return int how many pieces of work came of it at once */
    public function in(WorkforceOffice $office): int
    {
        $given = 0;

        foreach ([
            TriggerCatalogue::SYNC_DONE => $this->booksRead(...), TriggerCatalogue::ALERT_RAISED => $this->alerts(...), TriggerCatalogue::APPROVAL_GIVEN => $this->approvals(...),
            TriggerCatalogue::MILESTONE_DUE => $this->milestones(...), TriggerCatalogue::DAY_DUE => $this->days(...),
        ] as $trigger => $look) {
            if ($this->triggers->isHeardIn($office, $trigger)) {
                foreach ($look($office) as $change) {
                    $given += $this->triggers->heard($change);
                }
            }
        }

        return $given;
    }

    /** The day before is complete: every source was read to its end after the day of the office began. @return iterable<Heard> */
    private function booksRead(WorkforceOffice $office): iterable
    {
        $today = CarbonImmutable::now($this->hours->of($office)['zone'])->startOfDay();
        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()))));
        $stands = $books === [] ? [] : $this->sources->of(FactSource::ofTheMirror(), $books);
        $reads = array_filter(array_map(static fn (SourceStanding $one): ?CarbonImmutable => $one->state === SourceStanding::NEVER ? null : $one->lastRead, $stands));

        if ($reads === [] || array_any($stands, static fn (SourceStanding $one): bool => $one->state === SourceStanding::ARRIVING) || min($reads)->lessThan($today)) {
            return;
        }

        yield new Heard($office, TriggerCatalogue::SYNC_DONE, 'sync:'.$today->toDateString(), min($reads), facts: ['read_at' => min($reads)->getTimestamp()]);
    }

    /** @return iterable<Heard> */
    private function alerts(WorkforceOffice $office): iterable
    {
        $some = StrategyIncident::query()->withoutGlobalScopes()->whereIn('legal_entity_id', $office->companyIds())->whereIn('state', StrategyIncident::LIVE)->where('last_changed_at', '>=', $this->since())->orderBy('id')->limit(self::AT_ONCE)->get();

        foreach ($some as $one) {
            // Told again when it became graver or came back, and not whenever a figure in it moved.
            yield new Heard($office, TriggerCatalogue::ALERT_RAISED, "alert:{$one->id}:{$one->severity}:{$one->reopened_times}", $one->last_changed_at, 'strategy_incident', (int) $one->id, ['severity' => $one->severity, 'guardian' => $one->guardian, 'critical' => $one->severity === 'critical']);
        }
    }

    /** Of the companies of the office; its own are told where they are decided. @return iterable<Heard> */
    private function approvals(WorkforceOffice $office): iterable
    {
        $some = Approval::query()->withoutGlobalScopes()->where('status', Approval::APPROVED)->where('decided_at', '>=', $this->since())->whereNull('workforce_office_id')->where('operation', 'not like', 'workforce%')
            ->where(static fn ($rows) => $rows->whereIn('legal_entity_id', $office->companyIds())->orWhereIn('company_id', array_merge(...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()))))->orderBy('id')->limit(self::AT_ONCE)->get(['id', 'operation', 'decided_at']);

        foreach ($some as $one) {
            yield new Heard($office, TriggerCatalogue::APPROVAL_GIVEN, 'approval:'.$one->id, $one->decided_at, 'approval', (int) $one->id, ['operation' => $one->operation]);
        }
    }

    /** @return iterable<Heard> */
    private function milestones(WorkforceOffice $office): iterable
    {
        [$from, $until] = $this->near($office);
        $some = StrategyInitiative::query()->withoutGlobalScopes()->whereIn('strategy_plan_version_id', StrategyPlan::query()->withoutGlobalScopes()->whereIn('legal_entity_id', $office->companyIds())->where('state', StrategyPlan::IN_FORCE)->select('in_force_version_id'))->orderBy('id')->get(['id', 'milestones', 'due_on']);

        foreach ($some as $one) {
            foreach ([...$one->milestones, ...($one->due_on === null ? [] : [['key' => 'end', 'on' => $one->due_on->toDateString()]])] as $stone) {
                if ($stone['on'] >= $from && $stone['on'] <= $until) {
                    yield new Heard($office, TriggerCatalogue::MILESTONE_DUE, "milestone:{$one->id}:{$stone['key']}:{$stone['on']}", now()->toImmutable(), 'strategy_initiative', (int) $one->id, ['on' => $stone['on']]);
                }
            }
        }
    }

    /** What the law asks for on a day that is near. @return iterable<Heard> */
    private function days(WorkforceOffice $office): iterable
    {
        [$from, $until] = $this->near($office);
        $some = LegalObligation::query()->withoutGlobalScopes()->whereIn('legal_entity_id', $office->companyIds())->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES)->whereBetween('due_on', [$from, $until])->orderBy('due_on')->limit(self::AT_ONCE)->get(['id', 'due_on']);

        foreach ($some as $one) {
            yield new Heard($office, TriggerCatalogue::DAY_DUE, "obligation:{$one->id}:{$one->due_on->toDateString()}", now()->toImmutable(), 'legal_obligation', (int) $one->id, ['on' => $one->due_on->toDateString()]);
        }
    }

    /** @return array{0: string, 1: string} from today on, on the clock of the office */
    private function near(WorkforceOffice $office): array
    {
        $today = CarbonImmutable::now($this->hours->of($office)['zone']);

        return [$today->toDateString(), $today->addDays((int) config('premier.workforce.heard.days_ahead'))->toDateString()];
    }

    private function since(): CarbonImmutable
    {
        return now()->subHours(self::HOURS_BACK)->toImmutable();
    }
}
