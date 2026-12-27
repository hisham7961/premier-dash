<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\CountsWhatAskingCosts;
use App\Models\ConnectAccount;
use App\Models\ConnectBudget;
use App\Models\ConnectSpending;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Whether a question that costs may be asked: each is counted by the price its connector names before it is asked, within
 * the sum for a month that two people agreed to. Without a sum, with one that is used up, or where nobody knows the
 * price, it is not asked.
 *
 * What was spent is worked out here. What the provider bills is what its own bill says.
 */
final readonly class Spending implements CountsWhatAskingCosts
{
    public function __construct(private LegalEntityContext $entities) {}

    public function mayAsk(ConnectAccount $account): bool
    {
        return $this->inForce($account) !== null;
    }

    public function whyNot(ConnectAccount $account, array $costs): ?string
    {
        $budget = $this->inForce($account);

        return match (true) {
            $budget === null => 'costs_without_a_budget',
            ! isset($costs['each']) || $costs['each']['currency'] !== $budget->currency => 'costs_without_a_price',
            $this->spent($account, $budget->currency)->plus($costs['each']['amount'])->isGreaterThan($budget->amount) => 'costs_used_up',
            default => null,
        };
    }

    /** One statement of the database, so of two at once that want the last cent one has it. */
    public function count(ConnectAccount $account, array $costs): ?string
    {
        $why = $this->whyNot($account, $costs);

        if ($why !== null) {
            return $why;
        }

        ['amount' => $each, 'currency' => $currency] = $costs['each'];
        $counted = DB::select('insert into connect_spendings as s (legal_entity_id, connect_account_id, month, currency, questions, amount, created_at, updated_at) values (?, ?, ?, ?, 1, ?, now(), now())
            on conflict (connect_account_id, month, currency) do update set questions = s.questions + 1, amount = s.amount + excluded.amount, updated_at = now()
            where s.amount + excluded.amount <= (select b.amount from connect_budgets b where b.connect_account_id = s.connect_account_id and b.legal_entity_id = s.legal_entity_id and b.state = ?) returning s.id',
            [$account->legal_entity_id, $account->id, self::month()->toDateString(), $currency, $each, ConnectBudget::APPROVED]);

        return $counted === [] ? 'costs_used_up' : null;
    }

    /** What was asked this month comes to so much by the price of the connector. */
    public function spent(ConnectAccount $account, string $currency): BigDecimal
    {
        return BigDecimal::of($this->thisMonth($account, $currency)?->amount ?? '0');
    }

    public function thisMonth(ConnectAccount $account, string $currency): ?ConnectSpending
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectSpending => ConnectSpending::query()->where('connect_account_id', $account->id)->where('month', self::month()->toDateString())->where('currency', $currency)->first());
    }

    public function inForce(ConnectAccount $account): ?ConnectBudget
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectBudget => ConnectBudget::query()->where('connect_account_id', $account->id)->where('state', ConnectBudget::APPROVED)->first());
    }

    private static function month(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfMonth();
    }
}
