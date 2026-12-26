<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\Charged;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\BudgetsInForce;
use App\Domain\Research\Limits\Ceilings;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Research\Limits\UsedUp;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\ResearchCeiling;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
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
    /** Said where nobody approved that this company pays for it, which no waiting changes. */
    public const NOTHING_ALLOWS_FOR_IT = [
        'en' => 'No approved research budget of this company allows for this paid source.',
        'ar' => 'لا توجد ميزانية بحث معتمدة لهذه الشركة تسمح بهذا المصدر المدفوع.',
    ];

    /** Said while somebody has the research standing still, which only somebody ends. */
    public const RESEARCH_IS_PAUSED = [
        'en' => 'Research is paused for this company, so nothing is paid for it until somebody lets it go on.',
        'ar' => 'البحث متوقف مؤقتًا لهذه الشركة، فلا يُدفع عنه شيء إلى أن يُستأنف.',
    ];

    /** Said where nobody is waiting for it and the hours that were approved for such work are over. */
    public const OUTSIDE_THE_HOURS = [
        'en' => 'This research works only in the hours that were approved for it, and goes on when they begin again.',
        'ar' => 'يعمل هذا البحث في الساعات المعتمدة له فقط، ويستأنف حين تبدأ من جديد.',
    ];

    /** Said where the ceiling for one request is what refused, and not a budget that is spent. */
    public const MORE_THAN_ONE_MAY_COST = [
        'en' => 'This would cost more than one request to the assistant may. Waiting will not help; ask for less, or have the ceiling raised.',
        'ar' => 'سيكلّف هذا أكثر مما يُسمح به للطلب الواحد إلى المساعد. الانتظار لا يُجدي؛ اطلب أقل، أو يُرفع السقف.',
    ];

    /** Said where an office pays for nothing of the kind, because nobody approved it. */
    public const THE_OFFICE_PAYS_FOR_NOTHING = [
        'en' => 'No approved budget of this office allows for this paid model or source.',
        'ar' => 'لا توجد ميزانية معتمدة لهذا المكتب تسمح بهذا النموذج أو المصدر المدفوع.',
    ];

    /** Said where a limit over the work leaves no room for it. */
    public const A_LIMIT_OF_THE_OFFICE = [
        'en' => 'A limit set for this office or for this work leaves no room for it.',
        'ar' => 'الحد الموضوع لهذا المكتب أو لهذا العمل لا يترك له متسعًا.',
    ];

    /** Said while the office is paused, stopped or off. */
    public const THE_OFFICE_RESTS = [
        'en' => 'The office is at rest, so nothing new is asked for in it.',
        'ar' => 'المكتب متوقف، فلا يُطلب فيه شيء جديد.',
    ];

    /** Said where the terms of the employee at work name other models than this one, or none. */
    public const ANOTHER_THAN_ITS_TERMS_NAME = [
        'en' => 'The terms of this employee do not let it use this model.',
        'ar' => 'شروط هذا الموظف لا تسمح له باستخدام هذا النموذج.',
    ];

    private readonly Ceilings $ceilings;

    private readonly ResearchPauses $pauses;

    private readonly BudgetsInForce $research;

    public function __construct(?Ceilings $ceilings = null, ?ResearchPauses $pauses = null, ?BudgetsInForce $research = null)
    {
        $this->ceilings = $ceilings ?? new Ceilings;
        $this->pauses = $pauses ?? app(ResearchPauses::class);
        $this->research = $research ?? app(BudgetsInForce::class);
    }

    /**
     * Hold the estimated cost of a call, or refuse.
     *
     * @param  int  $webSearches  how often the model may search the web for it, which is charged by the search
     * @param  string|null  $ceiling  the most one request may cost, where the owner set that for its routing profile
     * @param  Errand|null  $for  the company and the work it is for. Then it is paid only where a budget a
     *                            person approved for that company allows for the provider, and never by default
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
        ?Errand $for = null,
    ): Reservation {
        if ($for !== null) {
            $this->mustNotStandStill($for, $model);
            $this->mustBeInItsHours($for);
        }

        $account = self::account();
        self::mustNotRest($account);
        self::mustBeOneOfIts($model);

        $row = [
            'ai_model_id' => $model->id, 'user_id' => $user->id, 'state' => AiSpend::RESERVED, 'purpose' => $purpose,
            ...$for === null ? [] : [...self::whose($for), 'provider' => $model->provider?->key, 'tokens_held' => $promptTokens + $completionTokens],
            ...$webSearches === 0 ? [] : ['units' => ['searches' => $webSearches]],
            ...$account === null ? [] : [...$account->columns(), 'provider' => $model->provider?->key, 'tokens_held' => $promptTokens + $completionTokens, 'calls' => 1],
        ];

        // The mock provider is free and local. Nothing is held for it, so development and the
        // test suite never need a budget configured — and never spend anything either.
        if ($model->provider?->isMock() ?? false) {
            return self::opened($row, '0', $account);
        }

        $budgets = $this->budgetsFor($user, $for, $model->provider?->key, $account);
        $estimate = $this->estimate($model, $promptTokens, $completionTokens, $budgets !== [] || $ceiling !== null || $account !== null, $webSearches);
        self::mustStayUnder($ceiling, BigDecimal::of($estimate));

        if ($for !== null || $account !== null) {
            $this->mustBeAllowed($for, $model, $estimate, $account);
        }

        if ($budgets === [] && ($account === null || $account->bounds === [])) {
            // Nothing is capped, so nothing is held — but the call is still recorded, because a
            // budget set tomorrow should be able to say what last month cost.
            return self::opened($row, $estimate, $account);
        }

        return $this->orWhatFollows($for, function () use ($budgets, $row, $estimate, $for, $account): Reservation {
            self::oneAfterTheOther($account);
            $this->sweepStaleHolds();

            $this->mustFit($budgets, BigDecimal::of($estimate), tokens: (int) ($row['tokens_held'] ?? 0), for: $for, account: $account);

            return self::opened($row, $estimate, $account);
        });
    }

    /**
     * Pay for one call of a source that is no model, as a search service: held and settled in one, at the
     * price somebody wrote down. It counts whatever comes of the call.
     *
     * @return AiSpend|AiBudget|null the row, or the budget without room for it, or null where none allows for it
     */
    public function pay(Errand $for, string $cost, string $provider, User $payer): AiSpend|AiBudget|null
    {
        $account = self::account();

        return $account?->rests === true ? null : DB::transaction(function () use ($for, $cost, $provider, $payer, $account): AiSpend|AiBudget|null {
            self::oneAfterTheOther($account);
            $this->sweepStaleHolds();

            if (! $this->allows($for, $provider)) {
                return null;
            }

            $full = $this->firstWithoutRoom($this->budgetsFor($payer, $for, $provider, $account), BigDecimal::of($cost), runKey: $for->runKey, account: $account);

            if ($full === null && $account !== null && self::fullBound($account, BigDecimal::of($cost)) !== null) {
                return null;
            }

            return $full ?? AiSpend::query()->create([
                ...self::whose($for), ...$account === null ? [] : [...$account->columns(), 'calls' => 1],
                'provider' => $provider, 'user_id' => $payer->id, 'state' => AiSpend::SETTLED, 'purpose' => 'research_search',
                'estimated_cost' => self::held(BigDecimal::of($cost)), 'units' => ['searches' => 1], 'reserved_at' => CarbonImmutable::now(), 'settled_at' => CarbonImmutable::now(),
            ]);
        });
    }

    /**
     * A model does what {@see self::pay()} has paid for already: the same row on the same account, held once
     * and not twice, and settled or closed like any other. Null where the row is no such payment.
     *
     * @param  string|null  $ceiling  as for {@see self::reserve()}
     *
     * @throws AiGatewayException where the model may cost more than was paid and there is no room for the rest
     */
    public function takeOver(int $paid, AiModel $model, int $promptTokens, int $completionTokens, int $webSearches = 0, ?string $ceiling = null): ?Reservation
    {
        $row = AiSpend::query()->whereKey($paid)->where('state', AiSpend::SETTLED)->whereNull('ai_model_id')->whereNotNull('run_key')->where('cost_known', false)->first();

        if ($row === null) {
            return null;
        }

        $for = $row->errand();
        $account = self::accountOf($row);
        $this->mustNotStandStill($for, $model);
        self::mustNotRest($account);
        self::mustBeOneOfIts($model);
        $estimate = $this->estimate($model, $promptTokens, $completionTokens, true, $webSearches);
        $wanted = BigDecimal::max($estimate, (string) $row->estimated_cost);
        self::mustStayUnder($ceiling, BigDecimal::of($estimate));
        $this->mustBeAllowed($for, $model, $estimate, $account);

        $this->orWhatFollows($for, function () use ($row, $model, $for, $wanted, $promptTokens, $completionTokens, $webSearches, $account): void {
            $tokens = $promptTokens + $completionTokens;
            self::oneAfterTheOther($account);
            $this->mustFit($this->budgetsFor($row->user, $for, $model->provider?->key, $account), $wanted, (int) $row->id, $tokens, $for, $account);
            $row->forceFill([
                'state' => AiSpend::RESERVED, 'settled_at' => null, 'ai_model_id' => $model->id, 'provider' => $model->provider?->key,
                'estimated_cost' => self::held($wanted), 'tokens_held' => $tokens, 'units' => ['searches' => $webSearches],
            ])->save();
        });

        return new Reservation($row, self::held($wanted), $account);
    }

    /** What {@see self::pay()} has paid for was never asked of anybody after all. */
    public function giveBack(int $paid): void
    {
        AiSpend::query()->whereKey($paid)->where('state', AiSpend::SETTLED)->whereNull('ai_model_id')->whereNotNull('run_key')->where('cost_known', false)
            ->update(['state' => AiSpend::RELEASED]);
    }

    /** Whether the narrowest budget somebody approved for this work names the provider among what it pays for, and one of them holds the money. */
    public function allows(Errand $for, string $provider): bool
    {
        $account = self::account();

        return ($account === null || $this->officePays($account, $provider)) && app(LegalEntityContext::class)->runOnly($for->companyId, fn (): bool => $this->research->pays($for, $provider))
            && array_any($this->budgetsFor(null, $for, $provider), static fn (AiBudget $one): bool => $one->research_budget_id !== null && $one->period === AiBudget::MONTHLY);
    }

    /**
     * Whether an office may pay a provider: a budget for the whole office names it, and none that is set for a
     * part of it leaves it out.
     */
    public function officePays(ChargedTo $account, string $provider): bool
    {
        $over = array_filter($this->budgetsFor(null, null, $provider, $account), static fn (AiBudget $one): bool => $one->scope === AiBudget::WORKFORCE);

        return array_any($over, static fn (AiBudget $one): bool => $one->isOfTheWholeOffice())
            && array_all($over, static fn (AiBudget $one): bool => in_array($provider, $one->paid_sources ?? [], true));
    }

    /** Whether anything at all bounds what would be asked here. What an office has is a budget for the work of that office alone. */
    public function hasAny(): bool
    {
        $account = self::account();

        return AiBudget::query()->where('is_enabled', true)
            ->where(static fn (Builder $any): Builder => $any->where('scope', '<>', AiBudget::WORKFORCE)->when($account !== null, static fn (Builder $or): Builder => $or->orWhere('workforce_office_id', $account?->office)))
            ->exists();
    }

    /** On whose account it is asked, where somebody names one. */
    private static function account(): ?ChargedTo
    {
        return app()->bound(NamesTheAccount::class) ? app(NamesTheAccount::class)->now() : null;
    }

    /** The account of a row, with what bounds it now where the work still goes on here. */
    private static function accountOf(AiSpend $row, ?ChargedTo $known = null): ?ChargedTo
    {
        $of = $known ?? ChargedTo::ofRow($row);
        $now = $of === null ? null : self::account();

        return $now !== null && $of !== null && $now->isTheWorkOf($of) ? $now : $of;
    }

    /**
     * Which models an employee may use is said once in its terms and asked here, where every call passes, whichever
     * skill, writer or job it comes from. The router has passed over the others already.
     */
    private static function mustBeOneOfIts(AiModel $model): void
    {
        $may = app()->bound(NamesTheAccount::class) ? app(NamesTheAccount::class)->models() : null;

        if ($may !== null && ! in_array($model->gateway_name, $may, true)) {
            throw new AiGatewayException(AiFailure::NO_APPROVED_MODEL, 'The terms of the employee at work do not name '.$model->gateway_name.'.', said: self::ANOTHER_THAN_ITS_TERMS_NAME);
        }
    }

    /** @throws AiGatewayException */
    private static function mustNotRest(?ChargedTo $account): void
    {
        if ($account?->rests === true) {
            throw new AiGatewayException(AiFailure::BUDGET_EXCEEDED, 'The office is at rest.', said: self::THE_OFFICE_RESTS);
        }
    }

    /** Whoever spends for one office waits for the one before, and the limits over it are then read as they are. */
    private static function oneAfterTheOther(?ChargedTo $account): void
    {
        if ($account !== null) {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['ai_spend.office.'.$account->office]);
        }
    }

    /** Work over the company's own records goes on. @throws AiGatewayException */
    private function mustNotStandStill(Errand $for, AiModel $model): void
    {
        $by = $for->isInternal() ? null
            : app(LegalEntityContext::class)->runOnly($for->companyId, fn () => $this->pauses->holding($for, isReading: false, provider: $model->provider?->key));

        if ($by !== null) {
            $source = $by === true ? null : $by->provider;

            throw new AiGatewayException(
                AiFailure::BUDGET_EXCEEDED,
                $source === null ? 'Research is paused for this company.' : 'The budget of this company for '.$source.' is used up and says to stop.',
                said: $source === null ? self::RESEARCH_IS_PAUSED : null,
                usedUp: new UsedUp(Allowance::MONEY, UsedUp::PAUSED, source: $source),
            );
        }
    }

    /** Asked where a question begins. One that has begun may end after them. @throws AiGatewayException */
    private function mustBeInItsHours(Errand $for): void
    {
        $no = $for->isInternal() ? null : app(LegalEntityContext::class)->runOnly($for->companyId, fn (): ?UsedUp => $this->research->outsideTheHours($for));

        if ($no !== null) {
            throw new AiGatewayException(AiFailure::BUDGET_EXCEEDED, 'It is outside the hours approved for this research.', said: self::OUTSIDE_THE_HOURS, usedUp: $no);
        }
    }

    /**
     * Holds the money, or refuses. Where the budget of a company refused, what somebody approved to follow is
     * carried out after the refusal has taken everything else back, so that it stays.
     *
     * @template T
     *
     * @param  Closure(): T  $hold
     * @return T
     *
     * @throws AiGatewayException
     */
    private function orWhatFollows(?Errand $for, Closure $hold): mixed
    {
        try {
            return DB::transaction($hold);
        } catch (AiGatewayException $e) {
            if ($for !== null && $e->usedUp !== null) {
                app(LegalEntityContext::class)->runOnly($for->companyId, fn () => $this->pauses->carryOut($for, $e->usedUp));
            }

            throw $e;
        }
    }

    /** @throws AiGatewayException */
    private function mustBeAllowed(?Errand $for, AiModel $model, string $estimate, ?ChargedTo $account = null): void
    {
        // What runs on this server and is priced at nothing is paid by nobody.
        if ($model->costKnown() && BigDecimal::of($estimate)->isZero()) {
            return;
        }

        if ($account !== null && ! $this->officePays($account, (string) $model->provider?->key)) {
            throw new AiGatewayException(AiFailure::BUDGET_EXCEEDED, 'No approved budget of this office allows for '.$model->provider?->key.'.', said: self::THE_OFFICE_PAYS_FOR_NOTHING);
        }

        if ($for !== null && ! $this->allows($for, (string) $model->provider?->key)) {
            throw new AiGatewayException(
                AiFailure::BUDGET_EXCEEDED,
                'No approved research budget of this company allows for '.$model->provider?->key.'.',
                said: self::NOTHING_ALLOWS_FOR_IT,
            );
        }
    }

    /** @return array<string, mixed> */
    private static function whose(Errand $for): array
    {
        return ['legal_entity_id' => $for->companyId, 'module' => $for->module, 'watchlist_id' => $for->watchlistId, 'run_key' => $for->runKey];
    }

    /** @param  array<string, mixed>  $row */
    private static function opened(array $row, string $estimate, ?ChargedTo $account = null): Reservation
    {
        return new Reservation(AiSpend::query()->create([...$row, 'estimated_cost' => $estimate, 'reserved_at' => CarbonImmutable::now()]), $estimate, $account);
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
        $account = self::accountOf($reservation->row, $reservation->account);
        self::mustNotRest($account);
        self::mustBeOneOfIts($model);

        if ($model->provider?->isMock() ?? false) {
            $reservation->goesOnWith('0');
            $reservation->row->forceFill($account === null ? [] : ['calls' => (int) $reservation->row->calls + 1])->save();

            return;
        }

        $for = $reservation->row->errand();
        $budgets = $this->budgetsFor($user, $for, $model->provider?->key, $account);
        $next = $this->estimate($model, $promptTokens, $completionTokens, $budgets !== [] || $ceiling !== null || $account !== null);
        $inAll = $reservation->charged()->plus($next);
        self::mustStayUnder($ceiling, $inAll);

        if ($for !== null) {
            // Somebody may have ended the budget or stopped the research since the last call.
            $this->mustNotStandStill($for, $model);
        }

        if ($for !== null || $account !== null) {
            $this->mustBeAllowed($for, $model, $next, $account);
        }

        $tokens = (int) $reservation->promptTokens() + (int) $reservation->completionTokens() + $promptTokens + $completionTokens;

        $calls = (int) $reservation->row->calls + 1;

        $this->orWhatFollows($for, function () use ($budgets, $reservation, $inAll, $for, $tokens, $account, $calls): void {
            self::oneAfterTheOther($account);
            $this->mustFit($budgets, $inAll, $reservation->id(), $tokens, $for, $account, $calls);
            $reservation->row->forceFill([
                'estimated_cost' => self::held($inAll), ...$for === null && $account === null ? [] : ['tokens_held' => $tokens], ...$account === null ? [] : ['calls' => $calls],
            ])->save();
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
    private function mustFit(array $budgets, BigDecimal $wanted, ?int $except = null, int $tokens = 0, ?Errand $for = null, ?ChargedTo $account = null, int $calls = 1): void
    {
        $full = $this->firstWithoutRoom($budgets, $wanted, $except, $tokens, $for?->runKey, $account, $calls);

        $over = $full ?? ($account === null ? null : self::fullBound($account, $wanted, $except, $tokens, $calls));

        if ($over instanceof Bound || $full?->scope === AiBudget::WORKFORCE) {
            throw new AiGatewayException(AiFailure::BUDGET_EXCEEDED, 'A limit over this work leaves no room for '.self::held($wanted).' USD.', said: self::A_LIMIT_OF_THE_OFFICE, full: $over);
        }

        if ($full === null) {
            return;
        }

        $limit = BigDecimal::of((string) $full->limit_usd);
        // What is more than the whole of it says nothing of how much of it is used up.
        $isUsedUp = $for !== null && ! $wanted->isGreaterThan($limit) && ($full->limit_tokens === null || $tokens <= $full->limit_tokens);

        throw new AiGatewayException(
            AiFailure::BUDGET_EXCEEDED,
            'The '.$full->period.' AI budget of '.$limit->toScale(6, RoundingMode::HalfUp)
                .' USD is spent: '.$this->spentIn($full, $except, $for?->runKey)->toScale(6, RoundingMode::HalfUp).' already committed.'
                .($except === null ? '' : ' This question needs '.self::held($wanted).' in all.'),
            usedUp: $isUsedUp ? app(LegalEntityContext::class)->runOnly($for->companyId, static fn (): UsedUp => ResearchPurse::usedUp($full)) : null,
        );
    }

    /** @param  list<AiBudget>  $budgets */
    private function firstWithoutRoom(array $budgets, BigDecimal $wanted, ?int $except = null, int $tokens = 0, ?string $runKey = null, ?ChargedTo $account = null, int $calls = 1, bool $isHeld = true): ?AiBudget
    {
        foreach ($budgets as $budget) {
            // Everyone reserving against this budget queues here. Without the lock, two
            // readers see the same remaining balance and both spend it.
            $locked = $isHeld ? AiBudget::query()->whereKey($budget->id)->lockForUpdate()->firstOrFail() : $budget;

            if ($this->spentIn($locked, $except, $runKey, $account)->plus($wanted)->isGreaterThan($locked->limitFor($account))
                || ($locked->limit_tokens !== null && $this->tokensIn($locked, $except, $runKey, $account) + $tokens > $locked->limit_tokens)
                || ($locked->limit_calls !== null && (int) $this->rowsIn($locked, $runKey, $account)->when($except !== null, static fn ($rows) => $rows->where('id', '<>', $except))->sum('calls') + $calls > $locked->limit_calls)) {
                return $locked;
            }
        }

        return null;
    }

    /**
     * What would leave no room for something of this size now, or null. Nothing is held by asking: the call itself is
     * held to it again.
     */
    public function whatIsFull(ChargedTo $account, string $usd, int $tokens = 0, int $calls = 0): AiBudget|Bound|null
    {
        return $this->firstWithoutRoom($this->budgetsFor(null, null, null, $account), BigDecimal::of($usd), tokens: $tokens, account: $account, calls: $calls, isHeld: false)
            ?? self::fullBound($account, BigDecimal::of($usd), null, $tokens, $calls);
    }

    /** The first limit on the work itself without room for this. */
    private static function fullBound(ChargedTo $account, BigDecimal $wanted, ?int $except = null, int $tokens = 0, int $calls = 1): ?Bound
    {
        return array_find($account->bounds, static function (Bound $bound) use ($wanted, $except, $tokens, $calls): bool {
            $rows = static fn () => $bound->rows()->when($except !== null, static fn ($rows) => $rows->where('id', '<>', $except));

            return ($bound->usd !== null && BigDecimal::of((string) ($rows()->sum(DB::raw(AiSpend::CHARGE)) ?: '0'))->plus($wanted)->isGreaterThan($bound->usd))
                || ($bound->tokens !== null && (int) $rows()->sum(DB::raw(AiSpend::TOKENS)) + $tokens > $bound->tokens)
                || ($bound->calls !== null && (int) $rows()->sum('calls') + $calls > $bound->calls);
        });
    }

    /**
     * The bill of a call nobody had priced came after all. The row then stands at what was charged, and says so. One
     * that was entered by hand can be entered again, {@see AiSpend::whyNoBill()}.
     *
     * @param  string  $receipt  what it can be found by at the provider
     */
    public function billed(int $row, string $usd, string $receipt, User $by): bool
    {
        return DB::transaction(static function () use ($row, $usd, $receipt, $by): bool {
            $call = AiSpend::query()->whereKey($row)->lockForUpdate()->firstOrFail();

            return $call->whyNoBill($usd, $receipt, $by) === null && $call->update([
                'actual_cost' => AiSpend::asBilled($usd)->__toString(), 'cost_known' => true, 'billed_at' => CarbonImmutable::now(), 'billed_by' => $by->id, 'receipt' => $receipt,
            ]);
        });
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

    /** @return array{tokens: int, calls: int} what was taken of a budget in its current window besides money */
    public function countedIn(AiBudget $budget): array
    {
        return ['tokens' => $this->tokensIn($budget), 'calls' => (int) $this->rowsIn($budget)->sum('calls')];
    }

    /**
     * The budgets that apply to this user: the installation's, and their own for the assistant. For an errand
     * those of the company it is for and the ceilings over it stand in the place of their own.
     *
     * All apply at once. The tightest one refuses first, which is the behaviour the owner
     * expects from setting several numbers.
     *
     * @param  string|null  $provider  who would be paid, where that is known. A budget for another one does not bind
     * @param  ChargedTo|null  $account  the work it is for. Its limits stand beside the others and in the place of
     *                                   what the person set for their own questions
     * @return list<AiBudget> in one order for everybody, because they are locked in it
     */
    public function budgetsFor(?User $user, ?Errand $for = null, ?string $provider = null, ?ChargedTo $account = null): array
    {
        $over = $for === null ? [] : $this->ceilings->over($for->companyId)->modelKeys();

        return AiBudget::query()
            ->where('is_enabled', true)
            ->where(static function ($query) use ($user, $for, $over, $account): void {
                $query->where('scope', AiBudget::GLOBAL)
                    ->when($account !== null, static fn ($any) => $any->orWhere(static fn ($work) => AiBudget::overTheWork($work, $account)))
                    ->when($user !== null && $for === null && $account === null, static fn ($any) => $any->orWhere(static fn ($own) => $own->where('scope', AiBudget::PER_USER)->where('user_id', $user?->id)))
                    ->when($for !== null, static fn ($any) => $any->orWhere('legal_entity_id', $for?->companyId)->orWhereIn('research_ceiling_id', $over));
            })
            ->orderBy('id')
            ->get()
            ->filter(static fn (AiBudget $one): bool => $one->binds($for, $provider))
            ->values()
            ->all();
    }

    /** Everything held or spent in this budget's current window, less one row where one is named. */
    private function spentIn(AiBudget $budget, ?int $except = null, ?string $runKey = null, ?ChargedTo $account = null): BigDecimal
    {
        return BigDecimal::of((string) ($this->rowsIn($budget, $runKey, $account)->when($except !== null, static fn ($rows) => $rows->where('id', '<>', $except))
            ->sum(DB::raw(AiSpend::CHARGE)) ?: '0'));
    }

    private function tokensIn(AiBudget $budget, ?int $except = null, ?string $runKey = null, ?ChargedTo $account = null): int
    {
        return (int) $this->rowsIn($budget, $runKey, $account)->when($except !== null, static fn ($rows) => $rows->where('id', '<>', $except))->sum(DB::raw(AiSpend::TOKENS));
    }

    /** The part of the committed total that is an estimate rather than a measurement. */
    private function unmeasuredIn(AiBudget $budget): BigDecimal
    {
        return BigDecimal::of((string) ($this->rowsIn($budget)->where('cost_known', false)->sum(DB::raw(AiSpend::CHARGE)) ?: '0'));
    }

    /** @return Builder<AiSpend> */
    private function rowsIn(AiBudget $budget, ?string $runKey = null, ?ChargedTo $account = null): Builder
    {
        $query = AiSpend::query()->counted();

        // A run has its own bound from its first call to its last, whichever month they fall in.
        $budget->period === AiBudget::PER_RUN
            ? ($budget->scope === AiBudget::WORKFORCE ? $query->where('workforce_purse_id', (int) $account?->purse) : $query->where('run_key', (string) $runKey))
            // The ledger is kept in UTC, and midnight of the company is another moment there.
            : $query->where('reserved_at', '>=', $budget->windowStart()->utc());

        // Work cut from a project is under its budget, whichever project the piece itself is told under.
        $query->when($budget->workforce_project_id !== null, static fn ($rows) => $rows->whereRaw('workforce_projects @> ?::jsonb', [json_encode([(int) $budget->workforce_project_id])]));

        foreach (['legal_entity_id', 'module', 'watchlist_id', 'provider', ...array_diff(AiBudget::OF_THE_WORK, ['workforce_project_id'])] as $bounds) {
            $query->when($budget->getAttribute($bounds) !== null, static fn ($rows) => $rows->where($bounds, $budget->getAttribute($bounds)));
        }

        if ($budget->scope === AiBudget::PER_USER) {
            // Of the assistant. What this person let a company spend on research is on the account of the company.
            $query->where('user_id', $budget->user_id)->whereNull('legal_entity_id')->whereNull('workforce_office_id');
        }

        if ($budget->research_ceiling_id !== null) {
            $ceiling = ResearchCeiling::query()->findOrFail($budget->research_ceiling_id);
            $under = $this->ceilings->companiesUnder($ceiling);
            $under === null ? $query->whereNotNull('legal_entity_id') : $query->whereIn('legal_entity_id', $under);
        }

        return $query;
    }

    /**
     * Release holds left behind by requests that died.
     *
     * A worker killed mid-request leaves a `reserved` row that holds money nobody spent, and
     * enough of them refuse calls the owner can afford. One that had an answer in hand before it died
     * was charged for that, and is settled at what it came to instead. So is one for the work of an employee, as an
     * estimate that waits for its bill: its next worker asks again, and the ledger would know of one call where the
     * provider may charge for two. The window is generous — longer than
     * any single completion should take — so a slow call in flight is never swept out from
     * under itself.
     */
    private function sweepStaleHolds(): void
    {
        $stale = static fn () => AiSpend::query()
            ->where('state', AiSpend::RESERVED)
            ->where('reserved_at', '<', AiSpend::givenUpBefore());

        $stale()->where(static fn ($row) => $row->whereNotNull('prompt_tokens')->orWhereNotNull('completion_tokens')->orWhereNotNull('call_id')->orWhereNotNull('workforce_office_id'))
            ->update(['state' => AiSpend::SETTLED, 'cost_known' => false, 'settled_at' => CarbonImmutable::now()]);
        $stale()->update(['state' => AiSpend::RELEASED, 'settled_at' => CarbonImmutable::now()]);
    }
}
