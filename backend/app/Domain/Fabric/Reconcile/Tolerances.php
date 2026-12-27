<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Money\CurrencyPrecision;
use App\Models\FabricCaseRule;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What difference a company lets pass in one kind of case: what somebody approved, otherwise the smallest coin and not more. */
final class Tolerances
{
    /** @var array<string, FabricCaseRule> */
    private array $inForce;

    public function __construct(int $company)
    {
        $this->inForce = FabricCaseRule::query()->where('legal_entity_id', $company)->where('state', FabricCaseRule::APPROVED)->get()->keyBy('kind')->all();
    }

    /** @return array{0: BigDecimal, 1: ?int} the amount, and the rule it comes from */
    public function of(string $kind, string $currency, BigDecimal $expected): array
    {
        $smallest = $currency === 'pcs' ? BigDecimal::zero() : BigDecimal::one()->withPointMovedLeft(CurrencyPrecision::for($currency));
        $rule = $this->inForce[$kind] ?? null;

        if ($rule === null) {
            return [$smallest, null];
        }

        $amount = $rule->currency === $currency ? BigDecimal::of($rule->amount) : BigDecimal::zero();
        $share = $rule->percent === null ? BigDecimal::zero() : $expected->abs()->multipliedBy($rule->percent)->dividedBy(100, 6, RoundingMode::Down);

        return [BigDecimal::max($smallest, $amount, $share), (int) $rule->id];
    }

    /** Up to where one person alone may accept a difference, or null where nobody said: then nobody alone may. */
    public function byOne(string $currency): ?BigDecimal
    {
        $rule = $this->inForce[FabricCaseRule::BY_HAND] ?? null;

        return $rule?->currency === $currency ? BigDecimal::of($rule->amount) : null;
    }
}
