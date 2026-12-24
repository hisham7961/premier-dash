<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Approval;

use App\Domain\Money\Money;
use App\Domain\Strategy\Board\Packet;
use App\Models\User;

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
     * @param  list<array{said: array<string, mixed>, needs: list<string>}>  $toKnow  what has to be read before the yes: kept sentences, each with what its reader has to hold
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
        public array $toKnow = [],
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
            // Only where there is something, so that what others signed stays what it was.
            ...($this->toKnow === [] ? [] : ['to_know' => $this->toKnow]),
        ];
    }

    /**
     * What was signed, less the sentences that rest on what this reader may not see. The digest stays that of the whole.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function shownTo(User $reader, ?int $company, array $payload): array
    {
        $open = array_values(array_filter($payload['to_know'] ?? [], static fn (array $one): bool => $company !== null && Packet::mayRead($reader, $company, $one['needs'])));

        return isset($payload['to_know']) ? [...$payload, 'to_know' => $open, ...(count($open) === count($payload['to_know']) ? [] : ['to_know_withheld' => true])] : $payload;
    }
}
