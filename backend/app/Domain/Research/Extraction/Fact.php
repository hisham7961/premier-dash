<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Observation;

/**
 * One fact while a page is being read, before it has a row: {@see Observation} is what it becomes.
 *
 * Facts of one `item` are about the same thing. A fact that could be read in two ways is not made at all;
 * one that is odd carries its `doubts`.
 */
final readonly class Fact
{
    /** @param  list<string>  $doubts */
    public function __construct(
        public int $item,
        public string $about,
        public ?string $named,
        public string $attribute,
        public ?string $said,
        public string $method,
        public string $nature = Observation::STATEMENT,
        public ?string $number = null,
        public ?string $currency = null,
        public ?string $unit = null,
        public ?string $place = null,
        public ?string $language = null,
        public ?string $happenedOn = null,
        public ?string $validUntil = null,
        public ?string $publishedOn = null,
        public ?string $excerpt = null,
        public array $doubts = [],
    ) {}

    public function doubted(string $why): self
    {
        return new self(...[...get_object_vars($this), 'doubts' => array_values(array_unique([...$this->doubts, $why]))]);
    }

    /** What it says, without when it was seen or in which words: two readings are compared by this. */
    public function gist(): string
    {
        return implode("\t", [
            $this->about, $this->named, $this->attribute, $this->number === null ? $this->said : '', $this->number, $this->currency,
            $this->unit, $this->place, $this->language, $this->happenedOn, $this->validUntil, $this->publishedOn,
        ]);
    }
}
