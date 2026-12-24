<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Monitoring\Watch\WatchedCompanies;
use App\Domain\Legal\Officer\Steps\Contracts;
use App\Domain\Legal\Officer\Steps\Duties;
use App\Domain\Legal\Officer\Steps\Filings;
use App\Domain\Legal\Officer\Steps\LawCoverage;
use App\Domain\Legal\Officer\Steps\Letters;
use App\Domain\Legal\Officer\Steps\OfficerStep;
use App\Domain\Legal\Officer\Steps\Remedies;
use App\Domain\Legal\Officer\Steps\Review;
use App\Domain\Legal\Officer\Steps\Risks;
use App\Domain\Legal\Officer\Steps\Stages;
use App\Domain\Legal\Officer\Steps\TheBooks;
use App\Domain\Legal\Officer\Steps\WhatChanged;
use App\Domain\Legal\Officer\Steps\Work;
use App\Models\LegalEntity;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerRun;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Context;
use Throwable;

/**
 * One turn of the officer over one legal person's file.
 *
 * Every step asks again: whether the list says a machine may do it, whether the leave still stands, and
 * whether whoever gave it still may and still reaches the entity. One step that breaks does not stop the
 * others. The run says what broke, and the next attempt takes up that step and no other.
 */
final class OfficerCycle
{
    /** @var list<class-string<OfficerStep>> in the order they are taken: what is read, then what is made of it */
    public const STEPS = [
        WhatChanged::class,
        LawCoverage::class,
        TheBooks::class,
        Duties::class,
        Risks::class,
        Filings::class,
        Letters::class,
        Contracts::class,
        Remedies::class,
        Work::class,
        Stages::class,
        Review::class,
    ];

    public const LEAVE_TAKEN_BACK = 'leave_was_taken_back';

    /** Somebody turned off the part it works in. That is a decision, and nothing that went wrong. */
    public const PART_IS_OFF = 'its_part_is_turned_off';

    public function __construct(
        private readonly OfficerRuns $runs,
        private readonly OnBehalfOf $behalf,
        private readonly LegalEntityContext $entities,
        private readonly EntityClock $clock,
        private readonly CapabilityStates $parts,
        private readonly Container $container,
    ) {}

    /** The run it made or took up again, or null where the turn is somebody else's or behind us. */
    public function turn(LegalOfficerMandate $mandate, string $slot, string $cause, ?int $askedBy = null): ?LegalOfficerRun
    {
        return $this->entities->runOnly((int) $mandate->legal_entity_id, function () use ($mandate, $slot, $cause, $askedBy): ?LegalOfficerRun {
            $run = $this->runs->begin($mandate, $slot, $cause, $askedBy);

            return $run === null ? null : $this->work($run);
        });
    }

    /** The turn a worker never came back from. */
    public function wasCutOff(int $legalEntityId, string $slot): void
    {
        $this->entities->runOnly($legalEntityId, fn () => $this->runs->wasCutOff($legalEntityId, $slot));
    }

    private function work(LegalOfficerRun $run): LegalOfficerRun
    {
        [$companies, $why] = $this->behalf->run(
            $run->granted_by === null ? null : (int) $run->granted_by,
            (int) $run->legal_entity_id,
            [Permissions::LEGAL_MANAGE_SETTINGS],
            static fn (User $by, LegalEntity $entity): array => WatchedCompanies::of($entity),
        );

        // Turned off since it was put in the queue.
        $why ??= $this->parts->isOn(CapabilityRegister::OFFICER, (int) $run->legal_entity_id) ? null : self::PART_IS_OFF;

        if ($why !== null) {
            return $this->runs->refuse($run, $why);
        }

        $this->runs->covers($run, $companies['read'], $companies['left_out']);
        $since = LegalOfficerRun::query()
            ->where('legal_entity_id', '=', $run->legal_entity_id)
            ->where('id', '<', $run->id)
            ->whereIn('state', [LegalOfficerRun::FINISHED, LegalOfficerRun::INCOMPLETE])
            ->latest('id')
            ->first()?->started_at;
        $planned = [];
        $broke = null;

        foreach (self::STEPS as $position => $class) {
            $step = $this->container->make($class);

            if (! in_array($step->operation(), (array) $run->operations, true)) {
                continue;
            }

            $planned[] = $step->key();
            $row = $this->runs->step($run, $step, $position + 1);

            if ($row === null) {
                continue;
            }

            $why = AutonomyCatalogue::whyNotAlone($step->operation()) ?? $this->whyLeaveIsGone($run, $step) ?? $this->whyItsPartRests($run, $step);

            if ($why !== null) {
                $this->runs->refused($row, $why);

                continue;
            }

            Context::add(AuditLogger::ACTING_RUN, (int) $run->id);

            try {
                [, $why] = $this->behalf->run((int) $run->granted_by, (int) $run->legal_entity_id, [Permissions::LEGAL_MANAGE_SETTINGS, ...$step->permissions()], function (User $by, LegalEntity $entity) use ($run, $row, $step, $since): bool {
                    $turn = new OfficerTurn($run, $row, $by, $entity, $this->clock->today($entity), array_map(intval(...), (array) $run->company_ids), $since);
                    $step->take($turn);
                    $this->runs->done($row, $turn);

                    return true;
                });

                if ($why !== null) {
                    $this->runs->refused($row, $why);
                }
            } catch (Throwable $e) {
                $this->runs->broke($row);
                $broke ??= $e;
            } finally {
                Context::forget(AuditLogger::ACTING_RUN);
            }
        }

        $run = $this->runs->finish($run, $planned);

        if ($broke !== null) {
            // The queue hands the turn out again, and only what has no end is taken up.
            throw $broke;
        }

        return $run;
    }

    private function whyItsPartRests(LegalOfficerRun $run, OfficerStep $step): ?string
    {
        return $step->part() === null || $this->parts->isOn($step->part(), (int) $run->legal_entity_id) ? null : self::PART_IS_OFF;
    }

    /** Taken back since, or given for less than this. */
    private function whyLeaveIsGone(LegalOfficerRun $run, OfficerStep $step): ?string
    {
        $leave = LegalOfficerMandate::query()->find($run->legal_officer_mandate_id);

        return $leave instanceof LegalOfficerMandate && $leave->enabled && in_array($step->operation(), (array) $leave->operations, true)
            ? null
            : self::LEAVE_TAKEN_BACK;
    }
}
