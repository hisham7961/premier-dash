<?php

declare(strict_types=1);

namespace App\Domain\Research;

use Carbon\CarbonImmutable;

/**
 * One fact as it stands on a page: what it is about, the words it was read from and how it was read.
 *
 * Facts of one `item` are about the same thing. `doubts` say why a fact is not taken for sure; a fact that
 * could be read in two ways is not here at all.
 */
final readonly class Observation
{
    // How far a word reaches.
    public const FACT = 'fact';

    public const STATEMENT = 'statement';

    public const CLAIM = 'claim';

    public const OPINION = 'opinion';

    public const MEASUREMENT = 'measurement';

    public const ESTIMATE = 'estimate';

    // How it was read.
    public const JSON_LD = 'json_ld';

    public const MICRODATA = 'microdata';

    public const OPEN_GRAPH = 'open_graph';

    public const FEED = 'feed';

    public const SITE_MAP = 'site_map';

    public const TABLE = 'table';

    public const MARKUP = 'markup';

    // Why it is not taken for sure.
    public const SHOWS_ANOTHER_PRICE = 'page_shows_another_price';

    public const FAR_FROM_BEFORE = 'far_from_the_last_reading';

    public const SAID_TWICE_DIFFERENTLY = 'page_says_two_things';

    /** @param  list<string>  $doubts */
    public function __construct(
        public int $item,
        public string $about,
        public ?string $named,
        public string $attribute,
        public ?string $said,
        public string $method,
        public string $nature = self::STATEMENT,
        public ?string $number = null,
        public ?string $currency = null,
        public ?string $unit = null,
        public ?string $place = null,
        public ?string $language = null,
        public ?string $startsOn = null,
        public ?string $endsOn = null,
        public ?string $publishedOn = null,
        public ?string $excerpt = null,
        public array $doubts = [],
        public ?int $id = null,
        public ?CarbonImmutable $observedAt = null,
    ) {}

    public function isSure(): bool
    {
        return $this->doubts === [];
    }

    public function doubted(string $why): self
    {
        return new self(...[...get_object_vars($this), 'doubts' => array_values(array_unique([...$this->doubts, $why]))]);
    }

    /** What it says, without when it was seen or in which words: two readings are compared by this. */
    public function gist(): string
    {
        return implode("\t", [
            $this->about, $this->named, $this->attribute, $this->number === null ? $this->said : '', $this->number, $this->currency,
            $this->unit, $this->place, $this->language, $this->startsOn, $this->endsOn, $this->publishedOn,
        ]);
    }
}
