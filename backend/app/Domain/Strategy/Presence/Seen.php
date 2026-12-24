<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

/** How far a look at a site came. It decides what may be said to be no more: only what was looked at again. */
final readonly class Seen
{
    /**
     * @param  string  $round  of which looks
     * @param  string  $on  the day of those looks, which is not always today
     * @param  bool  $isWhole  everything the site shows was read, so that silence says something
     * @param  bool  $isThorough  no page that was asked for stayed unread, though there may be more of them
     * @param  list<string>|null  $kinds  what was looked for, each of it for sure, where that was not everything
     * @param  list<string>  $not  kinds of which these looks say nothing any more
     * @param  list<string>  $subjects  articles and rules that were seen on some page
     */
    public function __construct(
        public string $round,
        public string $on,
        public bool $isWhole = false,
        public bool $isThorough = false,
        public ?array $kinds = null,
        public array $not = [],
        public array $subjects = [],
    ) {}
}
