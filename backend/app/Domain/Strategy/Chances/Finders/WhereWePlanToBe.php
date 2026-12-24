<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances\Finders;

use App\Domain\Strategy\Chances\ChanceType;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOpportunitySign;
use Carbon\CarbonImmutable;

/** Markets the approved profile says the company wants to be in and is not in yet. */
final class WhereWePlanToBe implements Finder
{
    public function questions(Knowledge $who): array
    {
        return ['planned_markets' => array_values(array_unique(array_merge([], ...array_map(static fn ($one): array => $one->needs, $who->markets()))))];
    }

    public function ask(string $question, Knowledge $who, CarbonImmutable $today, ?string $since): Answer
    {
        if (! $who->isWritten()) {
            return Answer::none(Answer::UNAVAILABLE, Said::of('strategy_chances.looked.no_profile'));
        }

        $signs = [];

        foreach ($who->markets() as $one) {
            $country = is_array($one->value) ? ($one->value['country'] ?? null) : null;

            if ($country === null || ($one->value['state'] ?? null) !== 'planned') {
                continue;
            }

            $name = ['en' => $one->value['name'] ?? $country, 'ar' => $one->value['name_ar'] ?? $one->value['name'] ?? $country];
            $in = static fn (string $line): array => ['en' => ($said = Said::of('strategy_chances.'.$line, ['name' => $name]))->in('en'), 'ar' => $said->in('ar')];
            $signs[] = new Sign(
                'planned_markets', ChanceType::MARKET, 'market', 'enter_market', 'market:'.$country, $in('ideas.enter_market'), $in('planned.titled'), $in('planned.told'), $in('planned.method'),
                strength: StrategyOpportunitySign::FAIR, days: [$today->toDateString(), $today->toDateString()], country: $country, evidenceIds: $one->evidenceIds, needs: $one->needs,
                firstStep: Said::of('strategy_chances.first_steps.enter_market'),
            );
        }

        return Answer::of($signs, $today->toDateString());
    }
}
