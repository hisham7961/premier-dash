<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;

/** A question another part of the center thinks somebody has to answer. */
final readonly class Proposal
{
    /**
     * @param  string  $kind  one of `StrategyDecision::KINDS`
     * @param  string  $severity  one of `Severity::ALL`
     * @param  string  $origin  what it is about and lasting, `markets.opportunity:12`. The same one is one question
     * @param  list<array<string, mixed>>  $options  as they are written on a version, without the one that changes nothing
     * @param  list<string>  $needs  permissions its reader has to hold
     */
    public function __construct(
        public string $kind,
        public Said $asked,
        public string $severity,
        public string $origin,
        public ?string $link = null,
        public ?string $decideBy = null,
        public array $options = [],
        public array $needs = [],
    ) {}
}
