<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

/** What is known of the cases of some days before they are read: what could be told of them at all, and what is not among them. */
final readonly class Ahead
{
    /**
     * @param  list<string>  $seen  the steps a source or a book of the company could tell of. One that happened to nobody yet is among them: only what nobody records, or what others went past without a word of it, is not
     * @param  bool  $readsOlder  whether cases that are open since before all that is read are few enough to be read with the others
     * @param  bool  $showsAgain  whether somebody would tell that a step had failed or was done again. Where not, that nothing was is not known
     * @param  bool  $tellsEnd  whether a log says of steps that they were the last
     * @param  array<int, string>  $since  by source, the first day its log tells of
     * @param  list<string>  $zones  the zones the moments were told in
     * @param  array<string, int>  $besides  what is not among the cases or not sure of them, by a word of `enterprise_ops.not_whole`
     */
    public function __construct(public array $seen, public bool $readsOlder = true, public bool $showsAgain = false, public bool $tellsEnd = false, public array $since = [], public array $zones = [], public array $besides = []) {}
}
