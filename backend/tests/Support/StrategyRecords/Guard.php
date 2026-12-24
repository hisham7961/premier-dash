<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\StrategyFinding;
use App\Models\StrategyForecast;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardianProposal;
use App\Models\StrategyGuardianVersion;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyIncidentStep;
use App\Models\StrategyRemedy;
use App\Models\User;

final class Guard implements OneOfEach
{
    public function models(): array
    {
        return [
            'guardian of a company' => StrategyGuardian::class,
            'earlier version of a guardian' => StrategyGuardianVersion::class,
            'limits somebody proposed for a guardian' => StrategyGuardianProposal::class,
            'look of a guardian' => StrategyGuardRun::class,
            'incident' => StrategyIncident::class,
            'finding of a guardian' => StrategyFinding::class,
            'step of an incident' => StrategyIncidentStep::class,
            'way to go on with an incident' => StrategyRemedy::class,
            'forecast of a guardian' => StrategyForecast::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            $words = ['en' => 'Invented', 'ar' => 'Invented'];
            $said = ['key' => 'strategy_guard.not_a_cause', 'with' => []];
            $sure = ['level' => 'low', 'because' => [$said]];
            $days = ['days_from' => '2027-01-01', 'days_to' => '2027-01-31'];

            // A second one of a guardian there may not be, so a company that has its guardians keeps them.
            $guardian = StrategyGuardian::query()->firstOrCreate($its + ['guardian' => 'revenue'], [
                'cadence' => 'daily', 'hour' => 7, 'look_back_days' => 28, 'horizon_days' => 90, 'rest_hours' => 6, 'quiet_days' => 14,
            ]);
            $of = $its + ['guardian_id' => $guardian->id];
            StrategyGuardianVersion::query()->create($of + ['version' => 9, 'settings' => [], 'changes' => [], 'because' => 'Invented', 'changed_by' => $by->id]);
            StrategyGuardianProposal::query()->create($of + ['instead_of' => 1, 'title' => 'Invented', 'settings' => [], 'changes' => []]);
            $run = StrategyGuardRun::query()->create($of + $days + [
                'guardian' => 'revenue', 'guardian_version' => 1, 'slot' => 'invented', 'because' => 'schedule', 'state' => 'done', 'ahead_to' => '2027-04-30', 'started_at' => now(),
            ]);
            $incident = StrategyIncident::query()->create($of + [
                'guardian' => 'revenue', 'cause' => 'sales_fall', 'key' => str_repeat('a', 64), 'severity' => 'high', 'first_severity' => 'high', 'urgency' => 'soon', 'direction' => 'down',
                'titled' => $words, 'told' => $words, 'confidence' => $sure, 'detectors' => ['revenue_shift'], 'digest' => str_repeat('a', 64), 'on_day' => '2027-01-31',
                'opened_at' => now(), 'last_seen_at' => now(), 'last_changed_at' => now(),
            ]);
            $one = $its + ['incident_id' => $incident->id];
            StrategyFinding::query()->create($one + $days + [
                'run_id' => $run->id, 'detector' => 'revenue_shift', 'engine' => 'rule', 'severity' => 'high', 'direction' => 'down', 'titled' => $words, 'told' => $words, 'method' => $words,
                'figures' => [], 'limits' => [], 'limitations' => [], 'confidence' => $sure, 'digest' => str_repeat('a', 64),
            ]);
            StrategyIncidentStep::query()->create($one + ['step' => 'opened', 'said' => $said]);
            StrategyRemedy::query()->create($one + [
                'way' => 'do_nothing', 'rank' => 1, 'weight' => 'nothing', 'risk' => 'low', 'effort' => 'low', 'role' => 'owner', 'titled' => $said, 'told' => $said, 'expected' => $said,
                'measure_days' => 30, 'digest' => str_repeat('a', 64),
            ]);
            StrategyForecast::query()->create($of + $days + ['metric' => 'revenue', 'made_on' => '2027-01-01', 'expected' => Metric::ok(Money::of('100', 'KWD'))->toKept(), 'method' => 'invented', 'observations' => 6, 'folds' => 3]);
        });
    }
}
