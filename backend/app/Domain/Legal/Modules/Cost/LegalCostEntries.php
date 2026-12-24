<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Cost;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Risk\FinePayments;
use App\Domain\Money\Money;
use App\Models\LegalCase;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalRiskFine;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;

/**
 * Writing down what the law cost: money spent, or money owed on a date.
 *
 * Nobody writes a forecast here. The audit says which entry changed and which parts of it, and
 * never the amount: reading an amount costs a permission that reading the audit does not.
 */
final readonly class LegalCostEntries
{
    /** What a cost may be tied to, each of them the same entity's. */
    private const LINKS = [
        'legal_obligation_id' => LegalObligation::class,
        'legal_case_id' => LegalCase::class,
        'legal_entity_registration_id' => LegalEntityRegistration::class,
        // The decision of an authority this paid. It comes from the page of the risk and stays with it.
        'legal_risk_fine_id' => LegalRiskFine::class,
    ];

    public function __construct(private LegalEntityContext $entities, private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: LegalCost|null, 1: list<string>}
     */
    public function record(LegalEntity $entity, array $input, User $by): array
    {
        [$row, $problems] = $this->read((int) $entity->id, $input);

        if ($problems !== []) {
            return [null, $problems];
        }

        $cost = LegalCost::query()->create([
            ...$row,
            'legal_entity_id' => $entity->id,
            'recorded_at' => now(),
            'recorded_by' => $by->id,
        ]);
        $this->log('legal.cost.recorded', $cost, array_keys(array_filter($row, static fn ($value): bool => $value !== null)), $by, null);

        return [$cost->refresh(), []];
    }

    /**
     * A committed fee that has been paid becomes money spent, on the day it was paid.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: LegalCost|null, 1: list<string>}
     */
    public function revise(LegalCost $cost, array $input, User $by): array
    {
        $as = [
            'category' => $cost->category,
            'state' => $cost->state,
            'amount' => (string) $cost->amount,
            'currency' => $cost->currency,
            'on_date' => ($cost->incurred_on ?? $cost->due_on)?->toDateString(),
            'period_start' => $cost->period_start?->toDateString(),
            'period_end' => $cost->period_end?->toDateString(),
            'reference' => $cost->reference,
            'description' => $cost->description,
            'description_ar' => $cost->description_ar,
            ...$cost->only(array_keys(self::LINKS)),
        ];
        [$row, $problems] = $this->read((int) $cost->legal_entity_id, [...$as, ...$input], $cost);

        if ($problems !== []) {
            return [null, $problems];
        }

        $was = (string) $cost->state;
        $cost->fill($row);
        $changed = array_keys($cost->getDirty());
        $cost->save();

        if ($changed !== []) {
            $this->log('legal.cost.revised', $cost, $changed, $by, $was);
        }

        return [$cost->refresh(), []];
    }

    /** @return list<string> */
    public function remove(LegalCost $cost, User $by): array
    {
        if (! $this->entities->isGranted((int) $cost->legal_entity_id)) {
            return ['unknown:legal_entity'];
        }

        $this->log('legal.cost.removed', $cost, [], $by, (string) $cost->state);
        $cost->delete();

        return [];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  LegalCost|null  $was  the cost as it is, where one is written again
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function read(int $entityId, array $input, ?LegalCost $was = null): array
    {
        if (! $this->entities->isGranted($entityId)) {
            return [[], ['unknown:legal_entity']];
        }

        $problems = [];

        foreach (['category', 'state', 'amount', 'currency', 'on_date'] as $needed) {
            if (blank($input[$needed] ?? null)) {
                $problems[] = 'required:'.$needed;
            }
        }

        if ($problems !== []) {
            return [[], $problems];
        }

        $state = (string) $input['state'];
        $amount = self::amount($input['amount']);
        $on = self::day($input['on_date']);
        $from = blank($input['period_start'] ?? null) ? $on : self::day($input['period_start']);
        $to = blank($input['period_end'] ?? null) ? ($from ?? $on) : self::day($input['period_end']);

        $problems = array_keys(array_filter([
            'unknown:category' => ! in_array($input['category'], LegalCostVocabulary::CATEGORIES, true),
            'unknown:state' => ! in_array($state, LegalCostVocabulary::STATES, true),
            'invalid:amount' => $amount === null,
            'invalid:currency' => preg_match('/^[A-Z]{3}$/', strtoupper((string) $input['currency'])) !== 1,
            'invalid:on_date' => $on === null,
            'invalid:period_start' => $from === null,
            'invalid:period_end' => $to === null,
            // Money that will be spent is owed. Only money already gone is spent.
            'in_the_future:on_date' => $on !== null && $state === LegalCostVocabulary::INCURRED
                && (new EntityClock)->isYetToCome(LegalEntity::query()->findOrFail($entityId), $on->toDateString()),
            'before_it_starts:period_end' => $from !== null && $to !== null && $to->lessThan($from),
        ]));

        $links = [];

        foreach (self::LINKS as $column => $class) {
            $id = $input[$column] ?? null;
            $links[$column] = $id === null ? null : (int) $id;

            if ($id !== null && ! $class::query()->where('legal_entity_id', $entityId)->whereKey((int) $id)->exists()) {
                $problems[] = 'unknown:'.$column;
            }
        }

        if ($problems === [] && $amount !== null && $links['legal_risk_fine_id'] !== null) {
            $problems = self::aboutTheFine($links['legal_risk_fine_id'], (string) $input['category'], $amount, strtoupper((string) $input['currency']), $was);
        }

        if ($problems !== []) {
            return [[], $problems];
        }

        $said = self::text($input['description'] ?? null) ?? self::text($input['description_ar'] ?? null);

        return [[
            'category' => $input['category'],
            'state' => $state,
            'amount' => (string) $amount,
            'currency' => strtoupper((string) $input['currency']),
            'period_start' => $from?->toDateString(),
            'period_end' => $to?->toDateString(),
            'incurred_on' => $state === LegalCostVocabulary::INCURRED ? $on?->toDateString() : null,
            'due_on' => $state === LegalCostVocabulary::COMMITTED ? $on?->toDateString() : null,
            'reference' => self::text($input['reference'] ?? null),
            // Both languages or neither, so one stands in until the other is written.
            'description' => $said,
            'description_ar' => self::text($input['description_ar'] ?? null) ?? $said,
            ...$links,
        ], []];
    }

    /**
     * What pays a fine is a penalty, in the currency of the fine and no more than is left of it.
     *
     * @return list<string>
     */
    private static function aboutTheFine(int $id, string $category, BigDecimal $amount, string $currency, ?LegalCost $was): array
    {
        $named = LegalRiskFine::query()->findOrFail($id);
        // A later decision may have taken over from the one it was paid on. What is left is of what stands.
        $fine = LegalRiskFine::query()->standing()->where('legal_risk_id', $named->legal_risk_id)->first() ?? $named;
        $isSmaller = $was?->legal_risk_fine_id !== null && $was->currency === $currency && ! $amount->isGreaterThan((string) $was->amount);
        $left = $isSmaller ? null : FinePayments::left($fine, $was === null ? null : (int) $was->id)->money();

        return array_keys(array_filter([
            'a_fine_is_paid_as_a_penalty:category' => $category !== LegalCostVocabulary::PENALTY_PAID,
            'not_the_currency_of_the_fine:currency' => ! $isSmaller && $currency !== $fine->currency,
            'more_than_is_left_of_the_fine:amount' => $left !== null && $currency === $left->currency && $amount->isGreaterThan($left->toDecimalString()),
        ]));
    }

    private static function amount(mixed $written): ?BigDecimal
    {
        if (! is_string($written) && ! is_int($written)) {
            return null;
        }

        try {
            $amount = BigDecimal::of(trim((string) $written))->strippedOfTrailingZeros();
        } catch (MathException) {
            return null;
        }

        // A seventh place would be rounded away without anybody being told.
        return $amount->isPositive() && $amount->getScale() <= Money::SCALE && $amount->isLessThan(Money::TOO_LARGE) ? $amount : null;
    }

    private static function day(mixed $written): ?CarbonImmutable
    {
        return is_string($written) && CarbonImmutable::hasFormat($written, 'Y-m-d')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $written) ?: null
            : null;
    }

    private static function text(mixed $written): ?string
    {
        return is_string($written) && trim($written) !== '' ? trim($written) : null;
    }

    /** @param  list<string>  $parts */
    private function log(string $action, LegalCost $cost, array $parts, User $by, ?string $was): void
    {
        $this->audit->log($action, $cost, $was === $cost->state ? [] : ['state' => ['from' => $was, 'to' => $cost->state]],
            ['legal_entity_id' => (int) $cost->legal_entity_id, 'parts' => $parts], $by);
    }
}
