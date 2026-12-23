<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

/**
 * What was approved beside what it was to be used for, where a use was refused because the two differ.
 *
 * One for each request. The gate is asked deep inside an act, and every address that acts on an approval
 * says in its own words why it could not. Both fingerprints are put beside whichever of them answers, so
 * that the refusal can be checked instead of being taken on trust.
 */
final class DifferingDigests
{
    /** @var array{approved: string, now: string}|null */
    private ?array $both = null;

    /** Whether they are the same. Where they are not, both are remembered. */
    public function same(string $approved, string $now): bool
    {
        $same = hash_equals($approved, $now);

        if (! $same) {
            $this->both = ['approved' => $approved, 'now' => $now];
        }

        return $same;
    }

    /** What an earlier request found says nothing about this one. */
    public function forget(): void
    {
        $this->both = null;
    }

    /** @return array{approved: string, now: string}|null */
    public function both(): ?array
    {
        return $this->both;
    }
}
