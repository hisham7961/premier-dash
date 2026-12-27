<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Fabric\Contracts\Span;
use Carbon\CarbonImmutable;

/** The part of the time one question is about, and how far its pages came. */
final readonly class OneSpan
{
    /**
     * @param  CarbonImmutable  $until  where the whole reading ends, which may be some spans further on
     * @param  array<string, scalar>  $words  `since`, `until`, `day` as this provider wants them written
     * @param  ?string  $before  a digest of the page before
     * @param  ?int  $of  how many the first of its pages said there are
     * @param  ?string  $after  the row of the page up to which it is done already
     */
    public function __construct(
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?CarbonImmutable $until,
        public array $words,
        public mixed $at = null,
        public int $pages = 0,
        public int $rows = 0,
        public ?string $before = null,
        public ?int $of = null,
        public ?string $after = null,
    ) {}

    public function withNext(mixed $at, int $pages, int $rows, ?string $before, ?int $of = null): self
    {
        return new self($this->from, $this->to, $this->until, $this->words, $at, $pages, $rows, $before, $of);
    }

    /** Within the page that begins at `$at`: everything up to the row of this number is done. */
    public function within(mixed $at, int $pages, int $rows, ?string $before, ?int $of, string $after): self
    {
        return new self($this->from, $this->to, $this->until, $this->words, $at, $pages, $rows, $before, $of, $after);
    }

    /** @return array<string, mixed> small enough to be kept with a run, and all that is needed to go on */
    public function cursor(): array
    {
        return array_filter([
            'from' => $this->from?->utc()->toIso8601ZuluString(), 'until' => $this->until?->utc()->toIso8601ZuluString(),
            'at' => $this->at, 'pages' => $this->pages, 'rows' => $this->rows, 'before' => $this->before, 'of' => $this->of, 'after' => $this->after,
        ], static fn (mixed $one): bool => $one !== null);
    }

    public function wanted(): Wanted
    {
        return new Wanted('incremental', $this->from, $this->from !== null && $this->to !== null ? new Span($this->from, $this->to) : null);
    }
}
