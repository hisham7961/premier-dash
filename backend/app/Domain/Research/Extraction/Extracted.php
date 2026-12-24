<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Observation;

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

    public const NOT_ALL_READ = 'part_of_it_not_readable';

    /**
     * @param  list<Observation>  $observations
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
    ) {}
}
