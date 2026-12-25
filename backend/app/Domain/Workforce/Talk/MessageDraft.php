<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Legal\Work\Assignee;
use App\Models\WorkforceMessage;

/** A message as somebody wants to send it. Who sends it, and in which office, comes from whoever acts and never from here. */
final readonly class MessageDraft
{
    /**
     * @param  string  $kind  one of {@see WorkforceMessage::KINDS}
     * @param  array{0: string, 1: int}  $about  a key of {@see WorkforceMessage::ABOUT} and its number
     * @param  Assignee|null  $to  nobody named: it stands with the work, for whoever looks there
     * @param  list<array{kind: string, id: int}>  $refs  {@see WhatItPointsTo::KINDS}
     * @param  list<int>  $mentions  people of the office by their number
     * @param  string|null  $dueOn  of a request: the day it is asked for
     * @param  string|null  $expects  of a request: what is to come out
     * @param  string|null  $key  of the click it came with: twice the same one is one message
     */
    public function __construct(
        public string $kind,
        public string $words,
        public array $about,
        public ?Assignee $to = null,
        public array $refs = [],
        public array $mentions = [],
        public ?int $answers = null,
        public ?string $dueOn = null,
        public ?string $expects = null,
        public ?string $key = null,
    ) {}
}
