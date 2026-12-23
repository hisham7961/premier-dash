<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

/** Everything a model is told in order to word one clause. There is nothing else to tell it. */
final readonly class ClauseAsked
{
    /**
     * @param  string  $contract  the kind of contract, in words
     * @param  string  $heading  what the clause is about
     * @param  string  $says  what somebody asked it to say
     * @param  list<string>  $languages
     */
    public function __construct(
        public string $contract,
        public string $heading,
        public string $says,
        public array $languages,
    ) {}
}
