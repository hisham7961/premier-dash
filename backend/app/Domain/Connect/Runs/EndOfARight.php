<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Connect\Life\AccountDesk;
use App\Models\ConnectAccount;
use Illuminate\Support\Facades\DB;

/** A provider said that the right of an account has ended. The account is stopped as a whole, whoever heard it, and it is told once. */
final readonly class EndOfARight
{
    public function __construct(private LegalEntityContext $entities, private AccountDesk $accounts, private Ending $ending) {}

    public function of(ConnectAccount $account): void
    {
        $this->entities->runOnly((int) $account->legal_entity_id, fn () => DB::transaction(function () use ($account): void {
            // Several hear it at once. The first of them writes it down and says it.
            $held = ConnectAccount::query()->lockForUpdate()->findOrFail($account->id);

            if ($held->state !== ConnectAccount::NEEDS_AUTHORITY && $this->accounts->rightEnded($held)->state === ConnectAccount::NEEDS_AUTHORITY) {
                $this->ending->say(new SourceNews(SourceNews::AUTHORITY_ENDED, (int) $account->legal_entity_id, (int) $account->id));
            }
        }));
    }
}
