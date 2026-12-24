<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances\Finders;

use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;

/** Something that was seen, on its way to the opportunity it speaks for. */
final readonly class Sign
{
    /**
     * @param  string  $finder  which question found it
     * @param  string  $idea  what could be done about it. Signs with one idea about one subject speak for one opportunity
     * @param  string  $subject  lasting: `product:12`, `customer:7`, `/strategy/gaps?gap=3`
     * @param  array{en: string, ar: string}  $title  what the opportunity is called
     * @param  array{en: string, ar: string}  $titled  what was seen, in one line
     * @param  array{en: string, ar: string}  $told
     * @param  array{en: string, ar: string}|null  $method
     * @param  array<string, mixed>  $figures
     * @param  string|null  $size  how large it is as a decimal, in what its finder counts in. Only signs of one finder are compared
     * @param  string  $strength  one of `StrategyOpportunitySign::STRENGTHS`
     * @param  list<array{en: string, ar: string}>  $limitations
     * @param  array{0: string, 1: string}|null  $days  the days it was seen over
     * @param  list<int>  $productIds  of our own products
     * @param  list<int>  $evidenceIds  of `strategy_evidence`, where another part keeps it already
     * @param  list<int>  $companyIds
     * @param  list<string>  $needs  permissions its reader has to hold
     * @param  array{id: string, name: string}|null  $largestCustomer  who brought most of what grew, told only to whoever may read customers
     */
    public function __construct(
        public string $finder,
        public string $type,
        public string $scope,
        public string $idea,
        public string $subject,
        public array $title,
        public array $titled,
        public array $told,
        public ?array $method = null,
        public array $figures = [],
        public ?string $size = null,
        public string $strength = 'fair',
        public array $limitations = [],
        public ?array $days = null,
        public ?CarbonImmutable $asOf = null,
        public ?string $link = null,
        public ?string $country = null,
        public array $productIds = [],
        public ?int $partyId = null,
        public array $evidenceIds = [],
        public array $companyIds = [],
        public array $needs = [],
        public ?Said $firstStep = null,
        public ?array $largestCustomer = null,
    ) {}

    /** The same of whoever counts for its party by now, where that one was joined with another since this was found. */
    public function ofWhoCounts(int $party): self
    {
        return $party === $this->partyId ? $this : new self(...[...get_object_vars($this), 'partyId' => $party, 'subject' => $this->subject === 'party:'.$this->partyId ? 'party:'.$party : $this->subject]);
    }

    /** One opportunity for one thing that could be done about one subject. */
    public function key(int $company): string
    {
        return self::keyOf($company, $this->idea, $this->subject);
    }

    public static function keyOf(int $company, string $idea, string $subject): string
    {
        return hash('sha256', implode('|', [$company, $idea, $subject]));
    }

    /**
     * What has to be different for this to be another sign. The days move each morning and the figure with them, so
     * one that hardly moved is the same sign seen again.
     */
    public function digest(): string
    {
        return hash('sha256', implode('|', [
            $this->finder, $this->strength, $this->size === null ? json_encode($this->titled, JSON_THROW_ON_ERROR) : (bccomp($this->size, '10', 4) < 0 ? 'of one: '.bcdiv($this->size, '1', 0) : bcdiv($this->size, '10', 0)),
        ]));
    }
}
