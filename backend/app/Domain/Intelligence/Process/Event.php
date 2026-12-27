<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

/** One step of one case, as somebody told it: what was done and when, by the clock of the world. */
final readonly class Event
{
    /**
     * @param  ?int  $at  seconds since 1970, or null where nobody told when. Of a step of which only the day is known, the beginning of that day where the company is
     * @param  bool  $isOfADay  only the day is known, so that no hours are told of it
     * @param  ?string  $cost  what this step cost, a decimal, with its currency
     * @param  ?bool  $isEnd  the source says that nothing follows any more
     * @param  list<string>  $traits  what is known of the case besides, `carrier:invented_post`: only ever compared, never told as a reason
     * @param  bool  $showsAgain  whoever tells the case would have told if a step was done again or had failed. Where not, that nothing was is not known
     * @param  bool  $isStillGoing  the record itself says that something of the case is to come: it has not ended, whatever steps it has
     */
    public function __construct(
        public string $case,
        public string $activity,
        public ?int $at,
        public bool $isOfADay = false,
        public ?string $team = null,
        public ?string $cost = null,
        public ?string $currency = null,
        public ?bool $isEnd = null,
        public array $traits = [],
        public bool $showsAgain = true,
        public bool $isStillGoing = false,
    ) {}
}
