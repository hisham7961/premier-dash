<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Legal\Officer\Steps\OfficerStep;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use Illuminate\Support\Facades\DB;

/**
 * The record of what the officer did, and the only writer of it.
 *
 * A turn is taken with one conditional update before any work, so two workers that start together make
 * one run. Every step is a row of its own, which is what lets a run that was killed go on where it
 * stopped, and what the run says of itself is worked out from those rows and never handed in.
 */
final class OfficerRuns
{
    public const ENDED = 'legal.officer.run_ended';

    /** The name the officer goes by among the assistant's specialists. */
    public const PROFILE = 'legal';

    /** Longer than a run may take, and shorter than the time before the queue hands it out again. */
    public const GONE_QUIET_AFTER_SECONDS = 960;

    public function __construct(private readonly AuditLogger $audit = new AuditLogger) {}

    /**
     * Take the turn, or take up again the one that was cut off or broke.
     *
     * Null where somebody else has it, or it is done.
     */
    public function begin(LegalOfficerMandate $mandate, string $slot, string $cause, ?int $askedBy = null): ?LegalOfficerRun
    {
        return $this->ofSlot($mandate, $slot) === null
            ? $this->take($mandate, $slot, $cause, $askedBy)
            : $this->takeUpAgain($mandate, $slot);
    }

    /**
     * The turn and the row that says who took it, or neither. A worker that dies in between would
     * otherwise leave a turn that is gone and a day nobody can say was missed.
     */
    private function take(LegalOfficerMandate $mandate, string $slot, string $cause, ?int $askedBy): ?LegalOfficerRun
    {
        $made = DB::transaction(function () use ($mandate, $slot, $cause, $askedBy): bool {
            $taken = $cause === LegalOfficerRun::ASKED || LegalOfficerMandate::query()
                ->whereKey($mandate->id)
                ->where('enabled', true)
                ->where(static fn ($query) => $query->whereNull('last_slot')->orWhere('last_slot', '<>', $slot))
                ->update(['last_slot' => $slot, 'last_run_at' => now(), 'updated_at' => now()]) === 1;

            return $taken && LegalOfficerRun::query()->insertOrIgnore([
                'legal_entity_id' => (int) $mandate->legal_entity_id,
                'legal_officer_mandate_id' => (int) $mandate->id,
                'slot' => $slot,
                'due_on' => $cause === LegalOfficerRun::ASKED ? null : Recurrence::dayOf($slot, $mandate->weekday),
                'cause' => $cause,
                'granted_by' => $mandate->granted_by,
                'asked_by' => $cause === LegalOfficerRun::ASKED ? $askedBy : null,
                'profile' => self::PROFILE,
                'operations' => json_encode($mandate->operations, JSON_THROW_ON_ERROR),
                'state' => LegalOfficerRun::RUNNING,
                'started_at' => now(),
                'seen_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]) === 1;
        });

        return $made ? $this->ofSlot($mandate, $slot) : null;
    }

    /** One that broke, or one nobody has heard from for longer than a run may take. */
    private function takeUpAgain(LegalOfficerMandate $mandate, string $slot): ?LegalOfficerRun
    {
        $left = LegalOfficerRun::query()
            ->where('legal_entity_id', '=', $mandate->legal_entity_id)
            ->where('slot', '=', $slot)
            ->where(static fn ($query) => $query
                ->where('state', '=', LegalOfficerRun::FAILED)
                ->orWhere(static fn ($quiet) => $quiet
                    ->where('state', '=', LegalOfficerRun::RUNNING)
                    ->where('seen_at', '<', now()->subSeconds(self::GONE_QUIET_AFTER_SECONDS))));

        // Whoever asks again within the minute finds the turn done, and nothing is written for them.
        if (! $left->clone()->exists()) {
            return null;
        }

        $again = $left->update([
            'state' => LegalOfficerRun::RUNNING, 'why' => null, 'finished_at' => null,
            'taken_up' => DB::raw('taken_up + 1'), 'seen_at' => now(), 'updated_at' => now(),
        ]);

        return $again === 1 ? $this->ofSlot($mandate, $slot) : null;
    }

    /** Whose books it reads, and which were left out and why. Settled once, when it starts. */
    public function covers(LegalOfficerRun $run, array $companyIds, array $leftOut): void
    {
        $run->forceFill(['company_ids' => array_values($companyIds), 'left_out' => array_values($leftOut)])->save();
    }

    /** The row of one step, ready to be worked on, or null where it is behind us. */
    public function step(LegalOfficerRun $run, OfficerStep $step, int $position): ?LegalOfficerStep
    {
        $run->forceFill(['seen_at' => now()])->save();
        $row = LegalOfficerStep::query()->where('legal_officer_run_id', '=', $run->id)->where('step', '=', $step->key())->first();

        if ($row !== null && in_array($row->state, LegalOfficerStep::SETTLED, true)) {
            return null;
        }

        $row ??= new LegalOfficerStep;
        $row->forceFill([
            'legal_officer_run_id' => (int) $run->id,
            'legal_entity_id' => (int) $run->legal_entity_id,
            'step' => $step->key(),
            'position' => $position,
            'operation' => $step->operation(),
            'autonomy' => AutonomyCatalogue::all()[$step->operation()]['class'] ?? AutonomyCatalogue::NOT_LISTED,
            'state' => LegalOfficerStep::RUNNING,
            'why' => null,
            'seen' => [],
            'left_undone' => [],
            'started_at' => now(),
            'finished_at' => null,
        ])->save();

        return $row;
    }

    /** It got through. What it could not do makes it partly done, whatever else it did. */
    public function done(LegalOfficerStep $row, OfficerTurn $turn): void
    {
        $undone = $turn->undone();
        $made = LegalOfficerItem::query()->where('legal_officer_step_id', '=', $row->id)->whereIn('part', [LegalOfficerItem::MADE, LegalOfficerItem::MOVED])->exists();

        $row->forceFill([
            'state' => match (true) {
                $undone !== [] => LegalOfficerStep::PARTLY,
                $made || $turn->seen() !== [] => LegalOfficerStep::DONE,
                default => LegalOfficerStep::NOTHING,
            },
            'seen' => $turn->seen(),
            'left_undone' => $undone,
            'finished_at' => now(),
        ])->save();
    }

    public function refused(LegalOfficerStep $row, string $why): void
    {
        $row->forceFill(['state' => LegalOfficerStep::REFUSED, 'why' => $why, 'finished_at' => now()])->save();
    }

    public function broke(LegalOfficerStep $row, string $why = 'it_broke'): void
    {
        $row->forceFill(['state' => LegalOfficerStep::FAILED, 'why' => $why, 'finished_at' => now()])->save();
    }

    /**
     * Close the run on what its steps say.
     *
     * @param  list<string>  $planned  the steps it set out to take
     */
    public function finish(LegalOfficerRun $run, array $planned): LegalOfficerRun
    {
        $steps = LegalOfficerStep::query()->where('legal_officer_run_id', '=', $run->id)->get(['step', 'state', 'why']);
        $states = $steps->pluck('state', 'step')->all();
        $missing = array_diff($planned, array_keys($states));
        $broken = in_array(LegalOfficerStep::FAILED, $states, true) || in_array(LegalOfficerStep::RUNNING, $states, true);
        $refused = array_keys($states, LegalOfficerStep::REFUSED, true);

        [$state, $why] = match (true) {
            $broken => [LegalOfficerRun::FAILED, 'a_step_broke'],
            // Nothing at all was allowed, so it did not run.
            $states !== [] && count($refused) === count($states) => [LegalOfficerRun::REFUSED, $this->whyRefused($run)],
            $missing !== [] => [LegalOfficerRun::FAILED, 'a_step_was_never_taken'],
            // A step in a part somebody turned off was not left undone. It was not wanted.
            $steps->contains(static fn (LegalOfficerStep $step): bool => $step->state === LegalOfficerStep::PARTLY
                || ($step->state === LegalOfficerStep::REFUSED && $step->why !== OfficerCycle::PART_IS_OFF)) => [LegalOfficerRun::INCOMPLETE, null],
            default => [LegalOfficerRun::FINISHED, null],
        };

        return $this->close($run, $state, $why);
    }

    /** It was not allowed to start: whoever gave leave is gone, or no longer may. */
    public function refuse(LegalOfficerRun $run, string $why): LegalOfficerRun
    {
        return $this->close($run, LegalOfficerRun::REFUSED, $why);
    }

    /** The worker never came back to close it. What it had done stays done. */
    public function wasCutOff(int $legalEntityId, string $slot): void
    {
        $run = LegalOfficerRun::query()
            ->where('legal_entity_id', '=', $legalEntityId)
            ->where('slot', '=', $slot)
            ->where('state', '=', LegalOfficerRun::RUNNING)
            ->first();

        if (! $run instanceof LegalOfficerRun) {
            return;
        }

        LegalOfficerStep::query()
            ->where('legal_officer_run_id', '=', $run->id)
            ->where('state', '=', LegalOfficerStep::RUNNING)
            ->update(['state' => LegalOfficerStep::FAILED, 'why' => 'it_was_cut_off', 'finished_at' => now(), 'updated_at' => now()]);

        $this->close($run, LegalOfficerRun::FAILED, 'it_was_cut_off');
    }

    private function close(LegalOfficerRun $run, string $state, ?string $why): LegalOfficerRun
    {
        $run->forceFill(['state' => $state, 'why' => $why, 'seen_at' => now(), 'finished_at' => now()])->save();
        $counts = LegalOfficerItem::query()
            ->where('legal_officer_run_id', '=', $run->id)
            ->selectRaw('part, count(*) as n')
            ->groupBy('part')
            ->pluck('n', 'part')
            ->map(static fn ($n): int => (int) $n)
            ->all();

        $this->audit->log(self::ENDED, $run, ['state' => ['to' => $state]], [
            'legal_entity_id' => (int) $run->legal_entity_id,
            'cause' => (string) $run->cause,
            'granted_by' => $run->granted_by === null ? null : (int) $run->granted_by,
            'asked_by' => $run->asked_by === null ? null : (int) $run->asked_by,
            'taken_up' => (int) $run->taken_up,
            'why' => $why,
            ...$counts,
        ], null, (array) $run->company_ids === [] ? null : (int) $run->company_ids[0]);

        return $run;
    }

    private function whyRefused(LegalOfficerRun $run): string
    {
        return (string) (LegalOfficerStep::query()->where('legal_officer_run_id', '=', $run->id)->whereNotNull('why')->orderBy('position')->value('why') ?? OnBehalfOf::NOT_PERMITTED);
    }

    private function ofSlot(LegalOfficerMandate $mandate, string $slot): ?LegalOfficerRun
    {
        return LegalOfficerRun::query()->where('legal_entity_id', '=', $mandate->legal_entity_id)->where('slot', '=', $slot)->first();
    }
}
