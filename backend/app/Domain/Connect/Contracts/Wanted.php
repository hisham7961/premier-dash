<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use App\Domain\Fabric\Contracts\Span;
use Carbon\CarbonImmutable;

/**
 * What is wanted of a dataset: from a cursor or a moment on, of certain days, or one thing by its key. `readAt` is the
 * moment the whole reading counts as, for what stands now and is told without a moment: its pages are one picture.
 */
final readonly class Wanted
{
    /** @param  array<string, mixed>|null  $cursor  as the reader gave it with the last page */
    public function __construct(public string $mode, public ?CarbonImmutable $since = null, public ?Span $days = null, public ?array $cursor = null, public ?string $key = null, public ?int $mostRows = null, public ?CarbonImmutable $readAt = null) {}

    public function countedAs(CarbonImmutable $moment): self
    {
        return new self($this->mode, $this->since, $this->days, $this->cursor, $this->key, $this->mostRows, $moment);
    }
}
