<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Parts;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;

/**
 * Leaves something behind for one company, through the desk of the strategic center that keeps such records: a draft or
 * a study, which people go on with there. In an office of several the company has to be named.
 */
abstract readonly class ForOneCompany implements Way
{
    /** @return list<string> what the desk says stands in the way, or none */
    abstract protected function leave(Knowledge $who, SkillCall $call, Reading $reading, Part $part): array;

    public function gives(): array
    {
        return ['figures' => [], 'tables' => []];
    }

    public function named(): string
    {
        return 'desk '.class_basename(static::class);
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        if (! isset($call->input['company']) && count($call->for->office->companyIds()) > 1) {
            throw new NotWithout('company');
        }

        return app(Parts::class)->eachCompany($call, function (Part $part) use ($call, $reading): void {
            if (! app(StrategySwitch::class)->isOnFor($part->company)) {
                $reading->without($part, SkillResult::REFUSED, 'strategy_is_off');

                return;
            }

            $problems = $this->leave(app(CompanyKnowledge::class)->of($part->company), $call, $reading, $part);

            foreach ($problems as $problem) {
                $reading->unknown('desk:'.$problem);
            }

            if ($problems !== []) {
                $reading->without($part, SkillResult::REFUSED, 'the_desk_refused');
            }
        });
    }
}
