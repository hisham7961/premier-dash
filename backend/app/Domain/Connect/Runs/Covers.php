<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use Carbon\CarbonImmutable;

/**
 * What was read whole, as a list of spans that neither touch nor overlap. The end of one is in it. An empty beginning
 * is the beginning of what the source hands out.
 */
final readonly class Covers
{
    /** Days end a second before the next one begins. */
    private const TOUCHES = 1;

    /** @param  list<array{0: ?CarbonImmutable, 1: CarbonImmutable}>  $spans */
    private function __construct(public array $spans) {}

    /** @param  array<array-key, mixed>  $kept  as it stands in the database */
    public static function read(array $kept): self
    {
        return self::of(array_values(array_map(
            static fn (array $one): array => [$one[0] === null ? null : CarbonImmutable::parse($one[0]), CarbonImmutable::parse($one[1])],
            array_filter($kept, static fn (mixed $one): bool => is_array($one) && count($one) === 2 && $one[1] !== null),
        )));
    }

    /** @param  list<array{0: ?CarbonImmutable, 1: CarbonImmutable}>  $spans */
    private static function of(array $spans): self
    {
        $spans = array_values(array_filter($spans, static fn (array $one): bool => $one[0] === null || $one[0]->lessThanOrEqualTo($one[1])));
        usort($spans, static fn (array $one, array $other): int => ($one[0]?->getTimestamp() ?? PHP_INT_MIN) <=> ($other[0]?->getTimestamp() ?? PHP_INT_MIN));
        $all = [];

        foreach ($spans as [$from, $to]) {
            $last = array_key_last($all);

            if ($last !== null && ($from === null || $from->lessThanOrEqualTo($all[$last][1]->addSeconds(self::TOUCHES)))) {
                $all[$last][1] = $all[$last][1]->greaterThan($to) ? $all[$last][1] : $to;
            } else {
                $all[] = [$from, $to];
            }
        }

        return new self($all);
    }

    public function with(?CarbonImmutable $from, CarbonImmutable $to): self
    {
        return self::of([...$this->spans, [$from, $to]]);
    }

    public function isEmpty(): bool
    {
        return $this->spans === [];
    }

    public function begins(): ?CarbonImmutable
    {
        return $this->spans[0][0] ?? null;
    }

    public function ends(): ?CarbonImmutable
    {
        $last = array_key_last($this->spans);

        return $last === null ? null : $this->spans[$last][1];
    }

    /**
     * What is missing between the first and the last moment, and before the first where it was wanted from earlier on.
     *
     * @return list<array{from: CarbonImmutable, to: CarbonImmutable}>
     */
    public function holes(?CarbonImmutable $wantedFrom = null): array
    {
        $holes = [];

        foreach ($this->spans as $nth => [$from]) {
            $after = $nth === 0 ? $wantedFrom : $this->spans[$nth - 1][1]->addSecond();

            if ($from !== null && $after !== null && $after->lessThan($from)) {
                $holes[] = ['from' => $after, 'to' => $from->subSecond()];
            }
        }

        return $holes;
    }

    /** @return list<array{0: ?string, 1: string}> */
    public function kept(): array
    {
        return array_map(static fn (array $one): array => [$one[0]?->utc()->toIso8601ZuluString(), $one[1]->utc()->toIso8601ZuluString()], $this->spans);
    }
}
