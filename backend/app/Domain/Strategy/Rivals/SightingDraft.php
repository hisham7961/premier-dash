<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Research\Observation;

/** Something seen or said of a competitor beside its articles and prices. */
final readonly class SightingDraft
{
    /**
     * @param  string  $kind  one of {@see SightingKinds::KINDS}
     * @param  string|null  $topic  for a figure they publish about themselves, one of {@see SightingKinds::TOPICS}
     * @param  string|null  $number  an exact decimal
     * @param  int|null  $sample  how many opinions stand behind a rating
     */
    public function __construct(
        public string $kind,
        public string $value,
        public ?string $topic = null,
        public ?string $number = null,
        public ?string $unit = null,
        public ?int $sample = null,
        public ?string $place = null,
        public string $nature = Observation::STATEMENT,
        public ?string $address = null,
        public ?string $happenedOn = null,
        public ?string $publishedOn = null,
        public ?string $validUntil = null,
        public array $doubts = [],
    ) {}
}
