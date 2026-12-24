<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** Lays what came in beside what was agreed, for every opportunity that is under way. */
final readonly class FollowsChances implements TakesATurn
{
    public const NAME = 'strategy.chances.follow';

    private const FROM_HOUR = 6;

    public function __construct(private FollowUp $follow, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function queue(): string
    {
        return 'strategy';
    }

    /** Several times a day: books that were late in the morning are read by the evening. */
    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour < self::FROM_HOUR || $this->followed($company)->doesntExist() ? null : $now->toDateString().'.'.intdiv($now->hour, 6);
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        $isWhole = true;

        foreach ($this->followed($turn->company)->orderBy('id')->lazyById(100) as $one) {
            if (! $turn->hasTimeLeft()) {
                $isWhole = false;

                break;
            }

            try {
                $this->follow->read($who, $one);
            } catch (Throwable $e) {
                report($e);
                $isWhole = false;
            }
        }

        return new TurnTold($isWhole ? TurnTold::DONE : TurnTold::PARTLY, [Said::of('strategy_chances.turn.followed')], $isWhole ? [] : [Said::of('strategy_chances.turn.not_all_read')]);
    }

    /** @return Builder<StrategyOpportunity> */
    private function followed(LegalEntity $company): Builder
    {
        return StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->whereIn('stage', FollowUp::FOLLOWED);
    }
}
