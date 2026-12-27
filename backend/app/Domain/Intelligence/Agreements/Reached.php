<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use Brick\Math\BigDecimal;

/** How far something came by the steps: what follows from it, and what is missing to the next one. */
final readonly class Reached
{
    private function __construct(public BigDecimal $earned, public ?Step $step, public ?Step $next, public ?BigDecimal $missing, public ?BigDecimal $thenEarned) {}

    public static function of(Bargain $its, BigDecimal $amount, BigDecimal $pieces): self
    {
        $measured = $its->measure === Bargain::AMOUNT ? $amount : $pieces;
        $step = array_find(array_reverse($its->steps), static fn (Step $one): bool => $one->isReachedBy($measured));
        $next = array_find($its->steps, static fn (Step $one): bool => ! $one->isReachedBy($measured));
        // What follows at the next step is only known where the step itself says how much it is a share of.
        $then = $next === null || ($its->measure === Bargain::PIECES && $next->percent !== null) || ($its->measure === Bargain::AMOUNT && $next->each !== null) ? null
            : self::earned($its, BigDecimal::of($next->from), BigDecimal::of($next->from), $next);

        return new self(self::earned($its, $amount, $pieces, $step), $step, $next, $next === null ? null : BigDecimal::of($next->from)->minus($measured), $then);
    }

    private static function earned(Bargain $its, BigDecimal $amount, BigDecimal $pieces, ?Step $step): BigDecimal
    {
        if ($step === null) {
            return BigDecimal::zero();
        }

        if ($its->on === Bargain::WHOLE) {
            return $step->gives($amount, $pieces);
        }

        // Each slice by the step it lies in: what is below the first one brings nothing.
        $measured = $its->measure === Bargain::AMOUNT ? $amount : $pieces;
        $sum = BigDecimal::zero();

        foreach ($its->steps as $at => $one) {
            $upTo = isset($its->steps[$at + 1]) ? BigDecimal::min($measured, BigDecimal::of($its->steps[$at + 1]->from)) : $measured;
            $slice = $upTo->minus($one->from);
            $sum = $slice->isPositive() ? $sum->plus($one->gives($slice, $slice)) : $sum;
        }

        return $sum;
    }
}
