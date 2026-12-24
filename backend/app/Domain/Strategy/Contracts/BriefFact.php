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
     */
    public function __construct(
        public Said $said,
        public string $severity,
        public ?string $on = null,
        public ?Figure $figure = null,
        public array $evidenceIds = [],
        public array $needs = [],
        public ?string $link = null,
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
