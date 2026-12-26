<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\PurseOfARun;
use App\Models\AiBudget;
use App\Models\AiSpend;
use App\Models\WorkforcePurse;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What one run may still take, asked of the ledger and of every limit each time, so that it is the same after a
 * restart. It holds nothing: {@see BudgetKeeper} holds the money of each call, and refuses whatever was not asked here.
 */
final class RunPurse implements PurseOfARun
{
    private ?CarbonImmutable $again = null;

    /** @param  bool  $isInside  opened within another for the same work, which closes it */
    public function __construct(
        private readonly WorkforcePurse $purse,
        private readonly ActingFor $acting,
        private readonly AccountInView $accounts,
        private readonly BudgetKeeper $keeper,
        private readonly PagesAndPlaces $places,
        private readonly InDollars $dollars,
        private readonly bool $isInside = false,
    ) {}

    public function allows(Amounts $next): bool
    {
        $this->again = null;
        // One question: whose work this is and which budgets stand over it is read once for all of its parts. What was spent is counted each time.
        $why = ReadOnce::during(fn (): ?string => $this->whatForbids($next));
        $this->accounts->answered($this->purse, $why, $this->again);
        WorkforcePurse::query()->whateverTheOffice()->whereKey($this->purse->id)->update(['heard_at' => now()]);

        return $why === null;
    }

    public function why(): ?string
    {
        return $this->accounts->answerOf($this->purse)['why'];
    }

    public function again(): ?CarbonImmutable
    {
        return $this->accounts->answerOf($this->purse)['again'];
    }

    public function taken(): Amounts
    {
        $purse = $this->purse->refresh();
        $rows = AiSpend::query()->counted()->where('workforce_purse_id', $purse->id);
        $money = (string) ((clone $rows)->sum(DB::raw(AiSpend::CHARGE)) ?: '0');

        return new Amounts(BigDecimal::of($money)->toScale(6)->__toString(), InDollars::CURRENCY,
            tokens: (int) (clone $rows)->sum(DB::raw(AiSpend::TOKENS)), pages: $purse->pages, calls: (int) $rows->sum('calls'), seconds: $purse->secondsUntil(CarbonImmutable::now()));
    }

    public function left(): Amounts
    {
        [$taken, $most] = [$this->taken(), $this->most()];
        $rest = static fn (?int $limit, ?int $used): ?int => $limit === null ? null : max(0, $limit - (int) $used);

        return new Amounts(
            $most->money === null ? null : BigDecimal::max(BigDecimal::of($most->money)->minus((string) $taken->money), 0)->toScale(6)->__toString(),
            $most->money === null ? null : InDollars::CURRENCY,
            $rest($most->tokens, $taken->tokens), $rest($most->pages, $taken->pages), $rest($most->calls, $taken->calls), $rest($most->seconds, $taken->seconds),
        );
    }

    public function close(): void
    {
        if ($this->isInside) {
            return;
        }

        $now = CarbonImmutable::now();
        WorkforcePurse::query()->whateverTheOffice()->whereKey($this->purse->id)->whereNull('closed_at')
            ->update(['seconds' => $this->purse->secondsUntil($now), 'heard_at' => $now, 'closed_at' => $now]);
        $this->accounts->closed($this->purse);
    }

    /** The number of its row, which is the same for a run that is taken up again. */
    public function id(): int
    {
        return (int) $this->purse->id;
    }

    /** Which limit has no room for it now, by a key of {@see WhyNot}. Asking leaves nothing behind. */
    public function whatForbids(Amounts $next): ?string
    {
        $account = $this->accounts->ofWork($this->acting);
        $most = $this->most();

        if ($account->rests) {
            return WhyNot::OFFICE_RESTS;
        }

        if ($most->seconds !== null && $this->purse->secondsUntil(CarbonImmutable::now()) + (int) $next->seconds > $most->seconds) {
            return WhyNot::OUT_OF_TIME;
        }

        if ($this->places->isFull($account, $this->purse)) {
            return WhyNot::TOO_MANY_AT_ONCE;
        }

        if ($next->isFree()) {
            return null;
        }

        if (in_array(null, [$next->money, $next->tokens, $next->pages, $next->calls], true)) {
            return WhyNot::COST_NOT_KNOWN;
        }

        if (($why = $this->places->why($account, $this->purse, (int) $next->pages)) !== null) {
            return $why;
        }

        $usd = $this->dollars->of($this->acting->office, (string) $next->money, (string) $next->currency);

        if ($usd === null) {
            return WhyNot::COST_NOT_KNOWN;
        }

        $isPaid = ! BigDecimal::of($usd)->isZero();
        $over = $isPaid ? array_filter($this->keeper->budgetsFor(null, null, null, $account), static fn (AiBudget $one): bool => $one->isOfTheWholeOffice() && ($one->paid_sources ?? []) !== []) : [];

        if ($isPaid && $over === []) {
            return WhyNot::NO_BUDGET;
        }

        $full = $this->keeper->whatIsFull($account, $usd, (int) $next->tokens, (int) $next->calls);

        // What is more than a whole day or month lets this work have is no more possible in the next one.
        if ($full instanceof AiBudget && ! BigDecimal::of($usd)->isGreaterThan($full->limitFor($account)) && (int) $next->tokens <= ($full->limit_tokens ?? PHP_INT_MAX) && (int) $next->calls <= ($full->limit_calls ?? PHP_INT_MAX)) {
            $this->again = match ($full->period) {
                AiBudget::DAILY => $full->windowStart()->addDay(),
                AiBudget::MONTHLY => $full->windowStart()->addMonth(),
                default => null,
            };
        }

        return $full === null ? null : WhyNot::of($full);
    }

    private function most(): Amounts
    {
        $most = $this->purse->most;
        $seconds = array_filter([$most['seconds'] ?? null, $this->places->mostSeconds($this->accounts->ofWork($this->acting))], is_int(...));

        return new Amounts($most['money'] ?? null, $most['currency'] ?? null, $most['tokens'] ?? null, $most['pages'] ?? null, $most['calls'] ?? null, $seconds === [] ? null : min($seconds));
    }
}
