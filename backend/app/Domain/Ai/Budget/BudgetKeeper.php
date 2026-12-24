<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\Charged;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The gate in front of a paid call, and the ledger behind it.
 *
 * Spending is checked **before** the request, not totted up after. The obvious design — call
 * the model, record what it cost, compare the total with the limit — has a race in it that
 * costs real money: two requests both read a budget with room in it, both proceed, and the
 * limit is passed by however many requests were in flight. The brief asks for *atomic
 * reservations* for that reason, and this is what one looks like:
 *
 * 1. Open a transaction and **lock the budget row**. Everyone reserving against the same
 *    budget queues here, so no two readers see the same remaining balance.
 * 2. Add up what is already held or spent in the window, with the held and the spent counted
 *    the same way — a reservation that has not settled yet is money that is going to be gone.
 * 3. Refuse if the estimate does not fit. A refusal is a refusal: there is no "just this once"
 *    and no fallback to a cheaper model chosen here, because the owner set a number.
 * 4. Write the hold and commit.
 *
 * Two rules sit underneath all of it.
 *
 * **A price nobody recorded cannot be budgeted against.** Where a budget applies and the
 * model's price is unknown, the call is refused rather than estimated at zero — the same
 * reasoning that makes a missing cost unknown everywhere else in this module.
 *
 * **No paid call happens by accident.** The mock provider reserves nothing, so the whole test
 * suite and every development run cost nothing and need no budget to be configured.
 */
final class BudgetKeeper
{
    /** A hold older than this was abandoned by a request that died. */
    private const STALE_HOLD_MINUTES = 15;

    /** Said where the ceiling for one request is what refused, and not a budget that is spent. */
    public const MORE_THAN_ONE_MAY_COST = [
        'en' => 'This would cost more than one request to the assistant may. Waiting will not help; ask for less, or have the ceiling raised.',
        'ar' => 'سيكلّف هذا أكثر مما يُسمح به للطلب الواحد إلى المساعد. الانتظار لا يُجدي؛ اطلب أقل، أو يُرفع السقف.',
    ];

    /**
     * Hold the estimated cost of a call, or refuse.
     *
     * @param  int  $webSearches  how often the model may search the web for it, which is charged by the search
     * @param  string|null  $ceiling  the most one request may cost, where the owner set that for its routing profile
     *
     * @throws AiGatewayException
     */
    public function reserve(
        AiModel $model,
        User $user,
        int $promptTokens,
        int $completionTokens,
        ?string $purpose = null,
        int $webSearches = 0,
        ?string $ceiling = null,
    ): Reservation {
        // The mock provider is free and local. Nothing is held for it, so development and the
        // test suite never need a budget configured — and never spend anything either.
        if ($model->provider?->isMock() ?? false) {
            return new Reservation(
                AiSpend::query()->create([
                    'ai_model_id' => $model->id,
                    'user_id' => $user->id,
                    'state' => AiSpend::RESERVED,
                    'estimated_cost' => '0',
                    'purpose' => $purpose,
                    'reserved_at' => CarbonImmutable::now(),
                ]),
                '0',
            );
        }

        $budgets = $this->budgetsFor($user);
        $estimate = $this->estimate($model, $promptTokens, $completionTokens, $budgets !== [] || $ceiling !== null, $webSearches);
        self::mustStayUnder($ceiling, BigDecimal::of($estimate));

        if ($budgets === []) {
            // Nothing is capped, so nothing is held — but the call is still recorded, because a
            // budget set tomorrow should be able to say what last month cost.
            return new Reservation(
                AiSpend::query()->create([
                    'ai_model_id' => $model->id,
                    'user_id' => $user->id,
                    'state' => AiSpend::RESERVED,
                    'estimated_cost' => $estimate,
                    'purpose' => $purpose,
                    'reserved_at' => CarbonImmutable::now(),
                ]),
                $estimate,
            );
        }

        return DB::transaction(function () use ($budgets, $model, $user, $estimate, $purpose): Reservation {
            $this->sweepStaleHolds();

            $this->mustFit($budgets, BigDecimal::of($estimate));

            return new Reservation(
                AiSpend::query()->create([
                    'ai_model_id' => $model->id,
                    'user_id' => $user->id,
                    'state' => AiSpend::RESERVED,
                    'estimated_cost' => $estimate,
                    'purpose' => $purpose,
                    'reserved_at' => CarbonImmutable::now(),
                ]),
                $estimate,
            );
        });
    }

    /**
     * Hold the cost of one more call of the same question, or refuse.
     *
     * Asked under the same lock as the first one, of everything the question has cost and of what the
     * next call may. What it holds already is its own and is not counted against it twice.
     *
     * @throws AiGatewayException when it does not fit; what was spent stays held until it is closed
     */
    public function hold(Reservation $reservation, AiModel $model, User $user, int $promptTokens, int $completionTokens, ?string $ceiling = null): void
    {
        if ($model->provider?->isMock() ?? false) {
            $reservation->goesOnWith('0');

            return;
        }

        $budgets = $this->budgetsFor($user);
        $next = $this->estimate($model, $promptTokens, $completionTokens, $budgets !== [] || $ceiling !== null);
        $inAll = $reservation->charged()->plus($next);
        self::mustStayUnder($ceiling, $inAll);

        DB::transaction(function () use ($budgets, $reservation, $inAll): void {
            $this->mustFit($budgets, $inAll, $reservation->id());
            $reservation->row->forceFill(['estimated_cost' => self::held($inAll)])->save();
        });

        $reservation->goesOnWith($next);
    }

    /**
     * A call of this question came back.
     *
     * Written down at once: should this process die before the question is closed, what was paid is on
     * record and is not given back.
     */
    public function answered(Reservation $reservation, Charged $call): void
    {
        $reservation->answered($call);

        $reservation->row->forceFill([
            'estimated_cost' => self::held($reservation->charged()),
            'prompt_tokens' => $reservation->promptTokens(),
            'completion_tokens' => $reservation->completionTokens(),
            'call_id' => $reservation->callId(),
        ])->save();
    }

    /**
     * The question is over: every call of it, settled as one.
     *
     * Where the gateway left one of them without a price the row stands at what the others cost and
     * the estimate of that one, and says that it was not measured.
     */
    public function close(Reservation $reservation): AiSpend
    {
        return $this->settle(
            $reservation,
            $reservation->cost(),
            $reservation->promptTokens(),
            $reservation->completionTokens(),
            $reservation->callId(),
        );
    }

    /**
     * Something failed while a hold stood. The one way out of it, for whoever took one.
     *
     * The hold goes back only where nothing had left the building: the gateway was off, its breaker was
     * open, nobody took the connection, the request was turned away before a model saw it. Otherwise it
     * is settled, at the price the gateway named or at the estimate where it named none. A failure this
     * platform does not know the origin of counts as one after the request had left.
     */
    public function closeAfter(Reservation $reservation, Throwable $failure): AiSpend
    {
        $charged = $failure instanceof AiGatewayException ? $failure->charged() : new Charged;

        if ($reservation->isWaiting() && $charged !== null) {
            $this->answered($reservation, $charged);
        }

        if ($reservation->wasAnswered()) {
            return $this->close($reservation);
        }

        $this->release($reservation);

        return $reservation->row;
    }

    /**
     * Refuse where a budget has no room for this.
     *
     * @param  list<AiBudget>  $budgets
     * @param  int|null  $except  the hold that asks, whose own row is part of the amount already
     *
     * @throws AiGatewayException
     */
    private function mustFit(array $budgets, BigDecimal $wanted, ?int $except = null): void
    {
        foreach ($budgets as $budget) {
            // Everyone reserving against this budget queues here. Without the lock, two
            // readers see the same remaining balance and both spend it.
            $locked = AiBudget::query()->whereKey($budget->id)->lockForUpdate()->firstOrFail();
            $spent = $this->spentIn($locked, $except);
            $limit = BigDecimal::of((string) $locked->limit_usd);

            if ($spent->plus($wanted)->isGreaterThan($limit)) {
                throw new AiGatewayException(
                    AiFailure::BUDGET_EXCEEDED,
                    'The '.$locked->period.' AI budget of '.$limit->toScale(6, RoundingMode::HalfUp)
                        .' USD is spent: '.$spent->toScale(6, RoundingMode::HalfUp).' already committed.'
                        .($except === null ? '' : ' This question needs '.self::held($wanted).' in all.'),
                );
            }
        }
    }

    /** @throws AiGatewayException */
    private static function mustStayUnder(?string $ceiling, BigDecimal $wanted): void
    {
        if ($ceiling === null || ! $wanted->isGreaterThan(BigDecimal::of($ceiling))) {
            return;
        }

        $most = BigDecimal::of($ceiling)->toScale(6, RoundingMode::HalfUp);

        throw new AiGatewayException(
            AiFailure::BUDGET_EXCEEDED,
            'One request may cost '.$most.' USD and this one could cost '.self::held($wanted).'.',
            said: self::MORE_THAN_ONE_MAY_COST,
        );
    }

    /** An amount as the ledger keeps it, never less than it is. */
    private static function held(BigDecimal $amount): string
    {
        return $amount->toScale(6, RoundingMode::Up)->__toString();
    }

    /**
     * Record what the call actually cost.
     *
     * `$cost` is the gateway's own figure, from the response header. When it is null the row
     * settles **at the estimate** and stays marked as not measured: a call nobody priced is not
     * a free call, and settling it at zero would make the budget drift further from the truth
     * with every one of them.
     */
    public function settle(Reservation $reservation, ?string $cost, ?int $promptTokens, ?int $completionTokens, ?string $callId = null): AiSpend
    {
        $known = $cost !== null && is_numeric($cost);

        $reservation->row->forceFill([
            'state' => AiSpend::SETTLED,
            'actual_cost' => $known ? BigDecimal::of($cost)->toScale(6, RoundingMode::HalfUp)->__toString() : null,
            'cost_known' => $known,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'call_id' => $callId,
            'settled_at' => CarbonImmutable::now(),
        ])->save();

        return $reservation->row;
    }

    /** The call never happened. Give the hold back. */
    public function release(Reservation $reservation): void
    {
        $reservation->row->forceFill([
            'state' => AiSpend::RELEASED,
            'settled_at' => CarbonImmutable::now(),
        ])->save();
    }

    /**
     * What this call is expected to cost, from the model's own prices.
     *
     * @throws AiGatewayException when a budget applies and the price is unknown
     */
    public function estimate(AiModel $model, int $promptTokens, int $completionTokens, bool $budgeted = true, int $webSearches = 0): string
    {
        if (! $model->costKnown()) {
            if ($budgeted) {
                // Estimating an unknown price at zero would let an unmetered model spend a
                // budget without ever touching it.
                throw new AiGatewayException(
                    AiFailure::BUDGET_EXCEEDED,
                    'A budget applies but the price of '.$model->name.' is not recorded, so the call cannot be costed.',
                );
            }

            return '0';
        }

        if ($webSearches > 0 && $budgeted && $model->cost_per_web_search === null) {
            // The same of a search: what it costs is not known, so it is not nothing.
            throw new AiGatewayException(
                AiFailure::BUDGET_EXCEEDED,
                'A budget applies but the price of a web search by '.$model->name.' is not recorded, so the call cannot be costed.',
            );
        }

        $million = BigDecimal::of('1000000');

        return BigDecimal::of((string) $model->cost_input_per_million)
            ->multipliedBy($promptTokens)
            ->dividedBy($million, 10, RoundingMode::HalfUp)
            ->plus(
                BigDecimal::of((string) $model->cost_output_per_million)
                    ->multipliedBy($completionTokens)
                    ->dividedBy($million, 10, RoundingMode::HalfUp),
            )
            ->plus(BigDecimal::of((string) ($model->cost_per_web_search ?? '0'))->multipliedBy($webSearches))
            ->toScale(6, RoundingMode::Up)
            ->__toString();
    }

    /**
     * How a budget stands right now — for the Control Center, which shows it before anyone asks
     * a question rather than after a refusal.
     *
     * @return array{limit: string, committed: string, remaining: string, fraction: float, unmeasured: string, warn: bool}
     */
    public function standing(AiBudget $budget): array
    {
        $limit = BigDecimal::of((string) $budget->limit_usd);
        $committed = $this->spentIn($budget);
        $remaining = $limit->minus($committed);
        $fraction = $limit->isZero() ? 1.0 : $committed->dividedBy($limit, 6, RoundingMode::HalfUp)->toFloat();

        return [
            'limit' => $limit->toScale(6, RoundingMode::HalfUp)->__toString(),
            'committed' => $committed->toScale(6, RoundingMode::HalfUp)->__toString(),
            'remaining' => $remaining->isNegative()
                ? '0.000000'
                : $remaining->toScale(6, RoundingMode::HalfUp)->__toString(),
            'fraction' => $fraction,
            // How much of the figure above is an estimate rather than a measurement. A report
            // that cannot say this is reporting a precision it does not have.
            'unmeasured' => $this->unmeasuredIn($budget)->toScale(6, RoundingMode::HalfUp)->__toString(),
            'warn' => $budget->warn_at_fraction !== null && $fraction >= (float) $budget->warn_at_fraction,
        ];
    }

    /**
     * The budgets that apply to this user: the installation's, and their own.
     *
     * Both apply at once. The tighter one refuses first, which is the behaviour the owner
     * expects from setting two numbers.
     *
     * @return list<AiBudget>
     */
    public function budgetsFor(User $user): array
    {
        return AiBudget::query()
            ->where('is_enabled', true)
            ->where(function ($query) use ($user): void {
                $query->where('scope', AiBudget::GLOBAL)
                    ->orWhere(function ($inner) use ($user): void {
                        $inner->where('scope', AiBudget::PER_USER)->where('user_id', $user->id);
                    });
            })
            ->get()
            ->all();
    }

    /** Everything held or spent in this budget's current window, less one row where one is named. */
    private function spentIn(AiBudget $budget, ?int $except = null): BigDecimal
    {
        $rows = $this->rowsIn($budget)->where('id', '<>', $except);
        $total = BigDecimal::zero();

        foreach ($rows as $row) {
            $total = $total->plus($row->charge());
        }

        return $total;
    }

    /** The part of the committed total that is an estimate rather than a measurement. */
    private function unmeasuredIn(AiBudget $budget): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($this->rowsIn($budget) as $row) {
            if (! $row->cost_known) {
                $total = $total->plus($row->charge());
            }
        }

        return $total;
    }

    /** @return Collection<int, AiSpend> */
    private function rowsIn(AiBudget $budget): Collection
    {
        $query = AiSpend::query()
            // A hold that has not settled is money that is going to be gone, so it counts the
            // same as money already spent. Counting only settled rows is how a burst of
            // concurrent requests passes a limit none of them individually exceeded.
            ->whereIn('state', [AiSpend::RESERVED, AiSpend::SETTLED])
            ->where('reserved_at', '>=', $budget->windowStart());

        if ($budget->scope === AiBudget::PER_USER) {
            $query->where('user_id', $budget->user_id);
        }

        return $query->get();
    }

    /**
     * Release holds left behind by requests that died.
     *
     * A worker killed mid-request leaves a `reserved` row that holds money nobody spent, and
     * enough of them refuse calls the owner can afford. One that had an answer in hand before it died
     * was charged for that, and is settled at what it came to instead. The window is generous — longer than
     * any single completion should take — so a slow call in flight is never swept out from
     * under itself.
     */
    private function sweepStaleHolds(): void
    {
        $stale = static fn () => AiSpend::query()
            ->where('state', AiSpend::RESERVED)
            ->where('reserved_at', '<', CarbonImmutable::now()->subMinutes(self::STALE_HOLD_MINUTES));

        $stale()->where(static fn ($row) => $row->whereNotNull('prompt_tokens')->orWhereNotNull('completion_tokens')->orWhereNotNull('call_id'))
            ->update(['state' => AiSpend::SETTLED, 'cost_known' => false, 'settled_at' => CarbonImmutable::now()]);
        $stale()->update(['state' => AiSpend::RELEASED, 'settled_at' => CarbonImmutable::now()]);
    }
}
