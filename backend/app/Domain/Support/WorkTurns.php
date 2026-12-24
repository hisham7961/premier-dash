<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * What stops one turn of unattended work from being done twice, and what is known of it afterwards.
 *
 * For any work that comes round and any company it is done for. A turn is named by what is done, by whom it is
 * done for, by what it is about where that is less than the whole company, and by its slot: a day, a week or
 * whatever the caller calls one time of it. The database decides who has it and no look beforehand.
 *
 * A turn that failed or was cut off is taken up again, after a while and a few times. The passes over the law
 * keep their own record, `LegalMonitoringRun`.
 */
final class WorkTurns
{
    /** A turn still marked as running after this long was cut off. A caller whose work takes longer says so. */
    public const CUT_OFF_AFTER_MINUTES = 30;

    /** What failed is left alone for this long: its reason seldom goes away within the minute. */
    public const AGAIN_AFTER_MINUTES = 10;

    /** How often one turn is taken at most. */
    public const TAKEN_AT_MOST = 3;

    private const DID_NOT_FINISH = 'it_did_not_finish';

    /**
     * Take the turn, or null where somebody has it, had it, or it was tried often enough.
     *
     * @param  ?CarbonImmutable  $dueAt  when it was due, where that is worth telling
     */
    public function claim(
        string $what,
        WhoseBooks $whose,
        string $slot,
        string $about = '',
        ?CarbonImmutable $dueAt = null,
        int $cutOffAfterMinutes = self::CUT_OFF_AFTER_MINUTES,
    ): ?WorkTurn {
        $now = CarbonImmutable::now();
        $key = [...$whose->columns(), 'what' => $what, 'about' => $about, 'slot' => $slot];

        // One statement: of two that begin together one writes the row and the other writes none.
        $isNew = WorkTurn::query()->insertOrIgnore([
            ...$key, 'state' => WorkTurn::RUNNING, 'takes' => 1, 'due_at' => $dueAt?->setTimezone((string) config('app.timezone')), 'taken_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]) === 1;

        if (! $isNew) {
            $taken = $this->turn($what, $whose, $slot, $about)
                ->where('takes', '<', self::TAKEN_AT_MOST)
                ->where(static fn (Builder $either): Builder => $either
                    ->where(static fn (Builder $ended): Builder => $ended
                        ->whereIn('state', [WorkTurn::FAILED, WorkTurn::REFUSED])
                        ->where('ended_at', '<=', $now->subMinutes(self::AGAIN_AFTER_MINUTES)))
                    ->orWhere(static fn (Builder $cut): Builder => $cut
                        ->where('state', WorkTurn::RUNNING)
                        ->where('taken_at', '<', $now->subMinutes($cutOffAfterMinutes))))
                ->increment('takes', 1, ['state' => WorkTurn::RUNNING, 'why' => null, 'taken_at' => $now, 'ended_at' => null, 'updated_at' => $now]);

            if ($taken !== 1) {
                // Cut off the last time it could be taken: nobody takes it up again, so this is how it ended.
                $this->turn($what, $whose, $slot, $about)->where('state', WorkTurn::RUNNING)
                    ->where('takes', '>=', self::TAKEN_AT_MOST)->where('taken_at', '<', $now->subMinutes($cutOffAfterMinutes))
                    ->update(['state' => WorkTurn::FAILED, 'why' => self::DID_NOT_FINISH, 'ended_at' => $now, 'updated_at' => $now]);

                return null;
            }
        }

        return $this->turn($what, $whose, $slot, $about)->first();
    }

    /**
     * It was done, and this is what came of it: counts and reasons, and no figure of the company.
     *
     * @param  array<string, mixed>  $cameTo
     */
    public function finish(WorkTurn $turn, array $cameTo = []): bool
    {
        return $this->end($turn, WorkTurn::FINISHED, null, $cameTo);
    }

    public function fail(WorkTurn $turn, string $why = self::DID_NOT_FINISH): bool
    {
        return $this->end($turn, WorkTurn::FAILED, $why);
    }

    /** It was not allowed to run. */
    public function refuse(WorkTurn $turn, string $why): bool
    {
        return $this->end($turn, WorkTurn::REFUSED, $why);
    }

    /**
     * Do this once for the slot and keep what came of it. Null where the turn was not to be had.
     *
     * @param  Closure(WorkTurn): array<string, mixed>  $work
     */
    public function once(string $what, WhoseBooks $whose, string $slot, Closure $work, string $about = '', ?CarbonImmutable $dueAt = null): ?WorkTurn
    {
        $turn = $this->claim($what, $whose, $slot, $about, $dueAt);

        if ($turn === null) {
            return null;
        }

        try {
            $this->finish($turn, $work($turn));
        } catch (Throwable $e) {
            $this->fail($turn);

            throw $e;
        }

        return $turn;
    }

    /** Close the record of a turn whose worker was killed before it could. For `failed()` of a job. */
    public function wasCutOff(string $what, WhoseBooks $whose, string $slot, string $about = ''): void
    {
        $turn = $this->turn($what, $whose, $slot, $about)->where('state', WorkTurn::RUNNING)->first();

        if ($turn instanceof WorkTurn) {
            $this->fail($turn);
        }
    }

    /** The last turn of this work that is over, whatever came of it. Null where none ever was. */
    public function last(string $what, WhoseBooks $whose, string $about = ''): ?WorkTurn
    {
        return $whose->narrow(WorkTurn::query()->withoutCompanyScope())->where('what', $what)->where('about', $about)->whereNotNull('ended_at')->orderByDesc('taken_at')->orderByDesc('id')->first();
    }

    /**
     * Only by whoever has it. A worker that was taken for dead and comes back late finds that somebody else
     * took the turn, and does not write over what they made of it.
     *
     * @param  array<string, mixed>|null  $cameTo
     */
    private function end(WorkTurn $turn, string $state, ?string $why, ?array $cameTo = null): bool
    {
        $now = CarbonImmutable::now();
        $ended = WorkTurn::query()->withoutCompanyScope()
            ->whereKey($turn->id)
            ->where('state', WorkTurn::RUNNING)
            ->where('takes', $turn->takes)
            ->update([
                'state' => $state, 'why' => $why === null ? null : mb_substr($why, 0, 96), 'ended_at' => $now, 'updated_at' => $now,
                'came_to' => $cameTo === null ? null : json_encode($cameTo, JSON_THROW_ON_ERROR),
            ]) === 1;

        if ($ended) {
            $turn->forceFill(['state' => $state, 'why' => $why, 'ended_at' => $now, 'came_to' => $cameTo])->syncOriginal();
        }

        return $ended;
    }

    /**
     * Past the scope, and always with whose it is: a schedule takes turns as nobody, and says for whom.
     *
     * @return Builder<WorkTurn>
     */
    private function turn(string $what, WhoseBooks $whose, string $slot, string $about): Builder
    {
        return $whose->narrow(WorkTurn::query()->withoutCompanyScope())->where('what', $what)->where('about', $about)->where('slot', $slot);
    }
}
