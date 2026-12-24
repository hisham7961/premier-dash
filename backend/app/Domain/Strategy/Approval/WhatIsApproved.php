<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Approval;

use App\Domain\Money\Money;

/**
 * What a yes in the strategic center is given to. Every request there is made of these, so that whoever is
 * asked reads the same things in the same words whatever it is about.
 */
final readonly class WhatIsApproved
{
    /**
     * @param  string  $title  what the record is called
     * @param  int  $version  of the record
     * @param  string  $contentDigest  over everything the record says, so that a change of any of it is another request
     * @param  Money|null  $budget  what it may cost at the most, where it costs anything
     * @param  list<string>  $assumptions  as they are written on the record
     * @param  int|null  $responsibleId  the person who answers for it
     * @param  string|null  $until  the day it stops holding
     * @param  string|null  $scope  how far it reaches: a market, a stage, a month
     */
    public function __construct(
        public string $title,
        public int $version,
        public string $contentDigest,
        public ?Money $budget = null,
        public array $assumptions = [],
        public ?int $responsibleId = null,
        public ?string $until = null,
        public ?string $scope = null,
    ) {}

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'title' => $this->title,
            'version' => $this->version,
            'scope' => $this->scope,
            'budget' => $this->budget?->toDecimalString(),
            'currency' => $this->budget?->currency,
            'assumptions' => $this->assumptions,
            'responsible_id' => $this->responsibleId,
            'until' => $this->until,
            'content' => $this->contentDigest,
        ];
    }
}
