<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntityFact;
use Illuminate\Support\Collection;

/**
 * What a company does beside what it is licensed to do, on one day.
 *
 * Two activities are the same where a classification gives them the same code. The same words on both
 * sides count too. Different words do not prove a difference, because one licence calls "general
 * trading" what a person calls "buying and selling": they are something to look at, and only a code
 * the licence does not carry is a mismatch.
 */
final class ActivityComparison
{
    /** Its code, or its words, are on a licence. */
    public const LICENSED = 'licensed';

    /** Coded, and no licensed activity of that classification has the code. */
    public const NOT_LICENSED = 'not_licensed';

    /** Nothing licensed matches it, and no code settles whether that is a difference. */
    public const NOT_MATCHED = 'not_matched';

    /** Nobody has recorded what the company is licensed to do. */
    public const NOTHING_LICENSED_ON_RECORD = 'nothing_licensed_on_record';

    /**
     * @param  Collection<int, LegalEntityFact>  $facts  the entity's facts in force on the day
     * @return array{actual: list<array{fact: LegalEntityFact, standing: string, matched_id: ?int}>, licensed_only: list<LegalEntityFact>}
     */
    public static function of(Collection $facts): array
    {
        $licensed = $facts->where('fact_key', LegalFactKey::LICENSED_ACTIVITY)->values();
        $actual = $facts->where('fact_key', LegalFactKey::ACTUAL_ACTIVITY)->values();
        $matched = [];

        $compared = $actual->map(static function (LegalEntityFact $doing) use ($licensed, &$matched): array {
            $match = $licensed->first(static fn (LegalEntityFact $may): bool => self::sameCode($doing, $may))
                ?? $licensed->first(static fn (LegalEntityFact $may): bool => ! self::bothCoded($doing, $may) && self::word($doing, 'label') === self::word($may, 'label'));

            if ($match !== null) {
                $matched[(int) $match->id] = true;
            }

            return [
                'fact' => $doing,
                'standing' => match (true) {
                    $match !== null => self::LICENSED,
                    $licensed->isEmpty() => self::NOTHING_LICENSED_ON_RECORD,
                    $licensed->contains(static fn (LegalEntityFact $may): bool => self::bothCoded($doing, $may)) => self::NOT_LICENSED,
                    default => self::NOT_MATCHED,
                },
                'matched_id' => $match === null ? null : (int) $match->id,
            ];
        })->all();

        return [
            'actual' => $compared,
            // Allowed and not done. It is no fault, and a licence nobody uses is still paid for.
            'licensed_only' => $licensed->reject(static fn (LegalEntityFact $may): bool => isset($matched[(int) $may->id]))->values()->all(),
        ];
    }

    private static function sameCode(LegalEntityFact $doing, LegalEntityFact $may): bool
    {
        return self::bothCoded($doing, $may) && self::word($doing, 'code') === self::word($may, 'code');
    }

    /** Both carry a code, and it is a code of the same list. The same number on two lists is two things. */
    private static function bothCoded(LegalEntityFact $one, LegalEntityFact $other): bool
    {
        return self::word($one, 'code') !== ''
            && self::word($other, 'code') !== ''
            && self::word($one, 'classification') === self::word($other, 'classification');
    }

    private static function word(LegalEntityFact $fact, string $field): string
    {
        return mb_strtolower(trim((string) ($fact->value[$field] ?? '')));
    }
}
