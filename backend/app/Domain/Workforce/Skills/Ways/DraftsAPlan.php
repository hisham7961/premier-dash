<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Strategy\Planning\PlanFromQuestion;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;

/** A wish with a number in it, made into a draft of a plan by the planning of the strategic center. */
final readonly class DraftsAPlan extends ForOneCompany
{
    public function takes(): array
    {
        return [
            'question' => Fields::words(300, 5), 'name' => Fields::words(200, 3), 'metric' => Fields::words(80), 'over' => Fields::words(20),
            'how' => Fields::oneOf(['times', 'percent', 'value']), 'by' => ['type' => 'string', 'pattern' => '^-?\d{1,14}(\.\d{1,6})?$'], 'until' => Fields::day(),
        ];
    }

    public function requires(): array
    {
        return ['question', 'metric', 'over', 'how', 'by', 'until'];
    }

    protected function leave(Knowledge $who, SkillCall $call, Reading $reading, Part $part): array
    {
        [$draft, $problems] = app(PlanFromQuestion::class)->make($who, ['language' => $reading->language] + array_intersect_key($call->input, $this->takes()), $call->for->user);

        if ($draft === null) {
            return $problems;
        }

        $reading->made('strategy_plan', (int) $draft->strategy_plan_id);
        $reading->source('strategy_plan', (int) $draft->strategy_plan_id, (string) $draft->name);

        return [];
    }
}
