<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Strategy\Contracts\Waiting;

/** One thing that waits, whoever told of it, with what this reader did about it. */
final readonly class InboxEntry
{
    /**
     * @param  list<Waiting>  $also  what other parts say about the same thing
     * @param  string|null  $putOffUntil  only while it is put off
     * @param  list<string>  $moreBehind  the kinds of which others wait behind this one that were not told
     */
    public function __construct(
        public Waiting $first,
        public array $also,
        public string $severity,
        public ?string $dueOn,
        public bool $isOverdue,
        public bool $isTheirs,
        public ?string $seenAt,
        public ?string $putOffUntil,
        public ?string $note,
        public array $moreBehind = [],
    ) {}
}
