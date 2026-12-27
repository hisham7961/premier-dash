<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Way\Signing;
use App\Models\ConnectAccount;
use Illuminate\Support\Facades\DB;

/** A provider said that the right of an account has ended. The account is stopped as a whole, whoever heard it, and it is told once. */
final readonly class EndOfARight
{
    public function __construct(private LegalEntityContext $entities, private AccountDesk $accounts, private Ending $ending) {}

    /** What whoever asked goes on with: the refusal as it came, or that it was said to a right the account does not hold any more. */
    public function heard(ConnectAccount $account, Refused $refused): Refused
    {
        return $refused->why !== Refused::AUTHORITY_ENDED || $this->of($account, $refused->right) ? $refused : new Refused(Refused::RIGHT_REPLACED);
    }

    /**
     * @param  list<int>|null  $right  the one it was said of, as {@see Signing::rightOf()} tells it; null for whichever is held
     * @return bool whether it is the right the account holds
     */
    public function of(ConnectAccount $account, ?array $right = null): bool
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, fn (): bool => DB::transaction(function () use ($account, $right): bool {
            // Several hear it at once. The first of them writes it down and says it.
            $held = ConnectAccount::query()->lockForUpdate()->findOrFail($account->id);

            // Whoever gives another right holds this row, so it is known here which of the two came first.
            if ($right !== null && $right !== Signing::rightOf($held)) {
                return false;
            }

            if ($held->state !== ConnectAccount::NEEDS_AUTHORITY && $this->accounts->rightEnded($held)->state === ConnectAccount::NEEDS_AUTHORITY) {
                $this->ending->say(new SourceNews(SourceNews::AUTHORITY_ENDED, (int) $account->legal_entity_id, (int) $account->id));
            }

            return true;
        }));
    }
}
