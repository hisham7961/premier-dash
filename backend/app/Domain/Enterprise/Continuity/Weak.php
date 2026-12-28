<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Models\EnterpriseEssential;

/**
 * Where a company is weak: what nothing else could do, what carries more than half, long chains, circles, and a way out
 * that is only named or needs the same thing itself. It says what stands written down and concludes nothing about what
 * nobody wrote down.
 */
final readonly class Weak
{
    /** More than this share of the sales, the payments, the parcels or the purchases by one of them, in percent. */
    public const TOO_MUCH = 50;

    public const SINGLE = 'single';

    public const MOST_BY_ONE = 'most_by_one';

    public const ONLY_NAMED = 'only_named';

    public const SAME_BELOW = 'same_below';

    public const CHAIN = 'chain';

    public const CIRCLE = 'circle';

    public const KINDS = [self::SINGLE, self::MOST_BY_ONE, self::ONLY_NAMED, self::SAME_BELOW, self::CHAIN, self::CIRCLE];

    /**
     * @param  list<int>  $things  the one it is about, or all of a chain or a circle in their order
     * @param  list<int>  $with  what else could do it, or what they all need
     */
    private function __construct(public string $kind, public array $things, public array $with = []) {}

    /**
     * As this reader may know of it: what is concluded from a share they may not see is not told, nor does it say which stands first.
     *
     * @param  callable(string): bool  $has
     * @return list<self> each kind in its place, the heaviest things first
     */
    public static function in(Depends $its, callable $has): array
    {
        $weight = array_flip(EnterpriseEssential::WEIGHTS);
        $place = static fn (int $id): int => $weight[$its->things[$id]->weight] ?? 3;
        $share = static fn (int $id): string => HowMuch::isOpen($its->things[$id], $has) ? (string) ($its->things[$id]->share ?? '0') : '0';
        $standing = array_keys(array_filter($its->things, static fn (EnterpriseEssential $one): bool => $one->state === EnterpriseEssential::STANDS));
        usort($standing, static fn (int $a, int $b): int => $place($a) <=> $place($b) ?: bccomp($share($b), $share($a), 4) ?: $a <=> $b);
        $single = array_flip($its->web->single());
        $found = array_fill_keys(self::KINDS, []);

        foreach ($standing as $id) {
            $others = $its->web->instead($id);

            if (isset($single[$id])) {
                $found[self::SINGLE][] = new self(self::SINGLE, [$id]);
            }

            if (bccomp($share($id), (string) self::TOO_MUCH, 3) > 0) {
                $found[self::MOST_BY_ONE][] = new self(self::MOST_BY_ONE, [$id], $others);
            }

            if ($others !== [] && ! array_any($its->ties, static fn ($tie): bool => $tie->how === 'instead' && $tie->state === EnterpriseEssential::STANDS && (int) $tie->essential_id === $id && in_array($tie->readiness, ['set_up', 'tried'], true))) {
                $found[self::ONLY_NAMED][] = new self(self::ONLY_NAMED, [$id], $others);
            }

            if (($shared = $its->web->shared($id)) !== []) {
                $found[self::SAME_BELOW][] = new self(self::SAME_BELOW, [$id], $shared);
            }
        }

        $found[self::CHAIN] = array_map(static fn (array $chain): self => new self(self::CHAIN, $chain), $its->web->chains());
        $found[self::CIRCLE] = array_map(static fn (array $circle): self => new self(self::CIRCLE, $circle), $its->web->circles());

        return array_merge(...array_values($found));
    }
}
