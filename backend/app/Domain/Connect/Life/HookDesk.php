<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Messages;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectDelivery;
use App\Models\ConnectHook;
use App\Models\ConnectSource;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The life of a door for messages: made by a person, who sees its address and its secret once and enters them at the
 * provider themselves. Nothing is asked of a provider here, and no code of the platform could switch messages on there.
 *
 * A door belongs to one source, and through it to one company. What comes through it is of that source or of nobody.
 */
final readonly class HookDesk
{
    public function __construct(private AuditLogger $audit, private LegalEntityContext $entities, private Manifests $manifests) {}

    /** What the connector of this source says of messages, or null where it has none to send. */
    public function messagesOf(ConnectSource $source): ?Messages
    {
        $account = $this->accountOf($source);

        if ($account === null || $account->origin === ConnectAccount::FILE) {
            return null;
        }

        try {
            return Messages::of($this->manifests->of($account));
        } catch (Refused) {
            return null;
        }
    }

    public function make(ConnectSource $source, User $by): ShownOnce
    {
        $messages = $this->messagesOf($source) ?? throw NotSo::because('no_messages_from_there');
        $door = Str::random(32);
        $secret = $messages->secret === Messages::OURS ? Str::random(48) : null;

        $hook = $this->entities->runOnly((int) $source->legal_entity_id, fn (): ConnectHook => DB::transaction(function () use ($source, $by, $door, $secret): ConnectHook {
            // One after another, so that a source has one door however often somebody presses.
            $now = ConnectSource::query()->lockForUpdate()->find($source->id);
            $account = $now === null ? null : $this->accountOf($now);

            if ($now === null || $account === null || $now->state !== ConnectSource::GIVEN || $account->isOver()) {
                throw NotSo::because('source_is_over');
            }

            if (ConnectHook::query()->where('connect_source_id', $now->id)->where('state', '<>', ConnectHook::CLOSED)->exists()) {
                throw NotSo::because('has_a_door');
            }

            $hook = ConnectHook::query()->create([
                'legal_entity_id' => (int) $now->legal_entity_id, 'connect_source_id' => (int) $now->id, 'connect_account_id' => (int) $account->id, 'door' => self::digest($door), 'ends_with' => substr($door, -4),
                'sealed' => $secret, 'secret_at' => $secret === null ? null : now(), 'state' => $secret === null ? ConnectHook::WAITS : ConnectHook::OPEN, 'opened_at' => $secret === null ? null : now(), 'made_by' => $by->id,
            ]);
            $this->written($hook, 'door_made', $by);

            return $hook;
        }));

        return new ShownOnce($hook, self::address($door), $secret);
    }

    /**
     * Another secret. Messages signed with the one before are let in for a while longer, because some are on their way
     * and the provider is told by hand; not where somebody else may know it.
     *
     * @param  ?string  $given  the one the provider shows, where it is theirs to make
     */
    public function changeSecret(ConnectHook $hook, #[\SensitiveParameter] ?string $given, bool $isKnownToOthers, int $seen, User $by): ShownOnce
    {
        $messages = $this->messagesOf($this->sourceOf($hook)) ?? throw NotSo::because('no_messages_from_there');
        $isOurs = $messages->secret === Messages::OURS;
        $given = $given === null ? null : trim($given);

        if ($isOurs ? $given !== null : ($given === null || ! WhatWasTyped::isASecret($given) || strlen($given) < 12)) {
            throw NotSo::because($isOurs ? 'secret_is_made_here' : 'secret_unfit');
        }

        $secret = $given ?? Str::random(48);
        $now = $this->move($hook, $seen, function (ConnectHook $now) use ($secret, $isKnownToOthers, $by): void {
            $now->state === ConnectHook::CLOSED && throw NotSo::because('door_is_closed');
            $hadOne = $now->sealed !== null && $now->sealed !== $secret && ! $isKnownToOthers;
            $now->fill([
                'sealed_before' => $hadOne ? $now->sealed : null, 'before_until' => $hadOne ? now()->addHours((int) config('premier.hub.secret_overlap_hours')) : null,
                'sealed' => $secret, 'secret_at' => now(), 'state' => $now->state === ConnectHook::WAITS ? ConnectHook::OPEN : $now->state, 'opened_at' => $now->opened_at ?? now(),
            ]);
            $this->written($now, 'door_secret_changed', $by, ['ends_at_once' => ! $hadOne]);
        });

        return new ShownOnce($now, null, $isOurs ? $secret : null);
    }

    /** Whoever knocks is told what a door that does not exist would tell. The reading by rhythm goes on. */
    public function pause(ConnectHook $hook, int $seen, User $by): ConnectHook
    {
        return $this->move($hook, $seen, function (ConnectHook $now) use ($by): void {
            $now->state === ConnectHook::OPEN || throw NotSo::because('door_is_not_open');
            $now->state = ConnectHook::PAUSED;
            $this->written($now, 'door_paused', $by);
        });
    }

    public function open(ConnectHook $hook, int $seen, User $by): ConnectHook
    {
        return $this->move($hook, $seen, function (ConnectHook $now) use ($by): void {
            $now->state === ConnectHook::PAUSED || throw NotSo::because('door_is_not_paused');
            // Nothing could come while it was shut, so the silence is counted anew.
            $now->fill(['state' => ConnectHook::OPEN, 'opened_at' => now(), 'quiet_since' => null]);
            $this->written($now, 'door_opened', $by);
        });
    }

    /** For good: the address leads nowhere, both secrets are gone, and what waited is dropped unread. */
    public function close(ConnectHook $hook, int $seen, User $by): ConnectHook
    {
        return $this->move($hook, $seen, function (ConnectHook $now) use ($by): void {
            $now->state === ConnectHook::CLOSED && throw NotSo::because('door_is_closed');
            $now->fill(['state' => ConnectHook::CLOSED, 'sealed' => null, 'sealed_before' => null, 'before_until' => null, 'quiet_since' => null, 'closed_at' => now(), 'closed_by' => $by->id]);
            ConnectDelivery::query()->where('connect_hook_id', $now->id)->whereIn('state', [...ConnectDelivery::LIVE, ConnectDelivery::SET_ASIDE])
                ->update(['state' => ConnectDelivery::DROPPED, 'why' => 'door_is_closed', 'sealed' => null, 'lease' => null, 'lease_until' => null, 'worked_at' => now()]);
            $this->written($now, 'door_closed', $by);
        });
    }

    /** By this a door is looked up. The name itself is nowhere kept. */
    public static function digest(#[\SensitiveParameter] string $door): string
    {
        return hash('sha256', 'door:'.$door);
    }

    private static function address(string $door): string
    {
        return rtrim((string) config('app.url'), '/').route('api.v1.hooks.knock', ['door' => $door], false);
    }

    private function move(ConnectHook $hook, int $seen, Closure $change): ConnectHook
    {
        return $this->entities->runOnly((int) $hook->legal_entity_id, static fn (): ConnectHook => DB::transaction(static function () use ($hook, $seen, $change): ConnectHook {
            $now = ConnectHook::query()->lockForUpdate()->findOrFail($hook->id);
            $seen === $now->lock_version || throw NotSo::because('changed_meanwhile');
            $change($now);
            $now->lock_version++;
            $now->save();

            return $now;
        }));
    }

    private function sourceOf(ConnectHook $hook): ConnectSource
    {
        return $this->entities->runOnly((int) $hook->legal_entity_id, static fn (): ConnectSource => ConnectSource::query()->findOrFail($hook->connect_source_id));
    }

    private function accountOf(ConnectSource $source): ?ConnectAccount
    {
        return $this->entities->runOnly((int) $source->held_by, static fn (): ?ConnectAccount => ConnectAccount::query()->find($source->connect_account_id));
    }

    /** @param  array<string, scalar>  $facts */
    private function written(ConnectHook $hook, string $what, User $by, array $facts = []): void
    {
        $this->audit->log('enterprise.hub.'.$what, $hook, context: ['legal_entity_id' => (int) $hook->legal_entity_id, 'source' => (int) $hook->connect_source_id, ...$facts], actor: $by);
        // Beside what else was changed of the account, with the company that holds it.
        $this->entities->runOnly((int) $this->sourceOf($hook)->held_by, static function () use ($hook, $what, $by, $facts): void {
            $account = ConnectAccount::query()->findOrFail($hook->connect_account_id);
            ConnectChange::query()->create([
                'legal_entity_id' => (int) $account->legal_entity_id, 'connect_account_id' => (int) $account->id, 'what' => $what, 'state_before' => $account->state, 'state_after' => $account->state,
                'facts' => ['source' => (int) $hook->connect_source_id, ...$facts], 'by' => $by->id, 'at' => now(),
            ]);
        });
    }
}
