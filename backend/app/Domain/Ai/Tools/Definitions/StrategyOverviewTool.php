<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\EntityClock;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\User;

/** How one company stands, as every part of the strategic center tells it. */
final class StrategyOverviewTool extends StrategyTool
{
    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly iterable $parts, private readonly EntityClock $clock)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_overview';
    }

    public function purpose(): string
    {
        return 'How the company stands: one line from every part of its strategic center, with a state (act, watch, not known, good). Call this first for a broad question. A line that is not known says why: report that as not known, never as fine.';
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $today = $this->clock->today($who->company);
        $ask = new TowerAsk($who, $reader, DateRange::of($today->subDays(29)->toDateString(), $today->toDateString()));

        foreach ($this->parts as $part) {
            $cards = $this->inTurn->orElse($who->company, $reader, static fn (): array => $part->cards($ask), static fn (): null => null);
            $cards === null && $lines->failed();

            foreach ($cards ?? [] as $card) {
                /** @var TowerCard $card */
                $lines->add($card->title, $card->said, state: Said::of('strategy_cso.tools.states.'.$card->state), on: $card->asOf, link: $card->link);
            }
        }
    }
}
