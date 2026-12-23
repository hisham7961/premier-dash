<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Money\CurrencyPrecision;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalTaxAdjustment;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The adjustments somebody recorded between the accounting profit and the taxable one.
 *
 * A row names what the adjustment is about and what it came to in the books. The share of it that
 * counts is the approved rule's, read when the tax is worked out.
 */
final readonly class TaxAdjustments
{
    public function __construct(
        private AuditLogger $audit,
        private RatesForEntity $rates = new RatesForEntity,
    ) {}

    /**
     * @param  Book|int  $book  whose books: a company's by its number, or an entity's own
     * @return Collection<int, LegalTaxAdjustment>
     */
    public function standing(LegalEntity $entity, Book|int $book, string $from, string $to): Collection
    {
        return Book::of($book)->narrow(LegalTaxAdjustment::query())
            ->with('recorder')
            ->where('legal_entity_id', $entity->id)
            ->where('tax_type', TaxType::CORPORATE_INCOME)
            ->whereDate('period_from', $from)
            ->whereDate('period_to', $to)
            ->standing()
            ->orderBy('id')
            ->get();
    }

    /**
     * Whose tax it is an adjustment to follows from the rule named. Without one, or where two places
     * have a rule under one name, it is the place asked for, or the entity's own.
     *
     * @param  array{company_id?: ?int, period_from: string, period_to: string, direction: string, name: string, rule_key?: ?string, amount?: ?string, basis: string, jurisdiction_id?: ?int}  $input
     * @return array{0: ?LegalTaxAdjustment, 1: list<string>}
     */
    public function record(LegalEntity $entity, array $input, User $by): array
    {
        $whose = EntityBooks::named($entity, $input['company_id'] ?? null);

        if ($whose === null) {
            return [null, ['not_these_books']];
        }

        if ($entity->jurisdiction_id === null) {
            return [null, ['no_jurisdiction']];
        }

        $book = Book::of($whose);
        $currency = EntityBooks::currencyOf($whose);

        if ($currency === null) {
            return [null, ['currency_not_said']];
        }

        $amount = $input['amount'] ?? null;
        $ruleKey = $input['rule_key'] ?? null;
        $problems = [];

        if ($amount !== null && BigDecimal::of($amount)->strippedOfTrailingZeros()->getScale() > CurrencyPrecision::for($currency)) {
            $problems[] = 'more_decimals_than_the_currency_has';
        }

        $under = array_values(array_filter(
            $ruleKey === null ? [] : $this->rulesFor($entity, $input['direction'], $input['period_to']),
            static fn (array $rule): bool => $rule['key'] === $ruleKey && in_array($input['jurisdiction_id'] ?? null, [null, $rule['jurisdiction_id']], true),
        ));

        if ($ruleKey !== null && $under === []) {
            $problems[] = 'not_an_approved_rule_for_this';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $place = $this->placeOf($entity, $input, array_column($under, 'jurisdiction_id'));

        return [DB::transaction(function () use ($entity, $book, $input, $currency, $amount, $ruleKey, $place, $by): LegalTaxAdjustment {
            $row = LegalTaxAdjustment::query()->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $book->companyId,
                'jurisdiction_id' => $place,
                'tax_type' => TaxType::CORPORATE_INCOME,
                'period_from' => $input['period_from'],
                'period_to' => $input['period_to'],
                'direction' => $input['direction'],
                'name' => trim($input['name']),
                'rule_key' => $ruleKey,
                'amount' => $amount,
                'currency_code' => $currency,
                'basis' => trim($input['basis']),
                'recorded_by' => $by->id,
                'recorded_at' => CarbonImmutable::now(),
            ]);

            $this->audit->log('legal.tax_adjustment_recorded', $row, context: [
                'legal_entity_id' => (int) $entity->id, 'direction' => $row->direction,
                'rule' => $ruleKey, 'amount_is_known' => $amount !== null,
            ], actor: $by, companyId: $book->companyId);

            return $row;
        }), []];
    }

    /**
     * @param  array{period_to: string, jurisdiction_id?: ?int}  $input
     * @param  list<int>  $under  where the rule named is the law
     */
    private function placeOf(LegalEntity $entity, array $input, array $under): int
    {
        $own = (int) $entity->jurisdiction_id;
        $taxing = $under !== [] ? $under : ProfitTaxPlaces::of($entity, $input['period_to'], $this->rates)->ids();
        $asked = $input['jurisdiction_id'] ?? null;

        return match (true) {
            $asked !== null && in_array((int) $asked, $taxing, true) => (int) $asked,
            in_array($own, $taxing, true) => $own,
            default => $taxing[0] ?? $own,
        };
    }

    /** Taken out of the working, and kept with who took it out and why. */
    public function remove(LegalTaxAdjustment $adjustment, User $by, string $reason): bool
    {
        return DB::transaction(function () use ($adjustment, $by, $reason): bool {
            $row = LegalTaxAdjustment::query()->lockForUpdate()->find($adjustment->id);

            if (! $row instanceof LegalTaxAdjustment || $row->removed_at !== null) {
                return false;
            }

            $row->forceFill(['removed_by' => $by->id, 'removed_at' => CarbonImmutable::now(), 'removal_reason' => trim($reason)])->save();

            $this->audit->log('legal.tax_adjustment_removed', $row, context: [
                'legal_entity_id' => (int) $row->legal_entity_id,
            ], actor: $by, companyId: $row->book()->companyId);

            return true;
        });
    }

    /**
     * The approved rules an adjustment in this direction may be made under, for a period, in every
     * place that taxes the entity's profit.
     *
     * @return list<array{key: string, title: string, title_ar: string, version_id: int|null, rate: string|null, verdict: string, missing: list<string>, clash: bool, jurisdiction_id: int, place: string, place_ar: string}>
     */
    public function rulesFor(LegalEntity $entity, string $direction, string $on): array
    {
        $found = [];

        foreach ($entity->jurisdiction_id === null ? [] : ProfitTaxPlaces::of($entity, $on, $this->rates)->taxing as $place) {
            foreach ($this->rates->all($entity, (int) $place->id, $on, TaxType::CORPORATE_INCOME, self::basisOf($direction)) as $rule) {
                if ($rule['verdict'] !== RuleEvaluator::NO) {
                    $found[] = [
                        ...$rule, 'jurisdiction_id' => (int) $place->id,
                        'place' => (string) $place->name, 'place_ar' => (string) ($place->name_ar ?? $place->name),
                    ];
                }
            }
        }

        return $found;
    }

    public static function basisOf(string $direction): string
    {
        return $direction === LegalTaxAdjustment::ADDED_BACK ? RateBasis::ADDED_BACK : RateBasis::LEFT_OUT;
    }

    /**
     * The other periods of these books that have adjustments of their own, the latest first. Each
     * counts for its own period only, so a year's are not found under one of its quarters.
     *
     * @param  Book|int  $book  whose books: a company's by its number, or an entity's own
     * @return list<array{from: string, to: string, count: int}>
     */
    public function elsewhere(LegalEntity $entity, Book|int $book, string $from, string $to): array
    {
        return Book::of($book)->narrow(LegalTaxAdjustment::query())
            ->where('legal_entity_id', $entity->id)
            ->where('tax_type', TaxType::CORPORATE_INCOME)
            ->standing()
            ->orderByDesc('period_to')
            ->orderBy('period_from')
            ->get()
            ->groupBy(static fn (LegalTaxAdjustment $row): string => $row->period_from->toDateString().' '.$row->period_to->toDateString())
            ->forget($from.' '.$to)
            ->map(static fn (Collection $rows): array => [
                'from' => $rows[0]->period_from->toDateString(),
                'to' => $rows[0]->period_to->toDateString(),
                'count' => $rows->count(),
            ])
            ->values()
            ->all();
    }
}
