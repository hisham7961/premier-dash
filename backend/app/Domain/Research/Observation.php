<?php

declare(strict_types=1);

namespace App\Domain\Research;

/**
 * One typed fact that stood on a public page, on a day.
 *
 * It names neither who wanted to know nor why, because its row is shared by everybody.
 */
final readonly class Observation
{
    /**
     * @param  int  $id  of `research_observations`
     * @param  int  $versionId  of `research_page_versions`
     * @param  string  $kind  `price, availability, rating, claim, contact, posting, count` and so on
     * @param  string  $about  what the page says it of, in the words of the page
     * @param  string|null  $value  a decimal where it is a number, otherwise what the page says
     * @param  string|null  $place  a country by its two letters, only where the page says it
     * @param  string  $excerpt  the few words it was read from
     * @param  string  $method  how it was read: `structured_data`, `feed`, `table`, `text`
     * @param  string|null  $happenedOn  a day, and so are the two below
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
    ) {}
}
