<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Support\WorkTurns;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use App\Models\User;
use App\Models\WorkTurn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The day of the officer of a company: what is due is put on record, and then done one piece after the other.
 *
 * The order is the day a piece is due, then its weight, and what spends on public research after what does not. A
 * piece that fails does not stop the next one. While one waits for a yes the others go on. What is written of a
 * step is what the piece itself said it came to, and nothing is written before it happened.
 */
final readonly class Rounds
{
    /** So long nobody asks again for a step another worker has. */
    private const ASKED_AGAIN_AFTER = 10;

    /** Stands in the slot of a step that a change made due. */
    private const CHANGED = '.changed.';

    public function __construct(
        private Turns $turns,
        private StrategySwitch $switch,
        private Mandates $mandates,
        private InsideOneCompany $inside,
        private EntityClock $clock,
        private AuditLogger $audit,
    ) {}

    /** Put on record what is due, and say what is done next; null where nothing may be, or somebody is at it. */
    public function plan(int $companyId): ?StrategyOfficerStep
    {
        return $this->inside->run($companyId, function () use ($companyId): ?StrategyOfficerStep {
            $company = LegalEntity::query()->find($companyId);

            if ($company === null || ! $this->switch->worksFor($company)) {
                return null;
            }

            $this->settleWhatWasCutOff($company);
            $due = $this->turns->due($company);
            $mandate = $this->mandates->of($companyId);

            DB::transaction(function () use ($company, $due, $mandate): void {
                self::lock((int) $company->id);
                $run = $this->runOfToday($company, $mandate, $due !== []);

                if ($run === null) {
                    return;
                }

                foreach ($due as ['part' => $part, 'slot' => $slot]) {
                    if ($mandate->modeOfPart($part->name()) !== Terms::OFF) {
                        $this->put($run, $part->name(), $slot, $part->queue(), $this->dayOf($slot, $run));
                    }
                }

                // What a change made due has no time of its own that would name it again.
                foreach (StrategyOfficerStep::query()->where('run_id', $run->id)->whereIn('state', [StrategyOfficerStep::FAILED, StrategyOfficerStep::REFUSED])
                    ->where('slot', 'like', '%'.self::CHANGED.'%')->where('takes', '<', WorkTurns::TAKEN_AT_MOST)->orderBy('id')->get() as $again) {
                    $mandate->modeOfPart($again->part) === Terms::OFF || $this->put($run, $again->part, $again->slot, $again->queue, $again->due_on->toDateString());
                }

                $this->fitToTheMandate($run, $mandate);
            });

            return $this->next($companyId, $mandate);
        });
    }

    /**
     * Something changed, so a piece of work is due before its time. It is put on record like any other: the mandate,
     * the order of the day, its limits and the yes of a person hold for it as they do for the rest.
     */
    public function afterAChange(int $companyId, string $part): ?StrategyOfficerStep
    {
        return $this->inside->run($companyId, function () use ($companyId, $part): ?StrategyOfficerStep {
            $company = LegalEntity::query()->find($companyId);
            $queue = $this->turns->queueOf($part);

            if ($company === null || $queue === null || ! $this->switch->worksFor($company)) {
                return null;
            }

            $mandate = $this->mandates->of($companyId);

            DB::transaction(function () use ($company, $mandate, $part, $queue): void {
                self::lock((int) $company->id);
                $run = $mandate->modeOfPart($part) === Terms::OFF ? null : $this->runOfToday($company, $mandate, true);

                if ($run === null) {
                    return;
                }

                // What waits already sees the change when it is begun, and a no of today is not asked about again.
                $isSettled = StrategyOfficerStep::query()->where('run_id', $run->id)->where('part', $part)->where(static fn (Builder $any): Builder => $any
                    ->whereIn('state', [StrategyOfficerStep::WAITING, StrategyOfficerStep::WAITS_FOR_A_YES])->orWhere('why', Why::SOMEBODY_SAID_NO))->exists();

                $isSettled || $this->put($run, $part, self::nameOfAChange($run, $part), $queue, $run->on_day->toDateString());
                $this->fitToTheMandate($run, $mandate);
            });

            return $this->next($companyId, $mandate);
        });
    }

    /** The first, second or third time that day. Two changes in one moment are two all the same. */
    private static function nameOfAChange(StrategyOfficerRun $run, string $part): string
    {
        $ofTheDay = $run->on_day->toDateString().self::CHANGED;

        return $ofTheDay.(1 + StrategyOfficerStep::query()->where(['legal_entity_id' => $run->legal_entity_id, 'part' => $part])->where('slot', 'like', $ofTheDay.'%')->count());
    }

    /** Do one step that waits, and say what is done next. It does nothing where the step is not to be done any more. */
    public function work(int $companyId, string $part, string $slot): ?StrategyOfficerStep
    {
        return $this->inside->run($companyId, function () use ($companyId, $part, $slot): ?StrategyOfficerStep {
            $company = LegalEntity::query()->find($companyId);

            if ($company === null || ! $this->switch->worksFor($company)) {
                return null;
            }

            $step = $this->begin($companyId, $part, $slot);

            if ($step === null) {
                return $this->next($companyId, $this->mandates->of($companyId));
            }

            $goesOn = fn (): bool => match ($this->mandates->of($companyId)->modeOfPart($step->part)) {
                Terms::OFF => false,
                Terms::ASKS => self::hasAYes($step->load('answeredBy.role.permissions', 'answeredBy.permissionOverrides')),
                default => true,
            };

            try {
                $turn = $this->turns->take($companyId, $part, $slot, $goesOn, fn (TurnTold $told) => $this->came($step, $told->toKept()));
                $step->refresh();

                if ($step->state === StrategyOfficerStep::AT_WORK) {
                    $this->wasNotTaken($step, $turn ?? $this->turnOf($companyId, $part, $slot));
                }
            } catch (Throwable $e) {
                report($e);
                $this->end($step, StrategyOfficerStep::FAILED, Why::BROKE);
            }

            return $this->next($companyId, $this->mandates->of($companyId));
        });
    }

    /** The worker was ended from outside while it was at a step. */
    public function wasCutOff(int $companyId, string $part, string $slot): void
    {
        $this->turns->wasCutOff($companyId, $part, $slot);
        $this->inside->run($companyId, function () use ($companyId, $part, $slot): void {
            $step = StrategyOfficerStep::query()->where(['legal_entity_id' => $companyId, 'part' => $part, 'slot' => $slot, 'state' => StrategyOfficerStep::AT_WORK])->first();
            $step === null || $this->afterACut($step);
        });
    }

    /**
     * A person lets a step be done that waits for a yes, or leaves it out.
     *
     * @return list<string>
     */
    public function answer(StrategyOfficerStep $step, bool $yes, User $by): array
    {
        $companyId = (int) $step->legal_entity_id;

        if (! self::mayAnswer($by, $companyId)) {
            return ['not_permitted'];
        }

        if (! $this->switch->worksFor($companyId)) {
            return ['it_rests'];
        }

        return DB::transaction(function () use ($step, $yes, $by, $companyId): array {
            self::lock($companyId);

            if ($step->refresh()->state !== StrategyOfficerStep::WAITS_FOR_A_YES) {
                return ['step_does_not_wait'];
            }

            if ($yes && $this->mandates->of($companyId)->modeOfPart($step->part) === Terms::OFF) {
                return ['not_in_the_mandate'];
            }

            $step->forceFill([
                'answered_by' => $by->id, 'answered_at' => now(),
                ...($yes ? ['state' => StrategyOfficerStep::WAITING, 'why' => null] : ['state' => StrategyOfficerStep::LEFT_OUT, 'why' => Why::SOMEBODY_SAID_NO, 'ended_at' => now()]),
            ])->save();
            $this->audit->log($yes ? 'strategy.officer.step_allowed' : 'strategy.officer.step_left_out', $step, actor: $by);

            return [];
        });
    }

    public static function mayAnswer(User $person, int $companyId): bool
    {
        return $person->is_active && CompanyAuthority::holdsForEntity($person, Permissions::STRATEGY_PREPARE, $companyId);
    }

    /**
     * How much of the day's limits a run has used: every time a piece was begun, and the time spent at them.
     *
     * @return array{steps: int, minutes: int}
     */
    public static function used(StrategyOfficerRun $run): array
    {
        $atWork = StrategyOfficerStep::query()->where('run_id', $run->id)->where('state', StrategyOfficerStep::AT_WORK)->first();

        return ['steps' => $run->takes, 'minutes' => intdiv($run->seconds + ($atWork === null ? 0 : self::secondsAt($atWork)), 60)];
    }

    /** The limit of the mandate that is reached today, or null. */
    public static function limitReached(StrategyOfficerRun $run, Terms $terms): ?string
    {
        $used = self::used($run);

        return match (true) {
            $used['steps'] >= $terms->limits['steps_a_day'] => 'steps_a_day',
            $used['minutes'] >= $terms->limits['minutes_a_day'] => 'minutes_a_day',
            default => null,
        };
    }

    private function next(int $companyId, MandateToday $mandate): ?StrategyOfficerStep
    {
        $run = StrategyOfficerRun::query()->where('legal_entity_id', $companyId)->where('state', StrategyOfficerRun::OPEN)->first();

        if ($run === null || $mandate->hasEnded || self::limitReached($run, $mandate->terms) !== null
            || StrategyOfficerStep::query()->where('legal_entity_id', $companyId)->where('state', StrategyOfficerStep::AT_WORK)->exists()) {
            return null;
        }

        return StrategyOfficerStep::query()->where('run_id', $run->id)->where('state', StrategyOfficerStep::WAITING)
            ->where(static fn (Builder $free): Builder => $free->whereNull('why')->orWhere('updated_at', '<=', now()->subMinutes(self::ASKED_AGAIN_AFTER)))
            ->orderBy('due_on')->orderBy('weight')->orderByRaw("(queue = 'research')")->orderBy('id')->first();
    }

    /** One step is begun where it still waits, nobody is at another one, and the mandate lets it be done as it is. */
    private function begin(int $companyId, string $part, string $slot): ?StrategyOfficerStep
    {
        return DB::transaction(function () use ($companyId, $part, $slot): ?StrategyOfficerStep {
            self::lock($companyId);
            $mandate = $this->mandates->of($companyId);
            $run = StrategyOfficerRun::query()->where('legal_entity_id', $companyId)->where('state', StrategyOfficerRun::OPEN)->first();

            if ($run === null || $mandate->hasEnded || self::limitReached($run, $mandate->terms) !== null
                || StrategyOfficerStep::query()->where('legal_entity_id', $companyId)->where('state', StrategyOfficerStep::AT_WORK)->exists()) {
                return null;
            }

            $this->fitToTheMandate($run, $mandate);
            $step = StrategyOfficerStep::query()->where(['run_id' => $run->id, 'part' => $part, 'slot' => $slot, 'state' => StrategyOfficerStep::WAITING])->first();

            if ($step !== null) {
                $step->forceFill(['state' => StrategyOfficerStep::AT_WORK, 'why' => null, 'takes' => $step->takes + 1, 'begun_at' => now(), 'ended_at' => null])->save();
                $run->increment('takes');
            }

            return $step;
        });
    }

    /** One run is one day of the company. What the day before left waiting goes on in the new one. */
    private function runOfToday(LegalEntity $company, MandateToday $mandate, bool $somethingIsDue): ?StrategyOfficerRun
    {
        $today = $this->clock->today($company)->toDateString();
        $open = StrategyOfficerRun::query()->where('legal_entity_id', $company->id)->where('state', StrategyOfficerRun::OPEN)->first();

        if ($open !== null && $open->on_day->toDateString() === $today) {
            $open->mandate_id === $mandate->approved?->id || $open->forceFill(['mandate_id' => $mandate->approved?->id])->save();

            return $open;
        }

        $owed = $open === null ? 0 : StrategyOfficerStep::query()->where('run_id', $open->id)->whereIn('state', StrategyOfficerStep::OWED)->count();
        $open?->forceFill(['state' => StrategyOfficerRun::ENDED, 'ended_at' => now()])->save();

        if ($owed === 0 && ! $somethingIsDue) {
            return null;
        }

        $run = StrategyOfficerRun::query()->firstOrNew(['legal_entity_id' => $company->id, 'on_day' => $today]);
        $run->forceFill(['state' => StrategyOfficerRun::OPEN, 'ended_at' => null, 'stopped_by' => null, 'mandate_id' => $mandate->approved?->id])->save();

        if ($owed > 0) {
            StrategyOfficerStep::query()->where('run_id', $open->id)->whereIn('state', StrategyOfficerStep::OWED)
                // Only its day changes, so it waits no longer than it did.
                ->update(['run_id' => $run->id, 'updated_at' => DB::raw('updated_at')]);
        }

        return $run;
    }

    private function put(StrategyOfficerRun $run, string $part, string $slot, string $queue, string $dueOn): void
    {
        $its = ['legal_entity_id' => $run->legal_entity_id, 'part' => $part];
        $step = StrategyOfficerStep::query()->where($its)->where('slot', $slot)->first();

        if ($step === null) {
            // The same work for an earlier slot would only do the same twice. What somebody said yes to and nobody began is still allowed.
            $before = StrategyOfficerStep::query()->where($its)->whereIn('state', [StrategyOfficerStep::WAITING, StrategyOfficerStep::WAITS_FOR_A_YES]);
            $allowed = (clone $before)->whereNotNull('answered_by')->where('takes', 0)->first();
            $before->update(['state' => StrategyOfficerStep::LEFT_OUT, 'why' => Why::A_NEWER_ONE, 'ended_at' => now(), 'updated_at' => now()]);
            StrategyOfficerStep::query()->create([...$its,
                'run_id' => $run->id, 'slot' => $slot, 'duty' => Duties::of($part), 'queue' => $queue, 'state' => StrategyOfficerStep::WAITING,
                'due_on' => $dueOn, 'weight' => Duties::weightOf($part), 'needs' => Duties::needsOf($part),
                'answered_by' => $allowed?->answered_by, 'answered_at' => $allowed?->answered_at,
            ]);

            return;
        }

        $isOwedAgain = in_array($step->state, [StrategyOfficerStep::FAILED, StrategyOfficerStep::REFUSED], true)
            ? $step->ended_at === null || $step->ended_at->addMinutes(WorkTurns::AGAIN_AFTER_MINUTES)->isPast()
            : $step->state === StrategyOfficerStep::LEFT_OUT && in_array($step->why, Why::NOT_FOR_GOOD, true);

        if ($isOwedAgain) {
            $step->forceFill(['run_id' => $run->id, 'state' => StrategyOfficerStep::WAITING, 'why' => null, 'begun_at' => null, 'ended_at' => null])->save();
        }
    }

    /** What waits is judged by the mandate as it is now, and by who says yes to it now. */
    private function fitToTheMandate(StrategyOfficerRun $run, MandateToday $mandate): void
    {
        $waiting = StrategyOfficerStep::query()->where('run_id', $run->id)->whereIn('state', [StrategyOfficerStep::WAITING, StrategyOfficerStep::WAITS_FOR_A_YES])->with('answeredBy.role.permissions', 'answeredBy.permissionOverrides')->get();

        foreach ($mandate->hasEnded ? [] : $waiting as $step) {
            $said = $step->answeredBy;
            $saidYes = self::hasAYes($step);
            [$state, $why] = match ($mandate->modeOfPart($step->part)) {
                Terms::OFF => [StrategyOfficerStep::LEFT_OUT, Why::NOT_IN_THE_MANDATE],
                Terms::ASKS => $saidYes ? [StrategyOfficerStep::WAITING, $step->why] : [StrategyOfficerStep::WAITS_FOR_A_YES, $said === null ? null : Why::THE_YES_IS_GONE],
                default => [StrategyOfficerStep::WAITING, $step->state === StrategyOfficerStep::WAITING ? $step->why : null],
            };

            if ([$state, $why] !== [$step->state, $step->why]) {
                $step->forceFill(['state' => $state, 'why' => $why, 'ended_at' => $state === StrategyOfficerStep::LEFT_OUT ? now() : null])->save();
            }
        }
    }

    /** Somebody said yes to it who may still say it. */
    private static function hasAYes(StrategyOfficerStep $step): bool
    {
        return $step->answeredBy !== null && self::mayAnswer($step->answeredBy, (int) $step->legal_entity_id);
    }

    /** A step whose worker died: what it came to is taken over where it was written, and else it is owed again. */
    private function settleWhatWasCutOff(LegalEntity $company): void
    {
        $step = StrategyOfficerStep::query()->where('legal_entity_id', $company->id)->where('state', StrategyOfficerStep::AT_WORK)
            ->where('begun_at', '<', now()->subMinutes(WorkTurns::CUT_OFF_AFTER_MINUTES))->first();
        $step === null || $this->afterACut($step);
    }

    private function afterACut(StrategyOfficerStep $step): void
    {
        $turn = $this->turnOf((int) $step->legal_entity_id, $step->part, $step->slot);

        $turn?->state === WorkTurn::FINISHED && $turn->came_to !== null
            ? $this->came($step, $turn->came_to)
            : $this->end($step, StrategyOfficerStep::FAILED, Why::DID_NOT_FINISH);
    }

    /** The turn was not taken here: it was done before, stopped in the middle, or another worker has it. */
    private function wasNotTaken(StrategyOfficerStep $step, ?WorkTurn $turn): void
    {
        if ($turn?->state === WorkTurn::FINISHED && $turn->came_to !== null) {
            $this->came($step, $turn->came_to);

            return;
        }

        $wasStopped = $turn?->state === WorkTurn::FAILED && $turn->why === Turns::STOPPED;
        $isStopped = StrategyOfficerRun::query()->whereKey($step->run_id)->value('state') === StrategyOfficerRun::STOPPED;

        if ($isStopped) {
            $this->end($step, StrategyOfficerStep::LEFT_OUT, Why::STOPPED);

            return;
        }

        $this->leave($step, [
            'state' => StrategyOfficerStep::WAITING, 'begun_at' => null, 'ended_at' => null,
            'why' => $wasStopped || ! $this->switch->worksFor((int) $step->legal_entity_id) ? Why::PAUSED : Why::IS_TAKEN,
        ]);
        DB::transaction(function () use ($step): void {
            self::lock((int) $step->legal_entity_id);
            $run = StrategyOfficerRun::query()->whereKey($step->refresh()->run_id)->where('state', StrategyOfficerRun::OPEN)->first();
            // It may have been the mandate that ended it, and then it waits as that says now.
            $run === null || $this->fitToTheMandate($run, $this->mandates->of((int) $step->legal_entity_id));
        });
    }

    /** @param  array<string, mixed>  $told  what the piece said, as it is kept with its turn */
    private function came(StrategyOfficerStep $step, array $told): void
    {
        $this->end($step, match ($told['state'] ?? null) {
            TurnTold::DONE => StrategyOfficerStep::DONE,
            TurnTold::PARTLY => StrategyOfficerStep::PARTLY,
            TurnTold::REFUSED => StrategyOfficerStep::REFUSED,
            default => StrategyOfficerStep::NOTHING,
        }, null, ['did' => $told['did'] ?? [], 'could_not' => $told['could_not'] ?? [], 'counts' => (object) ($told['counts'] ?? [])]);
    }

    /** @param  array<string, mixed>  $with */
    private function end(StrategyOfficerStep $step, string $state, ?string $why, array $with = []): void
    {
        $this->leave($step, ['state' => $state, 'why' => $why, 'ended_at' => now(), ...array_map(static fn (array|object $one): string => json_encode($one, JSON_THROW_ON_ERROR), $with)]);
    }

    /**
     * Nobody is at it any more. The time that was spent at it is added to its day.
     *
     * @param  array<string, mixed>  $as
     */
    private function leave(StrategyOfficerStep $step, array $as): void
    {
        DB::transaction(static function () use ($step, $as): void {
            $held = StrategyOfficerStep::query()->whereKey($step->id)->where('state', StrategyOfficerStep::AT_WORK)->lockForUpdate()->first();

            if ($held !== null) {
                StrategyOfficerRun::query()->whereKey($held->run_id)->increment('seconds', self::secondsAt($held));
                StrategyOfficerStep::query()->whereKey($held->id)->update([...$as, 'updated_at' => now()]);
            }
        });
    }

    /** A worker that died was at it no longer than one may be. */
    private static function secondsAt(StrategyOfficerStep $step): int
    {
        return min(WorkTurns::CUT_OFF_AFTER_MINUTES * 60, (int) $step->begun_at?->diffInSeconds(now(), true));
    }

    private function turnOf(int $companyId, string $part, string $slot): ?WorkTurn
    {
        return WorkTurn::query()->where(Book::ofEntity($companyId)->columns())->where('what', $part)->where('slot', $slot)->first();
    }

    /** A slot that begins with a day is due on that day; any other is due today. */
    private function dayOf(string $slot, StrategyOfficerRun $run): string
    {
        $today = $run->on_day->toDateString();

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})(?!\d)/', $slot, $day) === 1 && checkdate((int) $day[2], (int) $day[3], (int) $day[1]) && $day[0] < $today ? $day[0] : $today;
    }

    private static function lock(int $companyId): void
    {
        StrategyCompany::query()->where('legal_entity_id', $companyId)->lockForUpdate()->first();
    }
}
