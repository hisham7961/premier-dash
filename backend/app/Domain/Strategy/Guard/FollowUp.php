<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Insights\Watch\HowItTurnedOut;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\LegalEntity;
use App\Models\StrategyIncident;
use App\Models\StrategyIncidentStep;
use App\Models\StrategyRemedy;
use Carbon\CarbonImmutable;

/**
 * What came of what was done, and what waits longer than it should.
 *
 * The figure that was named when the remedy was chosen is asked again over as many days, the same way. That
 * it moved is no proof that the remedy moved it, so whatever else happened in those days is written beside
 * the result.
 */
final readonly class FollowUp
{
    /** Days an urgent incident waits for somebody before it is told to whoever runs the center. */
    private const UNATTENDED_DAYS = 3;

    public function __construct(private CompanyFigures $figures, private HowItTurnedOut $outcome, private Telling $telling) {}

    /** The figure as it stood over the same number of days before the remedy began. */
    public function before(StrategyRemedy $remedy): ?Metric
    {
        $until = $remedy->started_on ?? CarbonImmutable::now();

        return $remedy->measure === null ? null : $this->read($remedy, DateRange::of($until->subDays($remedy->measure_days), $until->subDay()));
    }

    public function measure(Knowledge $who, CarbonImmutable $today): int
    {
        $due = StrategyRemedy::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyRemedy::DONE)
            ->whereNotNull('measure_on')->where('measure_on', '<=', $today->toDateString())->orderBy('measure_on')->limit(25)->get();

        foreach ($due as $remedy) {
            $after = $this->read($remedy, DateRange::of($remedy->done_on->addDay(), $remedy->done_on->addDays($remedy->measure_days)));
            // It began in the books of that day. What was read of the days before may have come in later.
            $before = $this->before($remedy) ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
            $told = $this->outcome->compare($remedy->measure, $before, $after, $remedy->better, $remedy->expected_change === null ? null : (string) $remedy->expected_change);
            $remedy->forceFill([
                'state' => StrategyRemedy::MEASURED, 'before' => $before->toKept(), 'after' => $after->toKept(), 'change' => ['by' => $told['change'], 'in_points' => $told['in_points']],
                'outcome' => $told['outcome'], 'beside' => $this->beside($remedy), 'measured_at' => now(),
            ])->save();
            $incident = StrategyIncident::query()->whateverItNeeds()->findOrFail($remedy->incident_id);
            IncidentBook::step($incident, 'remedy_measured', ['way' => GuardWords::way($remedy->way), 'outcome' => GuardWords::outcome($told['outcome'])]);
        }

        return $due->count();
    }

    /** Whoever put an incident off is reminded on the day they named. @return list<array{incident: StrategyIncident, what: string}> */
    public function wake(Knowledge $who, CarbonImmutable $today): array
    {
        return StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyIncident::SNOOZED)
            ->where('quiet_until', '<=', $today->toDateString())->get()->map(static function (StrategyIncident $one): array {
                $one->forceFill(['state' => $one->holder_id === null ? StrategyIncident::OPEN : StrategyIncident::TAKEN, 'quiet_until' => null])->save();
                IncidentBook::step($one, 'woke');

                return ['incident' => $one, 'what' => IncidentBook::BACK];
            })->all();
    }

    /** What is urgent and nobody took, and what somebody took and did not finish by its day: each told once. */
    public function chase(Knowledge $who, CarbonImmutable $today): int
    {
        $told = 0;
        $unattended = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyIncident::OPEN)
            ->whereIn('severity', ['critical', 'high'])->whereNull('escalated_at')->whereNotNull('told_at')->where('told_at', '<=', now()->subDays(self::UNATTENDED_DAYS))->get();

        foreach ($unattended as $incident) {
            $incident->forceFill(['escalated_at' => now(), 'urgency' => 'now'])->save();
            IncidentBook::step($incident, 'nobody_took_it', ['days' => (string) self::UNATTENDED_DAYS]);
            $this->telling->nobodyTookIt($who, $incident);
            $told++;
        }

        $late = StrategyRemedy::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyRemedy::UNDERWAY)
            ->where('due_on', '<', $today->toDateString())->get();

        foreach ($late as $remedy) {
            $incident = StrategyIncident::query()->whateverItNeeds()->findOrFail($remedy->incident_id);
            $said = StrategyIncidentStep::query()->whateverItNeeds()->where('incident_id', $incident->id)->where('step', 'remedy_late')->where('created_at', '>', $remedy->started_on)->exists();

            if ($said) {
                continue;
            }

            IncidentBook::step($incident, 'remedy_late', ['way' => GuardWords::way($remedy->way), 'day' => $remedy->due_on->toDateString()]);

            if ($remedy->holder_id !== null) {
                $this->telling->isLate($who, $incident, (int) $remedy->id, $remedy->way, (int) $remedy->holder_id);
            }

            $told++;
        }

        return $told;
    }

    /**
     * What else happened between the first day before and the last day after, and may have moved the figure.
     *
     * @return list<array<string, mixed>>
     */
    private function beside(StrategyRemedy $remedy): array
    {
        $from = $remedy->started_on->subDays($remedy->measure_days);
        $to = $remedy->done_on->addDays($remedy->measure_days);
        $others = StrategyRemedy::query()->whateverItNeeds()->where('legal_entity_id', $remedy->legal_entity_id)->whereKeyNot($remedy->id)
            ->whereBetween('done_on', [$from->toDateString(), $to->toDateString()])->where('weight', '!=', StrategyRemedy::NOTHING)->limit(20)->get();
        $incidents = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $remedy->legal_entity_id)->whereKeyNot($remedy->incident_id)
            ->whereBetween('opened_at', [$from, $to->endOfDay()])->orderBy('id')->limit(20)->get();

        return [
            ...$others->map(static fn (StrategyRemedy $one): array => ['kind' => 'remedy', 'id' => (int) $one->incident_id, 'titled' => ['en' => GuardWords::way($one->way)->in('en'), 'ar' => GuardWords::way($one->way)->in('ar')], 'on' => $one->done_on->toDateString(), 'needs' => $one->needs])->all(),
            ...$incidents->map(static fn (StrategyIncident $one): array => ['kind' => 'incident', 'id' => (int) $one->id, 'titled' => $one->titled, 'on' => $one->opened_at->toDateString(), 'needs' => $one->needs])->all(),
        ];
    }

    private function read(StrategyRemedy $remedy, DateRange $days): Metric
    {
        $company = LegalEntity::query()->findOrFail($remedy->legal_entity_id);
        $of = $remedy->measure_of;
        $filters = $of['filters'] ?? [];

        if ($filters === [] && ! isset($of['company_id'])) {
            return $this->figures->metric($company, $remedy->measure, $days)->metric;
        }

        $query = ['metrics' => [$remedy->measure], 'filters' => $filters];

        if (! isset($of['company_id'])) {
            return $this->figures->ask($company, $query, $days)->totals[$remedy->measure] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        foreach ($this->figures->askEach($company, $query, $days) as $one) {
            if ($one['company_id'] === $of['company_id']) {
                return $one['result']->totals[$remedy->measure] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
            }
        }

        return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
    }
}
