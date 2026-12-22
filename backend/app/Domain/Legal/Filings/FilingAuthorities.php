<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\Jurisdiction;
use App\Models\LegalAuthority;

/**
 * Who a duty may be filed with: the authorities of its own jurisdiction, and those of whatever that
 * jurisdiction is part of.
 *
 * Read once for as many duties as are asked about. An entity can have a duty in every state of a
 * federation, and climbing from each of them would be a query for every step.
 */
final readonly class FilingAuthorities
{
    /**
     * @param  array<int, int|null>  $partOf  jurisdiction => the one it is part of
     * @param  array<int, list<LegalAuthority>>  $in  by jurisdiction
     */
    private function __construct(private array $partOf, private array $in) {}

    public static function read(): self
    {
        $in = [];

        foreach (LegalAuthority::query()->orderBy('name')->orderBy('id')->get() as $authority) {
            $in[(int) $authority->jurisdiction_id][] = $authority;
        }

        return new self(
            Jurisdiction::query()->pluck('parent_id', 'id')->map(static fn ($parent): ?int => $parent === null ? null : (int) $parent)->all(),
            $in,
        );
    }

    /** @return list<LegalAuthority> the nearest jurisdiction's first */
    public function of(int $jurisdiction): array
    {
        $found = [];
        $seen = [];
        $here = $jurisdiction;

        while ($here !== null && ! isset($seen[$here])) {
            $seen[$here] = true;
            $found = [...$found, ...($this->in[$here] ?? [])];
            $here = $this->partOf[$here] ?? null;
        }

        return $found;
    }

    public function one(int $jurisdiction, int $authority): ?LegalAuthority
    {
        foreach ($this->of($jurisdiction) as $candidate) {
            if ((int) $candidate->id === $authority) {
                return $candidate;
            }
        }

        return null;
    }
}
