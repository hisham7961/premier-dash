<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Center\InboxEntry;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;

/**
 * What waits for one reader just now, as the inbox has it: each thing once, without what they put off, and
 * what they can answer themselves first.
 */
final readonly class WhatWaits
{
    public function __construct(private Inbox $inbox) {}

    public function of(Knowledge $who, User $reader): WaitingNow
    {
        $told = $this->inbox->of($who->company, $reader);
        $all = array_map(static fn (InboxEntry $one): Waiting => new Waiting(
            $one->first->kind, $one->first->recordId, $one->first->title, $one->severity, $one->first->since, $one->first->link, $one->dueOn, $one->isTheirs,
        ), array_filter($told['entries'], static fn (InboxEntry $one): bool => $one->putOffUntil === null));

        usort($all, static fn (Waiting $a, Waiting $b): int => [! $a->isTheirs, BriefMaker::rank($a->severity), $a->dueOn ?? '9999', $a->since, $a->kind, $a->recordId]
            <=> [! $b->isTheirs, BriefMaker::rank($b->severity), $b->dueOn ?? '9999', $b->since, $b->kind, $b->recordId]);

        return new WaitingNow($all, $told['more'] !== [], $told['could_not_say']);
    }
}
