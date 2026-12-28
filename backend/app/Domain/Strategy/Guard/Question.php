<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

/** One question a guardian asks, and what an answer to it is to the company. */
final readonly class Question
{
    /**
     * @param  string  $cause  what two findings have to share to be one incident
     * @param  string|null  $why  what is laid beside it, one of `WhyItMoved`
     * @param  list<string>  $sources  what has to be read for the question to mean anything
     * @param  string|null  $badWhen  the way the figure has to go to be trouble; the other way is good news
     * @param  string|null  $of  what its subject is a member of
     * @param  string|null  $ahead  the limit that is the horizon of the guardian
     * @param  bool  $forEach  whether each subject is an incident of its own
     * @param  bool  $isConnected  asked of what connected sources tell of a company, and not of its books
     * @param  bool  $tellsTheWhole  whether it tells all of a matter that others see a part of
     * @param  bool  $isHeldAgainstBefore  whether its answer is wrong where nothing is known of the days before
     * @param  int  $restsOnDays  how many days up to the last one it rests on, where that may be more than those asked about and as many before
     * @param  array{0: string, 1: string}|null  $joins  the guardian and the cause whose incident this is a part of, where several see one matter
     */
    public function __construct(
        public string $key,
        public string $guardian,
        public string $cause,
        public string $ways,
        public ?string $why = null,
        public array $sources = [],
        public ?string $badWhen = null,
        public ?string $of = null,
        public ?string $ahead = null,
        public bool $forEach = true,
        public bool $isAChance = false,
        public bool $mayBeCritical = false,
        public ?string $engine = null,
        public bool $isConnected = false,
        public ?array $joins = null,
        public bool $tellsTheWhole = false,
        public bool $isHeldAgainstBefore = false,
        public int $restsOnDays = 0,
    ) {}

    /** Whose matter it is, so that whoever else sees it finds the same incident. */
    public function owner(): string
    {
        return $this->joins[0] ?? $this->guardian;
    }
}
