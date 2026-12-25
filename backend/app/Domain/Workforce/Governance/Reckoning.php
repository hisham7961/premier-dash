<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

/** What a stop would do and what stands in its way, before anybody presses it. */
final readonly class Reckoning
{
    /**
     * @param  list<string>  $problems  why this person cannot place it; keys of `workforce_gov.problems`
     * @param  list<string>  $warnings  what has to be confirmed first; keys of `workforce_gov.warnings`
     * @param  array{running: int, waiting: int, employees: int, offices: int}  $work
     * @param  list<string>  $goesOn  keys of `workforce_gov.goes_on`
     * @param  list<string>  $cannot  what no stop brings back; keys of `workforce_gov.cannot`
     */
    public function __construct(public array $problems, public array $warnings, public array $work, public array $goesOn, public array $cannot) {}
}
