<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Models\ConnectAccount;
use App\Models\ConnectStorage;
use App\Models\User;

/**
 * The whole name of a storage a provider answered with, and one person who says yes or no to just this one for just this
 * account. Nothing of ours is sent there, so it takes one person and a password; what it lets in is read like any answer.
 */
final readonly class StorageDesk
{
    public function __construct(private AccountDesk $desk, private LegalEntityContext $entities, private AuditLogger $audit) {}

    /** @param  string  $host  the name that was shown. Another one meanwhile is not what somebody said yes to */
    public function decide(ConnectAccount $account, ConnectStorage $storage, bool $isApproved, string $host, User $by): ConnectAccount
    {
        return $this->desk->move($account, null, function (ConnectAccount $now) use ($storage, $isApproved, $host, $by): void {
            $now->isOver() && throw NotSo::because('account_is_over');
            $its = ConnectStorage::query()->where('connect_account_id', $now->id)->lockForUpdate()->findOrFail($storage->id);
            $its->host === $host || throw NotSo::because('look_again');
            $to = match (true) {
                $isApproved => ConnectStorage::APPROVED,
                $its->state === ConnectStorage::APPROVED => ConnectStorage::TAKEN_BACK,
                default => ConnectStorage::REFUSED,
            };
            $its->state === $to || (! $isApproved && $its->state === ConnectStorage::TAKEN_BACK) ? throw NotSo::because('decided_like_this') : null;
            $its->update(['state' => $to, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->desk->written($now, "storage_{$to}", $now->state, $by, ['host' => $host]);
            $this->audit->log("enterprise.account.storage_{$to}", $now, context: ['host' => $host], actor: $by);
        });
    }

    /** @return list<array<string, mixed>> what an account met, the one that waits for a word first */
    public function of(ConnectAccount $account): array
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, static fn (): array => ConnectStorage::query()->where('connect_account_id', $account->id)->with('decider:id,name')
            ->orderByRaw("state = 'asked' DESC")->orderByDesc('id')->limit(20)->get()
            ->map(static fn (ConnectStorage $one): array => [
                'id' => (int) $one->id, 'host' => $one->host, 'state' => $one->state,
                'says' => __("enterprise_wire.storage.state.{$one->state}", locale: 'en'), 'says_ar' => __("enterprise_wire.storage.state.{$one->state}", locale: 'ar'),
                'seen_at' => $one->seen_at, 'decided_at' => $one->decided_at, 'decided_by' => $one->decider?->name,
            ])->all());
    }
}
