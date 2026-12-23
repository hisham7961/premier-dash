<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Legal\FactField;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Who shares in a declared dividend, and how much of it is each one's.
 *
 * The owners are those the register had on the record day. A decision that names none is read on its
 * own day, and only where the owners were the same on every day until it is paid: then no choice of a
 * day would change what anybody is due. Otherwise nobody is given a part, because which owners were
 * meant is for the company to say.
 *
 * Nobody is given a part either where the owners on record do not come to the whole company. A part
 * worked out from them would be somebody else's money.
 */
final readonly class DividendSplit
{
    /** The decision says which day the owners are read on. */
    public const RECORD_DAY = 'record_day';

    /** It does not, and every day it could have meant has the same owners. */
    public const ANY_DAY = 'any_day';

    /** Why nobody is given a part, each with a sentence of its own. */
    public const REASONS = ['no_day', 'owners_changed', 'no_owners_recorded', 'owners_over_one_hundred', 'several_classes', 'owners_incomplete'];

    /**
     * @param  string|null  $unknown  how much of the company nobody is recorded for, where that is why
     * @param  list<array{holding: LegalEntityFact, percentage: ?string, due: ?Money}>  $owners  the largest first.
     *                                                                                           Where nobody has a part, everybody a payment can have been to
     */
    private function __construct(
        public Money $total,
        public ?string $day,
        public ?string $chosen,
        public ?string $because,
        public ?string $unknown,
        public array $owners,
    ) {}

    /** Null where the decision does not say how much was declared. */
    public static function of(LegalGovernanceAct $act, string $today): ?self
    {
        $total = self::totalOf($act);

        if ($total === null) {
            return null;
        }

        $said = (array) $act->particulars;
        $entityId = (int) $act->legal_entity_id;
        $recordDay = ActField::dateIn($said, 'record_date');
        $decidedOn = $act->decided_on?->toDateString();

        if ($recordDay !== null) {
            return self::on($total, OwnershipRegister::on($entityId, $recordDay), $recordDay, self::RECORD_DAY);
        }

        if ($decidedOn === null) {
            return self::nobody($total, 'no_day', [OwnershipRegister::on($entityId, $today)]);
        }

        $until = max($decidedOn, ActField::dateIn($said, 'payment_date') ?? $today);
        $registers = array_map(
            static fn (string $day): array => OwnershipRegister::on($entityId, $day),
            [$decidedOn, ...OwnershipRegister::daysItMoved($entityId, $decidedOn, $until)],
        );

        return count(array_unique(array_map(self::signature(...), $registers))) > 1
            ? self::nobody($total, 'owners_changed', $registers)
            : self::on($total, $registers[0], $decidedOn, self::ANY_DAY);
    }

    /** What the owners decided to pay out, null for a decision that declares no dividend. */
    public static function totalOf(LegalGovernanceAct $act): ?Money
    {
        $said = is_array($act->particulars) ? $act->particulars : [];
        $amount = FactField::decimal($said['total_amount'] ?? null);

        return $act->kind !== GovernanceActKind::DIVIDEND_DECLARATION || $amount === null || ! is_string($said['currency'] ?? null)
            ? null
            : Money::of($amount, $said['currency']);
    }

    /** The holding a payment was made on, as the register has it today: a row found wrong gave way to another. */
    public static function asItIsNow(LegalEntityFact $holding): LegalEntityFact
    {
        $seen = [];

        while ($holding->withdrawn_at !== null && $holding->superseded_by_id !== null && ! isset($seen[(int) $holding->id])) {
            $seen[(int) $holding->id] = true;
            $next = LegalEntityFact::query()->where('legal_entity_id', $holding->legal_entity_id)->whereKey($holding->superseded_by_id)->first();

            if ($next === null) {
                break;
            }

            $holding = $next;
        }

        return $holding;
    }

    /** @param  array<string, mixed>  $register  as `OwnershipRegister::on()` answers it */
    private static function on(Money $total, array $register, string $day, string $chosen): self
    {
        $because = match (true) {
            $register['classes'] === [] => 'no_owners_recorded',
            $register['state'] === OwnershipRegister::OVER => 'owners_over_one_hundred',
            // How a total is shared between two classes is in the company's articles and not here.
            count($register['classes']) > 1 => 'several_classes',
            $register['state'] !== OwnershipRegister::COMPLETE => 'owners_incomplete',
            default => null,
        };

        return new self(
            $total, $day, $chosen, $because,
            $because === 'owners_incomplete' ? $register['classes'][0]['unknown'] : null,
            $because === null ? self::shared($total, $register['classes'][0]['holders']) : self::withoutAPart([$register]),
        );
    }

    /** @param  list<array<string, mixed>>  $registers */
    private static function nobody(Money $total, string $because, array $registers): self
    {
        return new self($total, null, null, $because, null, self::withoutAPart($registers));
    }

    /**
     * Parts that add up to the total to the smallest coin. Each is rounded down, and the coins left over
     * go one by one to whoever lost the most by it, so that no owner is given less than a smaller one.
     *
     * @param  list<LegalEntityFact>  $holders  who together hold the whole company
     * @return list<array{holding: LegalEntityFact, percentage: string, due: Money}>
     */
    private static function shared(Money $total, array $holders): array
    {
        usort($holders, static fn (LegalEntityFact $one, LegalEntityFact $other): int => self::share($other)->compareTo(self::share($one)) ?: $one->id <=> $other->id);

        $places = CurrencyPrecision::for($total->currency);
        $over = $whole = $total->amount->toScale($places, RoundingMode::HalfUp);
        $parts = $lost = [];

        foreach ($holders as $at => $holding) {
            $hundredfold = $whole->multipliedBy(self::share($holding));
            $parts[$at] = $hundredfold->dividedBy(100, $places, RoundingMode::Down);
            $lost[$at] = $hundredfold->minus($parts[$at]->multipliedBy(100));
            $over = $over->minus($parts[$at]);
        }

        $coin = BigDecimal::ofUnscaledValue(1, $places);
        $order = array_keys($lost);
        usort($order, static fn (int $one, int $other): int => $lost[$other]->compareTo($lost[$one]) ?: $one <=> $other);

        foreach ($order as $at) {
            if ($over->isPositive()) {
                $parts[$at] = $parts[$at]->plus($coin);
                $over = $over->minus($coin);
            }
        }

        return array_map(static fn (LegalEntityFact $holding, BigDecimal $part): array => [
            'holding' => $holding,
            'percentage' => (string) self::share($holding)->strippedOfTrailingZeros(),
            'due' => Money::of($part, $total->currency),
        ], $holders, $parts);
    }

    /**
     * @param  list<array<string, mixed>>  $registers
     * @return list<array{holding: LegalEntityFact, percentage: ?string, due: null}>
     */
    private static function withoutAPart(array $registers): array
    {
        $found = [];

        foreach ($registers as $register) {
            foreach ($register['classes'] as $class) {
                foreach ($class['holders'] as $holding) {
                    $found[(int) $holding->id] = [
                        'holding' => $holding,
                        'percentage' => count($registers) > 1 ? null : (string) self::share($holding)->strippedOfTrailingZeros(),
                        'due' => null,
                    ];
                }
            }
        }

        return array_values($found);
    }

    /** Who held how much of what, so that two days can be told apart by their owners and not by their rows. */
    private static function signature(array $register): string
    {
        $held = [];

        foreach ($register['classes'] as $class) {
            foreach ($class['holders'] as $holding) {
                $held[] = implode('|', [
                    OwnershipRegister::classOf($holding->value ?? []),
                    mb_strtolower(trim((string) ($holding->value['name'] ?? ''))),
                    (string) ($holding->value['holder_entity_id'] ?? ''),
                    (string) self::share($holding)->strippedOfTrailingZeros(),
                ]);
            }
        }

        sort($held);

        return implode("\n", $held);
    }

    private static function share(LegalEntityFact $holding): BigDecimal
    {
        return FactField::decimal($holding->value['percentage'] ?? null) ?? BigDecimal::zero();
    }
}
