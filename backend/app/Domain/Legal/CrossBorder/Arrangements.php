<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\LegalFactKey;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyArrangementEntry;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\RelatedParty;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records what two related parties agreed and what happened under it.
 *
 * The terms are kept as somebody read them off the agreement. The trail names what was changed and
 * never the amounts, and nothing here reaches the books.
 */
final readonly class Arrangements
{
    /** The terms each kind has, and no other: a loan with a royalty rate on it is a mistyped record. */
    public const TERMS_OF = [
        CrossBorderVocabulary::LOAN => ['principal', 'annual_rate_percent', 'day_count'],
        CrossBorderVocabulary::SHARED_EXPENSE => ['allocation_basis'],
        CrossBorderVocabulary::MANAGEMENT_FEE => ['price_basis', 'price_rate_percent'],
        CrossBorderVocabulary::ROYALTY => ['price_basis', 'price_rate_percent'],
        CrossBorderVocabulary::DIVIDEND => ['declared_on', 'payable_on', 'gross_amount', 'shareholding_fact_id'],
    ];

    private const COMMON = ['related_party_id', 'our_side', 'title', 'covers', 'currency_code', 'effective_from', 'effective_to'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: IntercompanyArrangement|null, 1: list<string>}
     */
    public function record(LegalEntity $entity, array $values, User $by): array
    {
        $kind = (string) $values['kind'];
        $terms = self::termsFrom($kind, $values);
        $problems = self::problemsWith($entity, $kind, $terms);

        if ($problems !== []) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($entity, $kind, $terms, $values, $by): IntercompanyArrangement {
            $row = IntercompanyArrangement::query()->create([
                'legal_entity_id' => (int) $entity->id, 'kind' => $kind, ...$terms, 'recorded_by' => (int) $by->id,
            ]);

            // A loan drawn in one sum on one day is the common one, and is recorded as what it is.
            if ($kind === CrossBorderVocabulary::LOAN && ($values['drawn_on'] ?? null) !== null) {
                $this->write($row, CrossBorderVocabulary::DRAW, ['entry_on' => $values['drawn_on'], 'amount' => $terms['principal']], $by);
            }

            $this->say('recorded', $row, $by, ['kind' => $kind]);

            return $row->refresh();
        }), []];
    }

    /**
     * Correct the terms. What it is an agreement about cannot be changed into something else.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: IntercompanyArrangement|null, 1: list<string>}
     */
    public function amend(LegalEntity $entity, IntercompanyArrangement $row, array $values, User $by): array
    {
        $terms = self::termsFrom($row->kind, [...$row->getAttributes(), ...$values]);
        $problems = self::problemsWith($entity, $row->kind, $terms);

        if ($problems === [] && self::fallsOutside($row, (string) $terms['effective_from'], $terms['effective_to'] ?? null)) {
            $problems[] = 'something_was_recorded_outside_those_dates';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $row->forceFill($terms);
        $changed = array_keys($row->getDirty());
        $row->save();

        if ($changed !== []) {
            $this->say('amended', $row, $by, ['changed' => $changed]);
        }

        return [$row->refresh(), []];
    }

    /**
     * Record one thing that happened under it: money drawn or repaid, a cost to share, what a fee
     * is taken of.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: IntercompanyArrangementEntry|null, 1: list<string>}
     */
    public function enter(IntercompanyArrangement $row, array $values, User $by): array
    {
        $kind = (string) $values['kind'];
        $on = (string) $values['entry_on'];
        $shares = $kind === CrossBorderVocabulary::POOLED_COST ? array_values($values['shares'] ?? []) : [];
        $parties = array_map(static fn (array $share): ?int => isset($share['related_party_id']) ? (int) $share['related_party_id'] : null, $shares);

        $problems = array_keys(array_filter([
            'this_is_not_recorded_under_that_kind' => ! in_array($kind, self::entriesOf($row), true),
            // What was lent may come back late. Nothing else happens under an agreement that has ended.
            'it_is_outside_the_dates_of_the_agreement' => $on < $row->effective_from->toDateString()
                || ($row->effective_to !== null && $on > $row->effective_to->toDateString() && $kind !== CrossBorderVocabulary::REPAYMENT),
            'more_is_repaid_than_was_owed' => $kind === CrossBorderVocabulary::REPAYMENT && self::isOverdrawn($row, $on, (string) $values['amount'], -1),
            'more_is_drawn_than_was_agreed' => $kind === CrossBorderVocabulary::DRAW && self::isOverdrawn($row, $on, (string) $values['amount'], 1),
            'say_who_shares_it_and_how_much' => $kind === CrossBorderVocabulary::POOLED_COST && (count($shares) < 2
                || BigDecimal::sum(...array_map(static fn (array $share): string => (string) $share['quantity'], $shares))->isZero()),
            'somebody_is_listed_twice' => count($parties) !== count(array_unique($parties, SORT_REGULAR)),
            'the_party_is_not_on_the_register' => array_filter($parties) !== [] && self::partiesOf($row->legal_entity_id, array_filter($parties)) !== count(array_filter($parties)),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($row, $kind, $values, $shares, $parties, $by): IntercompanyArrangementEntry {
            $entry = $this->write($row, $kind, $values, $by);

            foreach ($shares as $index => $share) {
                $entry->shares()->create([
                    'legal_entity_id' => (int) $row->legal_entity_id,
                    'related_party_id' => $parties[$index],
                    'quantity' => $share['quantity'],
                ]);
            }

            $this->say('entered', $row, $by, ['entry_id' => (int) $entry->id, 'kind' => $kind]);

            return $entry;
        }), []];
    }

    /** Take out an entry somebody mistyped. The trail keeps that it was there. */
    public function strike(IntercompanyArrangement $row, IntercompanyArrangementEntry $entry, User $by): void
    {
        $this->say('entry_struck_out', $row, $by, ['entry_id' => (int) $entry->id, 'kind' => $entry->kind]);
        $entry->delete();
    }

    /**
     * What may be recorded under it. A price that is an amount has no base, and one that is a
     * percentage is never typed in as a fee.
     *
     * @return list<string>
     */
    public static function entriesOf(IntercompanyArrangement $row): array
    {
        return match (true) {
            $row->price_basis === null => CrossBorderVocabulary::ENTRIES_OF[$row->kind],
            $row->price_basis === 'fixed' => [CrossBorderVocabulary::FIXED_FEE],
            default => [CrossBorderVocabulary::PRICE_BASE],
        };
    }

    /** @param  array<string, mixed>  $values */
    private function write(IntercompanyArrangement $row, string $kind, array $values, User $by): IntercompanyArrangementEntry
    {
        return $row->entries()->create([
            'legal_entity_id' => (int) $row->legal_entity_id,
            'kind' => $kind,
            'entry_on' => $values['entry_on'],
            'period_from' => $values['period_from'] ?? null,
            'period_to' => $values['period_to'] ?? null,
            'amount' => $values['amount'],
            'note' => $values['note'] ?? null,
            'recorded_by' => (int) $by->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function termsFrom(string $kind, array $values): array
    {
        $own = self::TERMS_OF[$kind];
        $terms = [];

        foreach ([...self::COMMON, ...array_unique(array_merge(...array_values(self::TERMS_OF)))] as $term) {
            $terms[$term] = in_array($term, self::COMMON, true) || in_array($term, $own, true) ? ($values[$term] ?? null) : null;
        }

        return $terms;
    }

    /**
     * What stands in the way, past what a form already asks for.
     *
     * @param  array<string, mixed>  $terms
     * @return list<string>
     */
    private static function problemsWith(LegalEntity $entity, string $kind, array $terms): array
    {
        $party = $terms['related_party_id'];
        $holding = $terms['shareholding_fact_id'];
        $isPriced = in_array('price_basis', self::TERMS_OF[$kind], true);

        return array_keys(array_filter([
            'choose_who_it_is_with' => $party === null && $kind !== CrossBorderVocabulary::SHARED_EXPENSE,
            'the_party_is_not_on_the_register' => $party !== null && self::partiesOf($entity->id, [(int) $party]) !== 1,
            'fill_in_the_terms_of_this_kind' => match ($kind) {
                CrossBorderVocabulary::LOAN => $terms['principal'] === null || $terms['annual_rate_percent'] === null || $terms['day_count'] === null,
                CrossBorderVocabulary::SHARED_EXPENSE => $terms['allocation_basis'] === null,
                CrossBorderVocabulary::DIVIDEND => $terms['declared_on'] === null || $terms['gross_amount'] === null,
                default => $terms['price_basis'] === null || $terms['covers'] === null,
            },
            'a_percentage_goes_with_a_price_that_is_one' => $isPriced && ($terms['price_basis'] === 'fixed') !== ($terms['price_rate_percent'] === null),
            'it_is_paid_before_it_is_declared' => $terms['payable_on'] !== null && $terms['payable_on'] < ($terms['declared_on'] ?? ''),
            'the_shareholding_is_not_on_this_entity_s_record' => $holding !== null && ! LegalEntityFact::query()
                ->whereKey((int) $holding)->where('legal_entity_id', $entity->id)
                ->where('fact_key', LegalFactKey::SHAREHOLDER)->authoritative()->exists(),
            ...array_fill_keys(CrossBorderRecords::problemsWithDates($terms), true),
        ]));
    }

    /** @param  list<int>  $ids */
    private static function partiesOf(int|string $entityId, array $ids): int
    {
        return RelatedParty::query()->where('legal_entity_id', $entityId)->whereKey(array_unique($ids))
            ->authoritative()->whereNull('superseded_by_id')->count();
    }

    private static function fallsOutside(IntercompanyArrangement $row, string $from, ?string $to): bool
    {
        return $row->entries()->where(static fn ($q) => $q
            ->whereDate('entry_on', '<', $from)
            ->when($to !== null, static fn ($q) => $q->orWhere(static fn ($q) => $q
                ->whereDate('entry_on', '>', $to)->where('kind', '<>', CrossBorderVocabulary::REPAYMENT))))->exists();
    }

    /**
     * Whether a movement would take what is owed below nothing or above what was agreed, on its own
     * day or on any day after it.
     */
    private static function isOverdrawn(IntercompanyArrangement $row, string $on, string $amount, int $sign): bool
    {
        $days = $row->entries()->whereDate('entry_on', '>=', $on)->pluck('entry_on')
            ->map(static fn ($day): string => CarbonImmutable::parse($day)->toDateString())
            ->push($on)->unique();

        foreach ($days as $day) {
            $owed = BigDecimal::of((string) ($row->entries()->whereDate('entry_on', '<=', $day)
                ->selectRaw('coalesce(sum(CASE kind WHEN ? THEN amount ELSE -amount END), 0) as owed', [CrossBorderVocabulary::DRAW])->value('owed') ?? '0'))
                ->plus(BigDecimal::of($amount)->multipliedBy($sign));

            if ($owed->isNegative() || $owed->isGreaterThan((string) $row->principal)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $context */
    private function say(string $what, IntercompanyArrangement $row, User $by, array $context): void
    {
        $this->audit->log('legal.intercompany_arrangement.'.$what, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id, ...$context,
        ], $by);
    }
}
