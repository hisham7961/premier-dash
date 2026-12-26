<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\AuditLogger;
use App\Domain\Connect\Contracts\Refused;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use Illuminate\Support\Facades\DB;

/** A provider said that the right has ended. The account waits for a person, and that is written once, whoever of several readings heard it first. */
final readonly class RightOver
{
    public function __construct(private AuditLogger $audit) {}

    /** Within the company that holds the account. @return bool whether it was this one that wrote it */
    public function of(ConnectAccount $account): bool
    {
        return DB::transaction(function () use ($account): bool {
            $now = ConnectAccount::query()->lockForUpdate()->findOrFail($account->id);

            if (! in_array($now->state, [ConnectAccount::AUTHORISED, ConnectAccount::TESTED, ConnectAccount::ACTIVE], true)) {
                return false;
            }

            $before = $now->state;
            $now->forceFill(['state' => ConnectAccount::NEEDS_AUTHORITY, 'state_why' => Refused::AUTHORITY_ENDED, 'state_at' => now(), 'state_by' => null, 'lock_version' => $now->lock_version + 1])->save();
            ConnectChange::query()->create(['legal_entity_id' => $now->legal_entity_id, 'connect_account_id' => $now->id, 'what' => 'right_ended', 'state_before' => $before, 'state_after' => $now->state, 'facts' => (object) []]);
            $this->audit->log('enterprise.account.right_ended', $now);

            return true;
        });
    }
}
