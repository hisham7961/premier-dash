<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Connect\Runs\Ending;
use App\Domain\Connect\Runs\EndOfARight;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectHook;
use App\Models\ConnectRun;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * An account from its first page to its last day: tried, switched on, held, let go on, given a new right and ended. Each
 * move has its condition and stands in the changes of the account and on the trail. Nothing here is moved up by an
 * answer of a provider alone: a page that was read shows that it can be switched on, and a person does it.
 *
 * All of them are moves of {@see AccountDesk}, the only writer of an account: its row is held and the version somebody saw
 * is compared.
 */
final readonly class Moves
{
    /** In these an account has a right somebody gave, and may be asked. */
    private const ASKED_IN = [ConnectAccount::AUTHORISED, ConnectAccount::TESTED, ConnectAccount::ACTIVE];

    public function __construct(
        private AccountDesk $desk,
        private Proof $proof,
        private LegalEntityContext $entities,
        private AuditLogger $audit,
        private Ending $ending,
        private EndOfARight $rights,
        private HookDesk $hooks,
        private Budgets $budgets,
    ) {}

    /**
     * One page out of the account, now. What came is shown and kept nowhere.
     *
     * @return array{account: ConnectAccount, page: array<string, mixed>, change: int}
     */
    public function test(ConnectAccount $account, ?ConnectSource $source, ?string $dataset, User $by): array
    {
        $asked = $this->fresh($account);
        in_array($asked->state, self::ASKED_IN, true) || throw NotSo::because(self::whyNotAsked($asked));

        try {
            $page = $this->proof->onePage($asked, $source, $dataset);
        } catch (Refused $refused) {
            // The provider says that the right is over. That is so for the whole account, whoever asked.
            throw NotSo::of($this->rights->heard($asked, $refused));
        }

        $page['taken'] > 0 || $page['refused_all'] === 0 || throw NotSo::because('nothing_fits');
        $change = null;
        // Of which kind the account was and who saw the rows is written down now. Later nobody could say it of this page.
        $how = ['is_trial' => Proof::isATrial($asked), 'is_shown' => $this->proof->isShownTo($by, $asked, $page['source'], $page['dataset'])];
        $now = $this->desk->move($asked, $asked->lock_version, function (ConnectAccount $now) use ($page, $by, $how, &$change): void {
            $before = $now->state;
            $now->proven_at = now();
            ($now->state !== ConnectAccount::ACTIVE && ($now->state !== ConnectAccount::TESTED || $now->state_why !== null)) && $this->desk->into($now, ConnectAccount::TESTED, null, $by);
            $change = $this->desk->written($now, 'tested', $before, $by, ['dataset' => $page['dataset'], 'source' => $page['source'], 'rows' => $page['taken'], 'refused' => $page['refused_all'], 'version' => $now->manifest_version, 'manifest' => $this->desk->manifestOf($now)->digest()] + $how);
            $this->audit->log('enterprise.account.tested', $now, context: ['dataset' => $page['dataset'], 'rows' => $page['taken']], actor: $by);
            // One that was read before its right ended reads again when it is switched on, and not with the first page.
            $this->asItWent($now) === ConnectAccount::ACTIVE || $this->readsAgain($now, $by);
        });

        return ['account' => $now, 'page' => $page, 'change' => (int) $change?->id];
    }

    /** From now on it is read by its rhythm. Only after a page came with the right it holds, and with a source that is some company's. */
    public function activate(ConnectAccount $account, int $seen, User $by): ConnectAccount
    {
        return $this->desk->move($account, $seen, function (ConnectAccount $now) use ($by): void {
            $now->state === ConnectAccount::ACTIVE && throw NotSo::because('active_already');
            $now->state === ConnectAccount::TESTED && $now->proven_at !== null || throw NotSo::because(in_array($now->state, self::ASKED_IN, true) ? 'test_first' : self::whyNotAsked($now));
            $this->hasASource($now) || throw NotSo::because('needs_a_source');
            $this->goesOn($now, 'activated', $by);
        });
    }

    /** Nothing is asked until somebody lets it go on. The right stays, and what was read stays. */
    public function pause(ConnectAccount $account, string $why, int $seen, User $by): ConnectAccount
    {
        $why = Reason::of($why);

        return $this->desk->move($account, $seen, function (ConnectAccount $now) use ($why, $by): void {
            in_array($now->state, [ConnectAccount::TESTED, ConnectAccount::ACTIVE], true) || throw NotSo::because($now->state === ConnectAccount::PAUSED ? 'paused_now' : self::whyNotAsked($now));
            $before = $now->state;
            $this->desk->into($now, ConnectAccount::PAUSED, null, $by);
            $this->desk->written($now, 'paused', $before, $by, ['why' => $why]);
            $this->audit->log('enterprise.account.paused', $now, actor: $by);
        });
    }

    /**
     * As it stood before the pause: one that nobody had switched on is not switched on by this. Where its right ended
     * meanwhile, or is another than the one that was tried, or no source is any company's now, it stands where that has to
     * be put right first.
     */
    public function resume(ConnectAccount $account, int $seen, User $by): ConnectAccount
    {
        return $this->desk->move($account, $seen, function (ConnectAccount $now) use ($by): void {
            $now->state === ConnectAccount::PAUSED || throw NotSo::because('not_paused');
            $held = ConnectSecret::query()->where('connect_account_id', $now->id)->whereNull('ended_at')->where('key', '<>', ConnectSecret::SHORT)->get();

            if ($held->contains(static fn (ConnectSecret $one): bool => $one->isOver()) || $this->lacksARight($now)) {
                $this->desk->into($now, ConnectAccount::NEEDS_AUTHORITY, Refused::AUTHORITY_ENDED, $by);
                $this->desk->written($now, 'resumed', ConnectAccount::PAUSED, $by);
            } elseif ($now->proven_at === null) {
                $this->desk->into($now, ConnectAccount::AUTHORISED, 'test_first', $by);
                $this->desk->written($now, 'resumed', ConnectAccount::PAUSED, $by);
            } elseif ($this->beforeThePause($now) !== ConnectAccount::ACTIVE || ! $this->hasASource($now)) {
                $this->desk->into($now, ConnectAccount::TESTED, $this->hasASource($now) ? null : 'needs_a_source', $by);
                $this->desk->written($now, 'resumed', ConnectAccount::PAUSED, $by);
            } else {
                $this->goesOn($now, 'resumed', $by);
            }

            $this->audit->log('enterprise.account.resumed', $now, context: ['state' => $now->state], actor: $by);
        });
    }

    /**
     * Another right for one that still holds. It takes the place of the old one at once, is looked into and tried, and the
     * account goes on only when a page came with it.
     *
     * @param  array<array-key, mixed>  $secrets
     * @return array{account: ConnectAccount, stopped: ?string, page: array<string, mixed>|null}
     */
    public function rotate(ConnectAccount $account, #[\SensitiveParameter] array $secrets, ?CarbonImmutable $endsAt, int $seen, User $by): array
    {
        $now = $this->fresh($account);
        in_array($now->state, [...self::ASKED_IN, ConnectAccount::PAUSED], true) || throw NotSo::because($now->state === ConnectAccount::NEEDS_AUTHORITY ? 'renew_instead' : self::whyNotAsked($now));
        $goesTo = match ($now->state) {
            ConnectAccount::ACTIVE => ConnectAccount::ACTIVE, ConnectAccount::AUTHORISED => $this->asItWent($now), default => ConnectAccount::TESTED
        };
        $given = $this->desk->giveSecrets($now, $secrets, $endsAt, $seen, $by);

        return $this->takenUp($given, $goesTo, $by);
    }

    /**
     * A new right for one that ended, pasted here or given on the page of the provider a moment ago. What was missed is
     * read again from where it stopped.
     *
     * @param  array<array-key, mixed>|null  $secrets  null where it came by the page of the provider
     * @return array{account: ConnectAccount, stopped: ?string, page: array<string, mixed>|null}
     */
    public function renew(ConnectAccount $account, #[\SensitiveParameter] ?array $secrets, ?CarbonImmutable $endsAt, int $seen, User $by): array
    {
        $now = $this->fresh($account);
        in_array($now->state, [ConnectAccount::NEEDS_AUTHORITY, ConnectAccount::AUTHORISED], true) || throw NotSo::because($now->isOver() ? 'account_is_over' : 'right_holds');
        $goesTo = $this->asItWent($now);

        if ($secrets !== null) {
            $now = $this->desk->giveSecrets($now, $secrets, $endsAt, $seen, $by);
        } else {
            $seen === $now->lock_version || throw NotSo::because('changed_meanwhile');
            $now->state === ConnectAccount::AUTHORISED || throw NotSo::because($now->state_why === 'right_beyond' ? 'right_beyond' : 'not_before_a_right');
        }

        return $this->takenUp($now, $goesTo, $by);
    }

    /**
     * Somebody saw how far the right reaches now and agrees to it. What they say yes to is the list they were shown.
     *
     * @param  list<string>  $rights
     */
    public function allow(ConnectAccount $account, array $rights, int $seen, User $by): ConnectAccount
    {
        return $this->desk->move($account, $seen, function (ConnectAccount $now) use ($rights, $by): void {
            $now->state === ConnectAccount::NEEDS_AUTHORITY && $now->state_why === 'right_beyond' || throw NotSo::because('nothing_to_allow');
            $more = $this->beyond($now);
            sort($rights);
            $rights === $more || throw NotSo::because('changed_meanwhile');
            $now->rights_allowed = array_values(array_unique([...(array) $now->rights_allowed, ...$more]));
            $this->desk->into($now, ConnectAccount::AUTHORISED, null, $by);
            $this->desk->written($now, 'rights_allowed', ConnectAccount::NEEDS_AUTHORITY, $by, ['rights' => $more]);
            $this->audit->log('enterprise.account.rights_allowed', $now, context: ['rights' => $more], actor: $by);
        });
    }

    /** @return list<string> what the right it holds reaches beyond what somebody agreed to */
    public function beyond(ConnectAccount $account): array
    {
        $line = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectChange => ConnectChange::query()->where('connect_account_id', $account->id)->where('what', 'right_beyond')->orderByDesc('id')->first());
        $more = $account->state_why === 'right_beyond' ? array_values((array) ($line?->facts['rights'] ?? [])) : [];
        sort($more);

        return $more;
    }

    /**
     * It is over: the right is destroyed here at once, what waits in the line ends, no message is read any more, and what
     * was read stays as of a source that is gone, for as long as its rule says.
     */
    public function disconnect(ConnectAccount $account, string $why, int $seen, User $by): ConnectAccount
    {
        $why = Reason::of($why);

        return $this->desk->move($account, $seen, function (ConnectAccount $now) use ($why, $by): void {
            $now->isOver() && throw NotSo::because('account_is_over');
            $this->ends($now, ConnectAccount::DISCONNECTED, ['why' => $why], $by);
        });
    }

    /** Its connector is not kept up any more. The account ends, and the line names the one that tells the same from now on. */
    public function retire(ConnectAccount $account, ?ConnectAccount $goesOnWith, int $seen, User $by): ConnectAccount
    {
        return $this->desk->move($account, $seen, function (ConnectAccount $now) use ($goesOnWith, $by): void {
            $now->isOver() && throw NotSo::because('account_is_over');
            $this->isRetired($now) || throw NotSo::because('connector_is_kept_up');

            if ($goesOnWith !== null) {
                (int) $goesOnWith->id !== (int) $now->id && (int) $goesOnWith->legal_entity_id === (int) $now->legal_entity_id && ! $goesOnWith->isOver() || throw NotSo::because('goes_on_with_none');
            }

            $this->ends($now, ConnectAccount::RETIRED, ['goes_on_with' => $goesOnWith?->id], $by);
        });
    }

    /** @param  array<string, mixed>  $facts */
    private function ends(ConnectAccount $now, string $state, array $facts, User $by): void
    {
        $before = $now->state;
        $secrets = $this->desk->endSecrets($now, $state, $by);
        $this->budgets->end($now, $by);
        $sources = $this->given($now);

        foreach ($sources->groupBy('legal_entity_id') as $company => $its) {
            $this->entities->runOnly((int) $company, function () use ($company, $its, $state, $by): void {
                $ids = $its->pluck('id')->all();
                ConnectHook::query()->whereIn('connect_source_id', $ids)->where('state', '<>', ConnectHook::CLOSED)->get()->each(fn (ConnectHook $hook) => $this->hooks->close($hook, $hook->lock_version, $by));
                // However many wait: one statement, and each worker that has one finds that it is not its any more.
                ConnectRun::query()->whereIn('connect_source_id', $ids)->whereIn('state', ConnectRun::LIVE)
                    ->update(['state' => ConnectRun::FAILED, 'why' => 'account_is_over', 'detail' => null, 'lease' => null, 'lease_until' => null, 'ended_at' => now()]);
                ConnectStream::query()->whereIn('connect_source_id', $ids)->update(['is_on' => false, 'next_at' => null]);
                ConnectSource::query()->whereKey($ids)->update(['state' => ConnectSource::ENDED, 'ended_at' => now(), 'ended_by' => $by->id, 'ended_why' => $state]);
                $this->audit->log('enterprise.source.gone', null, context: ['legal_entity_id' => (int) $company, 'sources' => count($ids)], actor: $by);
            });
        }

        // What was found and never given to anybody.
        $this->desk->sourcesOf($now, static fn (Builder $all): int => $all->update(['state' => ConnectSource::ENDED, 'ended_at' => now(), 'ended_by' => $by->id, 'ended_why' => $state]));
        $now->proven_at = null;
        $this->desk->into($now, $state, null, $by);
        $this->desk->written($now, $state, $before, $by, array_filter([...$facts, 'secrets_ended' => $secrets, 'sources' => $sources->count()]));
        $this->audit->log("enterprise.account.{$state}", $now, context: ['secrets' => $secrets, 'sources' => $sources->count()], actor: $by);
        $this->ending->say(new SourceNews(SourceNews::ACCOUNT_OVER, (int) $now->legal_entity_id, (int) $now->id, facts: ['by' => (int) $by->id]));
    }

    /**
     * The right is there. How far it reaches, what stands in the account, one page, and it goes on as it went before. Where
     * one of these does not hold, the right stays and the account waits there, with the reason. One that somebody had
     * paused stands paused again: a new right is no word that it may go on.
     *
     * @return array{account: ConnectAccount, stopped: ?string, page: array<string, mixed>|null}
     */
    private function takenUp(ConnectAccount $account, string $goesTo, User $by): array
    {
        if ($account->state === ConnectAccount::PAUSED) {
            return ['account' => $account, 'stopped' => 'paused_now', 'page' => null];
        }

        if ($account->state === ConnectAccount::NEEDS_AUTHORITY) {
            return ['account' => $account, 'stopped' => $account->state_why ?? 'not_before_a_right', 'page' => null];
        }

        // Not switched on by the old right: the new one has to show that it reads.
        $account = $this->desk->move($account, null, function (ConnectAccount $now) use ($by): void {
            in_array($now->state, self::ASKED_IN, true) && $this->desk->into($now, ConnectAccount::AUTHORISED, null, $by);
        });
        $page = null;
        $hadEnded = $this->endedUnanswered($account);

        try {
            $account = $this->desk->findSources($account, $by)['account'];

            if ($account->state === ConnectAccount::NEEDS_AUTHORITY) {
                return ['account' => $account, 'stopped' => $account->state_why, 'page' => null];
            }

            ['account' => $account, 'page' => $page] = $this->test($account, null, null, $by);

            if ($goesTo === ConnectAccount::ACTIVE) {
                $account = $this->activate($account, $account->lock_version, $by);
            }
        } catch (NotSo $not) {
            return ['account' => $this->fresh($account), 'stopped' => $not->problems[0], 'page' => $page];
        }

        // Where the old one had ended, that the new one reads was written down when it did.
        if (! $hadEnded || $goesTo === ConnectAccount::PAUSED) {
            $account = $this->desk->move($account, null, function (ConnectAccount $now) use ($goesTo, $by): void {
                $before = $now->state;
                $goesTo === ConnectAccount::PAUSED && $this->desk->into($now, ConnectAccount::PAUSED, null, $by);
                $this->desk->written($now, 'right_renewed', $before, $by);
                $this->audit->log('enterprise.account.right_renewed', $now, actor: $by);
            });
        }

        return ['account' => $account, 'stopped' => $goesTo === ConnectAccount::PAUSED ? 'paused_now' : null, 'page' => $page];
    }

    /** What is new is asked for at the next minute, and what was missed with it. */
    private function goesOn(ConnectAccount $now, string $what, User $by): void
    {
        $before = $now->state;
        $this->desk->into($now, ConnectAccount::ACTIVE, null, $by);
        $this->desk->written($now, $what, $before, $by);
        $what === 'activated' && $this->audit->log('enterprise.account.activated', $now, actor: $by);
        $this->readsAgain($now, $by);

        foreach ($this->given($now)->groupBy('legal_entity_id') as $company => $its) {
            $this->entities->runOnly((int) $company, static fn (): int => ConnectStream::query()->whereIn('connect_source_id', $its->pluck('id')->all())->where('is_on', true)->update(['next_at' => now()]));
        }
    }

    /**
     * The right had ended, and the account reads with another one. Said once for each end, while the row is held, and by
     * whichever way the new right came: pasted, given on the page of the provider, or by the steps of connecting.
     */
    private function readsAgain(ConnectAccount $now, User $by): void
    {
        if (! $this->endedUnanswered($now)) {
            return;
        }

        $this->desk->written($now, 'right_renewed', $now->state, $by);
        $this->audit->log('enterprise.account.right_renewed', $now, actor: $by);
        $this->ending->say(new SourceNews(SourceNews::AUTHORITY_GIVEN, (int) $now->legal_entity_id, (int) $now->id, facts: ['by' => (int) $by->id]));
    }

    /** Whether its right ended and nobody has said since that it reads again. */
    private function endedUnanswered(ConnectAccount $account): bool
    {
        return $this->lineOf($account, static fn (Builder $its): Builder => $its->whereIn('what', ['right_ended', 'right_renewed']))?->what === 'right_ended';
    }

    /** Whether anything of it may be read: a source that is some company's and is not held back. */
    private function hasASource(ConnectAccount $account): bool
    {
        return $this->desk->sourcesOf($account, static fn (Builder $all): bool => $all->where('state', ConnectSource::GIVEN)->whereNull('held_back_at')->exists());
    }

    /**
     * Where a person who gives it a right wants it: read, where somebody had switched it on; paused, where the last word
     * about it was a pause; and otherwise tried, until somebody switches it on.
     */
    private function asItWent(ConnectAccount $account): string
    {
        $last = $this->lineOf($account, static fn (Builder $its): Builder => $its->whereIn('what', ['paused', 'resumed'])->orWhere('state_before', ConnectAccount::ACTIVE)->orWhere('state_after', ConnectAccount::ACTIVE));

        return match ($last?->what) {
            null => ConnectAccount::TESTED, 'paused' => ConnectAccount::PAUSED, 'resumed' => $this->beforeThePause($account), default => ConnectAccount::ACTIVE
        };
    }

    private function beforeThePause(ConnectAccount $account): string
    {
        return $this->lineOf($account, static fn (Builder $its): Builder => $its->where('what', 'paused'))->state_before ?? ConnectAccount::TESTED;
    }

    /** @param  Closure(Builder<ConnectChange>): Builder<ConnectChange>  $which */
    private function lineOf(ConnectAccount $account, Closure $which): ?ConnectChange
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectChange => ConnectChange::query()->where('connect_account_id', $account->id)->where($which)->orderByDesc('id')->first());
    }

    /** Said by the connector, or there is no such connector any more. */
    private function isRetired(ConnectAccount $now): bool
    {
        try {
            $this->desk->manifestOf($now);

            return $this->desk->retired($now) !== null;
        } catch (NotSo) {
            return true;
        }
    }

    private function lacksARight(ConnectAccount $now): bool
    {
        $held = ConnectSecret::query()->where('connect_account_id', $now->id)->whereNull('ended_at')->pluck('key')->all();

        return array_diff(array_column(array_filter($this->desk->manifestOf($now)->auth['secrets'] ?? [], static fn (array $one): bool => ! ($one['optional'] ?? false)), 'key'), $held) !== [];
    }

    /** @return Collection<int, ConnectSource> also those of another company than the one that holds the account */
    private function given(ConnectAccount $account): Collection
    {
        return $this->desk->sourcesOf($account, static fn (Builder $all): Collection => $all->where('state', ConnectSource::GIVEN)->get());
    }

    private function fresh(ConnectAccount $account): ConnectAccount
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectAccount => ConnectAccount::query()->find($account->id)) ?? throw NotSo::because('account_gone');
    }

    private static function whyNotAsked(ConnectAccount $account): string
    {
        return match ($account->state) {
            ConnectAccount::PAUSED => 'paused_now',
            ConnectAccount::DISCONNECTED, ConnectAccount::RETIRED => 'account_is_over',
            default => $account->state_why === 'right_beyond' ? 'right_beyond' : 'not_before_a_right',
        };
    }
}
