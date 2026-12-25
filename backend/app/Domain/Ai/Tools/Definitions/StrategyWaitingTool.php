<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Center\InboxEntry;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Guard\IncidentBook;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;

/** What waits for an answer in the strategic center of one company. */
final class StrategyWaitingTool extends StrategyTool
{
    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly Inbox $inbox)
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
        // As the inbox has it, each thing once, so that the assistant and the pages count alike.
        $told = $this->inbox->of($who->company, $reader);
        $now = array_filter($told['entries'], static fn (InboxEntry $one): bool => $one->putOffUntil === null);
        $lines->failed($told['could_not_say']);
        $lines->thereIsMore($told['more'] !== []);
        $lines->count('waiting', count($now));
        $lines->count('waiting_for_you', count(array_filter($now, static fn (InboxEntry $one): bool => $one->isTheirs)));
        $lines->count('put_off', count($told['entries']) - count($now));

        foreach ($now as $one) {
            $lines->add($one->first->title, state: IncidentBook::severitySaid($one->severity), on: $one->dueOn ?? substr($one->first->since, 0, 10), link: $one->first->link, record: [str_replace('.', '_', $one->first->kind), $one->first->recordId]);
        }
    }
}
