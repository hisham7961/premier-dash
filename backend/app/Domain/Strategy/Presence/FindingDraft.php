<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;

/** Something that stands out on a page, before it is kept. */
final readonly class FindingDraft
{
    /**
     * @param  string  $nature  a fact, a possible issue or a question
     * @param  string|null  $subject  what of the page it is about, so that two of a kind on one page stay two
     * @param  list<int>  $observations  numbers of `research_observations` it was read from
     * @param  string|null  $about  what a person decides about, where that can become something else on the same page: two amounts, the words of a claim
     * @param  list<string>  $needs  permissions its reader has to hold, because of what of ours it was held against
     */
    public function __construct(
        public string $kind,
        public string $severity,
        public string $nature,
        public Said $said,
        public Confidence $confidence,
        public ?string $address = null,
        public ?string $subject = null,
        public ?string $offerKey = null,
        public ?string $country = null,
        public array $observations = [],
        public ?int $checkId = null,
        public bool $asksTheLaw = false,
        public array $needs = [],
        public ?string $about = null,
    ) {}
}
