<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Guard\IncidentBook;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;

/** What waits for an answer in the strategic center of one company. */
final class StrategyWaitingTool extends StrategyTool
{
    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly iterable $parts)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_waiting';
    }

    public function purpose(): string
    {
        return 'What waits for an answer or a decision in the strategic center of the company, with how pressing it is, since when and until when. This covers approvals, decisions, incidents, tasks and advice that nobody took up yet.';
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $all = [];

        foreach ($this->parts as $part) {
            $waiting = $this->inTurn->orElse($who->company, $reader, static fn (): array => $part->waiting($who->company, $reader), static fn (): null => null);
            $waiting === null ? $lines->failed() : $all = [...$all, ...$waiting];
        }

        usort($all, static fn (Waiting $a, Waiting $b): int => [array_search($a->severity, Severity::ALL, true), $a->dueOn ?? '9999', $a->since] <=> [array_search($b->severity, Severity::ALL, true), $b->dueOn ?? '9999', $b->since]);
        $lines->count('waiting', count($all));
        $lines->count('waiting_for_you', count(array_filter($all, static fn (Waiting $one): bool => $one->isTheirs)));

        foreach ($all as $one) {
            $lines->add($one->title, state: IncidentBook::severitySaid($one->severity), on: $one->dueOn ?? substr($one->since, 0, 10), link: $one->link, record: [str_replace('.', '_', $one->kind), $one->recordId]);
        }
    }
}
