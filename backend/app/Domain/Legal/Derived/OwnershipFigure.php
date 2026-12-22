<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * How much of an entity is held from outside its own country, for a rule that turns on it.
 *
 * A rule may not read the holdings as a list, because who holds what is protected, and it cannot
 * read one of several rows either. These are the two sums such rules ask for, worked out here so
 * that a rule is given a percentage and never a person. The percentage discloses too, so it is
 * masked in a trace as the holdings themselves are.
 *
 * A record that is not whole answers nothing. A holder with no country, holdings that do not come
 * to a hundred, or shares of several classes each leave the share held abroad unknown, and unknown
 * is what the rule is told.
 */
final class OwnershipFigure
{
    /** All the holdings of holders outside the entity's country, together. */
    public const HELD_ABROAD = 'held_from_abroad_percent';

    /** The largest of them in one holder's hands. */
    public const LARGEST_HOLDER_ABROAD = 'largest_holder_abroad_percent';

    public const UNIT = 'percent';

    /** @return array<string, array{label: string, label_ar: string}> */
    public static function catalogue(): array
    {
        return [
            self::HELD_ABROAD => ['label' => 'Share held from outside its country', 'label_ar' => 'الحصة المملوكة من خارج دولتها'],
            self::LARGEST_HOLDER_ABROAD => ['label' => 'Largest single holding from outside its country', 'label_ar' => 'أكبر حصة لمالك واحد من خارج دولتها'],
        ];
    }

    public static function exists(string $key): bool
    {
        return isset(self::catalogue()[$key]);
    }

    /** @return array{0: string|null, 1: string|null} the percentage, or why there is none */
    public static function of(LegalEntity $entity, string $figure, CarbonImmutable $on): array
    {
        $home = strtoupper(trim((string) $entity->country_code));

        if ($home === '') {
            return [null, 'this_entity_records_no_country'];
        }

        $holdings = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->where('fact_key', LegalFactKey::SHAREHOLDER)
            // Not `current()`: a replaced holding is closed by its dates and still counts for them.
            ->authoritative()->effectiveOn($on)
            ->orderBy('id')->get(['id', 'legal_entity_id', 'value'])
            ->map(static fn (LegalEntityFact $fact): array => (array) $fact->value);

        if ($holdings->isEmpty()) {
            return [null, 'nobody_has_recorded_who_owns_it'];
        }

        if ($holdings->map(static fn (array $one): string => trim((string) ($one['share_class'] ?? '')))->unique()->count() > 1) {
            return [null, 'the_holdings_are_in_several_classes'];
        }

        if ($holdings->contains(static fn (array $one): bool => trim((string) ($one['country'] ?? '')) === '')) {
            return [null, 'a_holder_has_no_country_on_record'];
        }

        $total = BigDecimal::zero();
        $abroad = BigDecimal::zero();
        $byHolder = [];

        foreach ($holdings as $one) {
            $share = BigDecimal::of((string) ($one['percentage'] ?? '0'));
            $total = $total->plus($share);

            if (strtoupper(trim((string) $one['country'])) === $home) {
                continue;
            }

            $abroad = $abroad->plus($share);
            // Two entries for one holder are one holding. An identifier says so better than a name.
            $holder = mb_strtolower(trim((string) (($one['identifier'] ?? '') ?: ($one['name'] ?? ''))));
            $byHolder[$holder] = ($byHolder[$holder] ?? BigDecimal::zero())->plus($share);
        }

        if (! $total->isEqualTo(100)) {
            return [null, 'the_recorded_holdings_do_not_come_to_a_hundred'];
        }

        $largest = BigDecimal::zero();

        foreach ($byHolder as $share) {
            $largest = $share->isGreaterThan($largest) ? $share : $largest;
        }

        // A holding may be written to six places. It is held against a limit, so none of them is rounded off.
        $share = ($figure === self::HELD_ABROAD ? $abroad : $largest)->strippedOfTrailingZeros();

        return [(string) $share->toScale(max(4, $share->getScale())), null];
    }
}
