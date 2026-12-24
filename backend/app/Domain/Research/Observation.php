<?php

declare(strict_types=1);

namespace App\Domain\Research;

/**
 * One typed fact that stood on a public page, on a day.
 *
 * It names neither who wanted to know nor why, because its row is shared by everybody. `doubts` say why it
 * is not taken for sure; what could be read in two ways is not here at all.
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

    /** A series an official interface gives out. */
    public const SERIES = 'series';

    // Why it is not taken for sure.
    public const SHOWS_ANOTHER_PRICE = 'page_shows_another_price';

    public const FAR_FROM_BEFORE = 'far_from_the_last_reading';

    public const SAID_TWICE_DIFFERENTLY = 'page_says_two_things';

    public const WITHOUT_TAX = 'page_leaves_the_tax_out';

    /**
     * @param  int  $id  of `research_observations`
     * @param  int  $versionId  of `research_page_versions`
     * @param  string  $kind  `price, list_price, availability, rating, reviews, name, brand, gtin, published` and so on
     * @param  string  $about  what the page says it of, in the words of the page
     * @param  string|null  $value  a decimal where it is a number, otherwise what the page says
     * @param  string|null  $place  a country by its two letters, only where the page says it
     * @param  string  $excerpt  the few words it was read from; empty where the site does not let itself be quoted
     * @param  string  $method  how it was read, one of the methods above
     * @param  string|null  $happenedOn  a day, and so are the two below
     * @param  string  $thing  what kind of thing it is about: `product, app, organisation, article, video, entry, row, page, site`
     * @param  int  $item  the same number for all facts about the same thing on the page
     * @param  string  $nature  how far the word reaches: a claim is no fact, and an opinion no measurement
     * @param  string|null  $validUntil  the day until which the page says it holds
     * @param  string|null  $said  the words of the page, also where `value` is the number read from them
     * @param  list<string>  $doubts
     * @param  list<array{language: string, words: string, by: string, on: string}>  $translations  beside the original, each with who made it
     */
    public function __construct(
        public int $id,
        public int $versionId,
        public string $kind,
        public string $about,
        public ?string $value,
        public ?string $unit,
        public ?string $currency,
        public ?string $place,
        public string $excerpt,
        public string $method,
        public ?string $happenedOn,
        public ?string $publishedOn,
        public string $observedOn,
        public string $thing = 'page',
        public int $item = 0,
        public string $nature = self::STATEMENT,
        public ?string $language = null,
        public ?string $validUntil = null,
        public ?string $said = null,
        public array $doubts = [],
        public array $translations = [],
    ) {}

    public function isSure(): bool
    {
        return $this->doubts === [];
    }
}
