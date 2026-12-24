<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyResearchRun;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Carries on the research that had to stop: a budget that was used up, a pause, a worker that was killed. */
final readonly class GoesOnLooking implements TakesATurn
{
    public function __construct(private ResearchRuns $runs, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.look.runs';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $this->waiting($company)->exists() ? $now->format('Y-m-d\TH') : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        [$ended, $left] = [0, 0];

        foreach ($this->waiting($turn->company)->with('askedBy')->orderBy('id')->limit(10)->get() as $run) {
            if (! $turn->hasTimeLeft()) {
                $left++;

                continue;
            }

            in_array($this->runs->carryOn($run, $who, $turn->until)->state, StrategyResearchRun::OPEN, true) ? $left++ : $ended++;
        }

        return new TurnTold(match (true) {
            $left > 0 => TurnTold::PARTLY,
            $ended > 0 => TurnTold::DONE,
            default => TurnTold::NOTHING,
        }, $ended === 0 ? [] : [Said::of('strategy_look.turn.runs_ended', ['count' => $ended])], $left === 0 ? [] : [Said::of('strategy_look.turn.runs_left', ['count' => $left])], ['ended' => $ended, 'left' => $left]);
    }

    /** @return Builder<StrategyResearchRun> */
    private function waiting(LegalEntity $company): Builder
    {
        return StrategyResearchRun::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where(static fn (Builder $any): Builder => $any
            ->where(static fn (Builder $rests): Builder => $rests->where('state', StrategyResearchRun::PAUSED)->where('again_at', '<=', now()))
            // Nobody has touched it for longer than a worker is given.
            ->orWhere(static fn (Builder $lost): Builder => $lost->whereIn('state', [StrategyResearchRun::WAITING, StrategyResearchRun::RUNNING])->where('updated_at', '<', now()->subMinutes(30))));
    }
}
