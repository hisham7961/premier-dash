<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Said;
use App\Models\User;

/** The one set of facts all voices of a session are given their part of, and what could not be put into it. */
final readonly class Packet
{
    /**
     * @param  array<string, Fact>  $facts  by key
     * @param  list<array{part: string, said: Said}>  $missing  parts that failed or had nothing they could say
     */
    public function __construct(public array $facts, public array $missing = []) {}

    /** @param  list<Fact>  $facts */
    public static function of(array $facts, array $missing = []): self
    {
        $by = [];

        foreach ($facts as $one) {
            $by[$one->key] = $one;
        }

        return new self($by, $missing);
    }

    public function get(string $key): ?Fact
    {
        return $this->facts[$key] ?? null;
    }

    /**
     * @param  list<string>  $sections
     * @return list<Fact>
     */
    public function in(array $sections): array
    {
        return array_values(array_filter($this->facts, static fn (Fact $one): bool => in_array($one->section, $sections, true)));
    }

    /** @return list<string> what somebody has to hold to be told anything that rests on these */
    public function needsOf(array $keys): array
    {
        return self::together(array_map(fn (string $key): array => $this->facts[$key]->needs ?? [], $keys));
    }

    /** @param  list<list<string>>  $each */
    public static function together(array $each): array
    {
        $all = array_values(array_unique(array_merge([], ...$each)));
        sort($all);

        return $all;
    }

    public function digest(): string
    {
        return Fact::markOf(array_map(static fn (Fact $one): string => $one->mark, $this->facts));
    }

    /** @return list<array<string, mixed>> */
    public function toKept(): array
    {
        return array_values(array_map(static fn (Fact $one): array => $one->toKept(), $this->facts));
    }

    /**
     * @param  list<array<string, mixed>>  $facts
     * @param  list<array{part: string, said: array<string, mixed>}>  $missing
     */
    public static function fromKept(array $facts, array $missing = []): self
    {
        return self::of(array_map(Fact::fromKept(...), $facts), array_map(static fn (array $one): array => ['part' => $one['part'], 'said' => Said::fromKept($one['said'])], $missing));
    }

    /** What this person may be told of it. That something was left out is known by the caller, who compares. */
    public function without(User $reader, int $company): self
    {
        return new self(array_filter($this->facts, static fn (Fact $one): bool => self::mayRead($reader, $company, $one->needs)), $this->missing);
    }

    /** @param  list<string>  $needs */
    public static function mayRead(User $reader, int $company, array $needs): bool
    {
        return ! array_any($needs, static fn (string $permission): bool => ! CompanyAuthority::holdsForEntity($reader, $permission, $company));
    }
}
