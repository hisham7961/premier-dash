<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Domain\Access\WhoPays;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\PaysForResearch;
use App\Domain\Research\Limits\Unit;
use App\Domain\Research\Limits\UsedUp;
use App\Models\AiBudget;
use App\Models\AiSpend;
use App\Models\ResearchBudget;
use App\Models\ResearchCeiling;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Research pays out of the one ledger there is, under every budget that stands over it. */
final readonly class ResearchPurse implements PaysForResearch
{
    private const PERIODS = ['month' => AiBudget::MONTHLY, 'day' => AiBudget::DAILY, 'run' => AiBudget::PER_RUN];

    public function __construct(private BudgetKeeper $keeper, private AuthorityCeiling $ceiling, private WhoPays $pays) {}

    public function pay(Errand $errand, int $micros, string $provider): int|UsedUp
    {
        if ($micros <= 0) {
            return new UsedUp(Allowance::MONEY, UsedUp::NO_PRICE, then: ResearchBudget::GO_ON_FREE);
        }

        // Whoever asked for it, or else the person who said yes to the budget.
        $payer = $this->payerOf($errand, $provider);
        $cost = BigDecimal::of($micros)->dividedBy(1_000_000, 6, RoundingMode::Up)->__toString();
        $paid = $payer === null ? null : $this->keeper->pay($errand, $cost, $provider, $payer);

        return match (true) {
            $paid instanceof AiSpend => (int) $paid->id,
            $paid instanceof AiBudget => self::usedUp($paid),
            default => new UsedUp(Allowance::MONEY, $this->keeper->budgetsFor(null, $errand) === [] || $payer === null ? UsedUp::NO_BUDGET : UsedUp::SOURCE_NOT_PAID, then: ResearchBudget::GO_ON_FREE),
        };
    }

    public function giveBack(int $receipt): void
    {
        $this->keeper->giveBack($receipt);
    }

    public function mayPay(Errand $errand, string $provider): bool
    {
        return $this->payerOf($errand, $provider) !== null && $this->keeper->allows($errand, $provider);
    }

    public function putInForce(ResearchBudget $budget): void
    {
        foreach (self::PERIODS as $window => $period) {
            $money = $budget->getAttribute($window.'_usd');
            $tokens = $budget->limits[Unit::TOKENS][$window] ?? null;

            if ($budget->month_usd === null || ($money === null && $tokens === null)) {
                continue;
            }

            AiBudget::query()->create([
                'scope' => $budget->module === null ? AiBudget::COMPANY : AiBudget::COMPANY_MODULE,
                'legal_entity_id' => $budget->legal_entity_id, 'module' => $budget->module, 'watchlist_id' => $budget->watchlist_id, 'provider' => $budget->provider,
                'period' => $period, 'limit_usd' => $money ?? $budget->month_usd, 'limit_tokens' => $tokens, 'paid_sources' => $budget->paid_sources,
                'ends_on' => $budget->until?->toDateString(), 'research_budget_id' => $budget->id, 'warn_at_fraction' => '0.800',
            ]);
        }
    }

    public function putOutOfForce(ResearchBudget $budget): void
    {
        AiBudget::query()->where('research_budget_id', $budget->id)->update(['is_enabled' => false]);
    }

    public function keepUnder(ResearchCeiling $ceiling): void
    {
        $holds = AiBudget::query()->where('research_ceiling_id', $ceiling->id);

        if ($ceiling->month_usd === null) {
            $holds->delete();

            return;
        }

        AiBudget::query()->updateOrCreate(['research_ceiling_id' => $ceiling->id, 'period' => AiBudget::MONTHLY], [
            'scope' => $ceiling->reaches_all && $ceiling->module !== null ? AiBudget::MODULE : AiBudget::GROUP,
            'module' => $ceiling->module, 'provider' => $ceiling->provider, 'limit_usd' => $ceiling->month_usd, 'is_enabled' => $ceiling->is_on,
        ]);
    }

    private function payerOf(Errand $errand, string $provider): ?User
    {
        $approver = null;

        foreach ($this->keeper->budgetsFor(null, $errand, $provider) as $budget) {
            $approver ??= $budget->research_budget_id === null ? null : ResearchBudget::query()->find($budget->research_budget_id)?->decided_by;
        }

        $payer = User::query()->find($errand->paidBy ?? $errand->askedBy ?? $approver);

        return match (true) {
            $payer?->is_active !== true => null,
            // For an employee it takes a person with the right to spend, and an office that pays for it.
            $this->ceiling->stands() && $this->pays->whyNot($payer, static fn (User $one): bool => $one->hasPermission(Permissions::STRATEGY_MANAGE_RESEARCH), $provider) !== null => null,
            default => $payer,
        };
    }

    /** What somebody approved to follow, now that this budget has no room. Inside the scope of the company. */
    public static function usedUp(AiBudget $budget): UsedUp
    {
        $research = $budget->research_budget_id === null ? null : ResearchBudget::query()->find($budget->research_budget_id);
        $begins = CarbonImmutable::parse($budget->windowStart());

        return new UsedUp(
            Allowance::MONEY,
            UsedUp::LIMIT,
            (string) array_search($budget->period, self::PERIODS, true),
            $research?->id,
            // A budget of the assistant or a common ceiling says nothing about research, and what is free goes on.
            $research?->when_used_up ?? ResearchBudget::GO_ON_FREE,
            match ($budget->period) {
                AiBudget::DAILY => $begins->addDay(),
                AiBudget::MONTHLY => $begins->addMonth(),
                default => null,
            },
            $research?->provider,
        );
    }
}
