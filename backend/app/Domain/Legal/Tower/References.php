<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

/**
 * What a figure was read from: the places, duties, evidence, transactions and rule versions behind it.
 *
 * All five are answered on every figure. One it does not rest on says so, and one this reader may not
 * see says that, in the same words whatever the reason: a reason would say what is there.
 */
final class References
{
    public const JURISDICTIONS = 'jurisdictions';

    public const OBLIGATIONS = 'obligations';

    public const EVIDENCE = 'evidence';

    public const TRANSACTIONS = 'transactions';

    public const RULE_VERSIONS = 'rule_versions';

    public const KINDS = [
        self::JURISDICTIONS, self::OBLIGATIONS, self::EVIDENCE, self::TRANSACTIONS, self::RULE_VERSIONS,
    ];

    public const NAMED = 'named';

    public const NONE = 'none';

    public const WITHHELD = 'withheld';

    /** How many of a kind are named by number. The count beside them is exact. */
    public const CAP = 50;

    /**
     * @param  array<string, list<int>|array{count: int, ids: list<int>}|null>  $of  by kind; null is withheld
     * @return array<string, array<string, mixed>>
     */
    public static function of(array $of): array
    {
        $said = [];

        foreach (self::KINDS as $kind) {
            $given = array_key_exists($kind, $of) ? $of[$kind] : [];

            if ($given === null) {
                $said[$kind] = self::withheld();

                continue;
            }

            $counted = array_key_exists('count', $given);
            $ids = array_values(array_unique(array_map(intval(...), $counted ? $given['ids'] : $given)));
            $count = $counted ? $given['count'] : count($ids);

            $said[$kind] = $count === 0 ? ['state' => self::NONE, 'count' => 0, 'ids' => []] : [
                'state' => self::NAMED,
                'count' => $count,
                'ids' => array_slice($ids, 0, self::CAP),
                'ids_are_capped_at' => self::CAP,
            ];
        }

        return $said;
    }

    /** @return array{state: string, note: string, note_ar: string} */
    public static function withheld(): array
    {
        [$note, $noteAr] = TowerWords::pair('withheld');

        return ['state' => self::WITHHELD, 'note' => $note, 'note_ar' => $noteAr];
    }

    /**
     * Two figures' references as one, for a figure read from both.
     *
     * @param  array<string, array<string, mixed>>  ...$blocks
     * @return array<string, array<string, mixed>>
     */
    public static function together(array ...$blocks): array
    {
        $all = [];

        foreach (self::KINDS as $kind) {
            $parts = array_column($blocks, $kind);

            if (in_array(self::WITHHELD, array_column($parts, 'state'), true)) {
                $all[$kind] = null;

                continue;
            }

            $ids = array_values(array_unique(array_merge(...array_values(array_column($parts, 'ids') ?: [[]]))));
            // Where one of them was cut short its exact count is all there is to go by.
            $all[$kind] = ['count' => max([count($ids), ...array_column($parts, 'count')]), 'ids' => $ids];
        }

        return self::of($all);
    }
}
