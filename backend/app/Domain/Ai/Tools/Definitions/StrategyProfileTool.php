<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Models\User;

/** What is known of one company, and where each of it comes from. */
final class StrategyProfileTool extends StrategyTool
{
    public function key(): string
    {
        return 'strategy_profile';
    }

    public function purpose(): string
    {
        return 'What is known of the company: activities, brands, offers, markets, goals, limits, exclusions, and what is missing or in conflict. Each statement says how well it is founded. A gap is something nobody wrote down: say that it is missing, never fill it.';
    }

    protected function takes(): array
    {
        return ['section' => ['type' => 'string', 'enum' => Section::ALL, 'description' => 'One part of it. All of them if it is left out.']];
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $asked = self::choice($arguments, 'section', Section::ALL);
        $seen = $who->without($reader);
        $lines->holdBack($seen->withheld !== []);

        foreach ($asked === null ? Section::ALL : [$asked] as $section) {
            foreach ($seen->section($section) as $one) {
                $name = $one->name('en') ?? $one->name('ar') ?? (is_scalar($one->value) ? (string) $one->value : $one->key);
                $lines->name('named', $one->key, $name);
                $lines->add($name, Said::of('strategy_core.sections.'.$section), Kinds::RECORDED, Said::of('strategy_core.standing.'.$one->standing), $one->on, '/strategy/knowledge');
            }
        }

        foreach ($seen->gaps() as $gap) {
            if ($asked === null || $gap->section === $asked) {
                $lines->say($gap->said());
            }
        }
    }
}
