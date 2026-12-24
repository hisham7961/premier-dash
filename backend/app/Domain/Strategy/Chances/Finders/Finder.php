<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances\Finders;

use App\Domain\Strategy\Profile\Knowledge;
use Carbon\CarbonImmutable;

/**
 * Looks for opportunities in what stands: the engines of the product and what the parts of the center found. It
 * works nothing out that an engine works out already, fetches nothing and writes nothing.
 */
interface Finder
{
    /**
     * The questions it asks now, each by a lasting name. Each is asked, written down and tried again by itself.
     *
     * @return array<string, list<string>> with the permissions it takes to be told what came of it
     */
    public function questions(Knowledge $who): array;

    /**
     * @param  CarbonImmutable  $today  on the clock of the company
     * @param  string|null  $since  the day until which this question was last answered
     */
    public function ask(string $question, Knowledge $who, CarbonImmutable $today, ?string $since): Answer;
}
