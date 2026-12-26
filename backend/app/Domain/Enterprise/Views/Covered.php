<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;
use JsonSerializable;

/** How well one source carries an answer: from when to when, how old, and what is missing. A share is told only where the whole is known. */
final readonly class Covered implements JsonSerializable
{
    public const VERIFIED = 'verified';

    public const COMPLETE = 'complete';

    public const PARTIAL = 'partial';

    public const STALE = 'stale';

    public const CONFLICTING = 'conflicting';

    public const ESTIMATED = 'estimated';

    public const UNAVAILABLE = 'unavailable';

    /** @param  ?string  $share  out of 100, null where nobody knows what the whole is */
    public function __construct(public int $company, public string $dataset, public ?int $source, public Said $name, public string $state, public ?string $from = null, public ?string $to = null, public ?CarbonImmutable $seenAt = null, public ?string $share = null, public ?Said $why = null) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['company' => $this->company, 'dataset' => $this->dataset, 'source' => $this->source, 'name' => $this->name, 'state' => $this->state, 'from' => $this->from, 'to' => $this->to, 'seen_at' => $this->seenAt?->toIso8601String(), 'share' => $this->share, 'why' => $this->why];
    }
}
