<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/**
 * How much may be brought back, from where, and how fresh it has to be. Two that contradict each other are told
 * together or not at all, so ask for no fewer than two.
 */
final readonly class RecallLimits
{
    /** @param  list<string>|null  $layers  of `company`, `work`, `employee`, `person`, `public`; null asks for all of them */
    public function __construct(public int $atMost = 12, public int $characters = 8000, public ?array $layers = null, public ?string $notBefore = null) {}
}
