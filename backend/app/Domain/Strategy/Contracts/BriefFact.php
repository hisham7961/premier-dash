<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Said;
use JsonSerializable;

/** One fact of a brief, whole without a model. */
final readonly class BriefFact implements JsonSerializable
{
    /**
     * @param  list<int>  $evidenceIds  of `strategy_evidence`
     * @param  list<string>  $needs  permissions its reader has to hold
     * @param  string|null  $about  which thing it speaks of, and which time it came, where neither the sentence nor the link
     *                              tells that: something over that comes back is news, and so is a second one on one page
     * @param  bool  $isUnknown  it says that something is not known, which is no finding
     * @param  list<array{figure: string, book: int|null}>  $waits  the figures it will hold once the books were read
     * @param  string|null  $matter  what it is about, by a name that lasts, such as `party:12:price`: what two parts tell of
     *                               one matter, or one part tells of it again, is one line to whoever watches
     */
    public function __construct(
        public Said $said,
        public string $severity,
        public ?string $on = null,
        public ?Figure $figure = null,
        public array $evidenceIds = [],
        public array $needs = [],
        public ?string $link = null,
        public ?string $about = null,
        public bool $isUnknown = false,
        public array $waits = [],
        public ?string $matter = null,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'said' => $this->said, 'severity' => $this->severity, 'on' => $this->on, 'figure' => $this->figure,
            'evidence_ids' => $this->evidenceIds, 'link' => $this->link,
        ];
    }
}
