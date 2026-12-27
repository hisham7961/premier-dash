<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce\Audit;

/** One question of the audit: what it could look at, and what it found. One that could not look has found nothing out, and says why. */
final readonly class Looked
{
    /**
     * @param  int  $looked  how many articles, stores or codes had enough to be judged
     * @param  int  $least  how many orders or sides one needs before anything is said of it
     * @param  list<Finding>  $findings  the heaviest first
     * @param  ?string  $why  a word, where it could not look or only at a part
     */
    public function __construct(public string $kind, public int $looked, public int $least, public array $findings = [], public ?string $why = null) {}

    public function couldLook(): bool
    {
        return $this->looked > 0;
    }
}
