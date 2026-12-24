<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Intelligence\Feasibility\CapitalNeed;
use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectFigures;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\StrategyCapitalOption;

/**
 * What an option takes and what it would bring, worked out from its plan each time it is read.
 *
 * An option without a plan has the amount somebody stated and nothing else: no return and no month it pays back in.
 */
final readonly class OptionInFigures
{
    /**
     * @param  Metric  $need  in the currency of the option
     * @param  Metric|null  $most  the same where it goes worse, or null where nobody said
     */
    private function __construct(public Metric $need, public ?Metric $most, public ?ProjectFigures $figures) {}

    public static function of(StrategyCapitalOption $option): self
    {
        if ($option->plan !== null) {
            try {
                $figures = app(ProjectEngine::class)->work(ProjectPlan::of($option->plan), CompanyAuthority::companiesBehind((int) $option->legal_entity_id)[0] ?? null);
            } catch (InvalidProjectPlan $refused) {
                // Taken when it was written, and by the rules of today no plan any more.
                // @redaction-exempt: our own sentence about one field of a plan. It quotes no record and no fault.
                return new self(Metric::missing(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, $refused->getMessage(), $refused->arabic), null, null);
            }

            $need = CapitalNeed::of($figures->base());
            $worst = $figures->worst() === null ? null : CapitalNeed::of($figures->worst());

            // A worse case that takes less, because less is bought, does not lower what has to be at hand.
            return new self($need, $worst?->money() !== null && $need->money() !== null && $worst->money()->compareTo($need->money()) < 0 ? $need : $worst, $figures);
        }

        if ($option->amount === null) {
            $said = Said::of('strategy_group.capital.nobody_said');

            return new self(Metric::missing(Unavailable::NOBODY_RECORDED_IT, $said->in('en'), $said->in('ar')), null, null);
        }

        $said = Said::of('strategy_group.capital.stated', ['basis' => Said::of('strategy_group.capital.basis.'.$option->amount_basis), 'source' => $option->amount_source]);
        $stated = static fn (string $amount): Metric => Metric::estimated(Money::of($amount, $option->currency), $said->in('en'), [], $said->in('ar'));

        return new self($stated((string) $option->amount), $option->amount_high === null ? null : $stated((string) $option->amount_high), null);
    }

    /** The month it would begin in, `Y-m`. */
    public function beginsIn(StrategyCapitalOption $option): ?string
    {
        return $this->figures === null ? $option->starts_on?->format('Y-m') : substr($this->figures->plan->startsOn, 0, 7);
    }

    /** @return array<string, int> how many amounts it rests on, by how each is known */
    public function restsOn(StrategyCapitalOption $option): array
    {
        return match (true) {
            $this->figures !== null => AmountBasis::countedIn($this->figures->plan->lines),
            $option->amount !== null => [$option->amount_basis => 1],
            default => [],
        };
    }
}
