<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

/** What was read out of one page: its words, its facts, where it leads and what is odd about it. */
final readonly class Extracted
{
    // What is odd. A sign is told beside the page; it changes nothing that was read.
    public const HIDDEN_TEXT = 'has_hidden_text';

    public const SPEAKS_TO_MACHINES = 'speaks_to_machines';

    public const CANONICAL_ELSEWHERE = 'names_another_site_as_its_own';

    public const NOT_WHO_IT_SAYS = 'says_it_is_another_site';

    public const LINKS_WITHOUT_END = 'links_without_end';

    public const CUT_SHORT = 'longer_than_is_kept';

    /** A list of a site that leads on to another host of it, where this reader does not follow. */
    public const LISTED_ELSEWHERE = 'lists_what_stands_elsewhere';

    public const NOT_ALL_READ = 'part_of_it_not_readable';

    public const STILL_LOADING = 'still_loading_when_read';

    /**
     * @param  list<Fact>  $observations
     * @param  list<array{to: string, text: ?string, rel: string, on?: ?string}>  $links
     * @param  list<string>  $signs
     */
    public function __construct(
        public string $kind,
        public string $wording,
        public array $observations = [],
        public array $links = [],
        public array $signs = [],
        public ?string $title = null,
        public ?string $language = null,
        public ?string $market = null,
        public ?string $canonical = null,
        public ?string $publishedOn = null,
        public ?string $modifiedOn = null,
        public bool $keepsWording = true,
        public bool $isFree = true,
        public bool $isReserved = false,
        public bool $needsAScript = false,
        /** @var array<string, mixed>|null how the page is made, {@see PageBuild}. Null for what is no page */
        public ?array $build = null,
    ) {}

    /** The same, with one more sign beside it. */
    public function with(string $sign): self
    {
        return new self(...[...get_object_vars($this), 'signs' => array_values(array_unique([...$this->signs, $sign]))]);
    }
}
