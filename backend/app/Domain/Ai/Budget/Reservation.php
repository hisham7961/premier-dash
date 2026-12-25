<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Domain\Ai\Gateway\Charged;
use App\Models\AiSpend;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * A hold taken against the budget before a request goes out.
 *
 * It has to be settled or released. A reservation left behind holds money nobody spent and
 * eventually refuses calls the owner could afford, which is why `BudgetKeeper` sweeps stale
 * ones rather than trusting every path to finish tidily — a timeout is exactly the case where
 * a path does not.
 *
 * One question can take several calls, and they are one reservation. It knows what the calls that
 * were answered came to and what the one under way may cost; `BudgetKeeper::hold()` asks for each
 * next one. A call the gateway put no price on counts at its estimate, and the sum then says that it
 * is not a measured one.
 */
final class Reservation
{
    /** What the answered calls came to. */
    private BigDecimal $charged;

    /** Whether the gateway priced every one of them. */
    private bool $priced = true;

    private int $answers = 0;

    /** What the call under way may cost, or null where none is. */
    private ?BigDecimal $underWay;

    private ?int $promptTokens = null;

    private ?int $completionTokens = null;

    private ?string $callId = null;

    public function __construct(
        public readonly AiSpend $row,
        public readonly string $estimate,
        /** Whose work in which office it is for, with what bounded it when it was held. */
        public readonly ?ChargedTo $account = null,
    ) {
        $this->charged = BigDecimal::zero();
        $this->underWay = BigDecimal::of($estimate);
    }

    public function id(): int
    {
        return (int) $this->row->id;
    }

    /** The call under way came back, or is known to have been charged for. */
    public function answered(Charged $call): void
    {
        $known = $call->cost !== null && is_numeric($call->cost);

        $this->charged = $this->charged->plus($known ? BigDecimal::of($call->cost) : ($this->underWay ?? BigDecimal::zero()));
        $this->priced = $this->priced && $known;
        $this->underWay = null;
        $this->answers++;
        $this->promptTokens = $call->promptTokens === null ? $this->promptTokens : (int) $this->promptTokens + $call->promptTokens;
        $this->completionTokens = $call->completionTokens === null ? $this->completionTokens : (int) $this->completionTokens + $call->completionTokens;
        $this->callId ??= $call->callId;
    }

    /** One more call is allowed, and may cost this much. */
    public function goesOnWith(string $estimate): void
    {
        $this->underWay = BigDecimal::of($estimate);
    }

    public function wasAnswered(): bool
    {
        return $this->answers > 0;
    }

    public function isWaiting(): bool
    {
        return $this->underWay !== null;
    }

    /** Everything it has cost so far. */
    public function charged(): BigDecimal
    {
        return $this->charged;
    }

    /** The same as a price somebody measured, or null where one call of it was never priced. */
    public function cost(): ?string
    {
        return $this->priced && $this->answers > 0 ? $this->charged->toScale(6, RoundingMode::Up)->__toString() : null;
    }

    public function promptTokens(): ?int
    {
        return $this->promptTokens;
    }

    public function completionTokens(): ?int
    {
        return $this->completionTokens;
    }

    public function callId(): ?string
    {
        return $this->callId;
    }
}
