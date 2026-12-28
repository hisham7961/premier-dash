<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use Carbon\CarbonImmutable;

/** Two states of one thing that a source gives for the same moment. The later one stands, the other is kept beside it. */
final readonly class Contradiction
{
    /** @param  list<string>  $fields  those the two do not agree about */
    public function __construct(
        public int $company,
        public int $source,
        public string $dataset,
        public string $key,
        public CarbonImmutable $at,
        public int $earlierRecord,
        public int $laterRecord,
        public array $fields,
    ) {}
}
