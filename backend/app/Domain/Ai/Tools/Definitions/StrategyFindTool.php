<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;

/** Where something stands in the strategic center of one company. */
final class StrategyFindTool extends StrategyTool
{
    private const OF_EACH = 5;

    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly iterable $parts)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_find';
    }

    public function purpose(): string
    {
        return 'Finds records of the strategic center by a name or a word: competitors, markets, opportunities, plans, decisions, sources. Returns what each is and its page. Use it when the question names something.';
    }

    protected function takes(): array
    {
        return ['words' => ['type' => 'string', 'description' => 'The name or word to look for.']];
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $words = is_string($arguments['words'] ?? null) ? trim($arguments['words']) : '';

        if (mb_strlen($words) < 2) {
            throw ToolRefused::badArguments('words has to hold at least two letters.');
        }

        foreach ($this->parts as $part) {
            $found = $this->inTurn->orElse($who->company, $reader, static fn (): array => $part->find($who->company, $reader, $words, self::OF_EACH + 1), static fn (): null => null);
            $found === null && $lines->failed();

            foreach ($lines->firstOf(collect($found ?? []), self::OF_EACH) as $one) {
                $lines->name('named', $one->kind.':'.$one->id, $one->title);
                $lines->add($one->title, $one->about, link: $one->link, record: [str_replace('.', '_', $one->kind), $one->id]);
            }
        }
    }
}
