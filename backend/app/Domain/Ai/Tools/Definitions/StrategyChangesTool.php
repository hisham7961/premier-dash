<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\EntityClock;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Guard\IncidentBook;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\User;

/** What happened over some days, as every part of the center tells it for a brief. */
final class StrategyChangesTool extends StrategyTool
{
    private const MOST_DAYS = 90;

    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly iterable $parts, private readonly EntityClock $clock)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_changes';
    }

    public function purpose(): string
    {
        return 'What happened in the last days in everything the strategic center follows: competitors, markets, opportunities, plans, incidents, research, digital presence, decisions. "Nothing changed" is only said by a part that read everything it follows.';
    }

    protected function takes(): array
    {
        return ['days' => ['type' => 'integer', 'description' => 'How many days back, up to '.self::MOST_DAYS.'. 30 if it is left out.']];
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $days = min(self::MOST_DAYS, max(1, (int) ($arguments['days'] ?? 30)));
        $today = $this->clock->today($who->company);
        $ask = new BriefAsk($who, DateRange::of($today->subDays($days - 1)->toDateString(), $today->toDateString()), $reader);

        foreach ($this->parts as $part) {
            $said = $this->inTurn->orElse($who->company, $reader, static fn (): array => [$part->part($ask)], static fn (): null => null);

            if ($said === null || $said[0] === null) {
                $said === null ? $lines->failed() : null;

                continue;
            }

            if ($said[0]->nothingChanged) {
                $lines->add($said[0]->title, Said::of('strategy_cso.tools.nothing_changed'));
            }

            foreach ($said[0]->facts as $fact) {
                $lines->add($said[0]->title, $fact->said, state: IncidentBook::severitySaid($fact->severity), on: $fact->on, link: $fact->link);
            }
        }
    }
}
