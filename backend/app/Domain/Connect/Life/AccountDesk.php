<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Reading\FirstLook;
use App\Domain\Connect\Reading\FoundSource;
use App\Domain\Connect\Way\Consent;
use App\Domain\Connect\Way\Gate;
use App\Domain\Connect\Way\Rights;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * An account from the first word about it to the right to read it: described, given a right, looked into. To try it,
 * switch it on, pause it and end it is said by {@see Moves}, and each of those moves goes through {@see move()} too.
 *
 * What it says to a provider it says before it writes anything, so no row is locked while somebody else thinks.
 */
final readonly class AccountDesk
{
    public function __construct(
        private AuditLogger $audit,
        private LegalEntityContext $entities,
        private Manifests $manifests,
        private FirstLook $look,
        private Consent $consent,
        private HostDesk $hosts,
    ) {}

    /** @param  array<array-key, mixed>  $settings */
    public function draft(LegalEntity $company, string $provider, string $name, array $settings, User $by, string $origin = ConnectAccount::SHIPPED): ConnectAccount
    {
        $manifest = $this->manifests->newest($origin, $provider, (int) $company->id);

        if ($manifest === null || $manifest->whyRetired() !== null) {
            throw NotSo::because('unknown_provider');
        }

        $settings = WhatWasTyped::withoutTheEmpty($manifest, $settings);
        $this->held(WhatWasTyped::unfit($manifest, $settings));
        $state = WhatWasTyped::missing($manifest, $settings) === [] ? ConnectAccount::VALIDATED : ConnectAccount::DRAFT;

        return $this->inside((int) $company->id, function () use ($company, $manifest, $origin, $name, $settings, $state, $by): ConnectAccount {
            $account = ConnectAccount::query()->create([
                'legal_entity_id' => $company->id, 'provider' => $manifest->key, 'origin' => $origin, 'manifest_version' => $manifest->version, 'name' => $name,
                'settings' => $settings, 'state' => $state, 'state_at' => now(), 'state_by' => $by->id, 'created_by' => $by->id,
            ]);
            $this->written($account, 'drafted', null, $by, ['settings' => array_keys($settings)]);
            $this->audit->log('enterprise.account.drafted', $account, context: ['provider' => $manifest->key], actor: $by);
            $state === ConnectAccount::DRAFT || $this->hosts->askForThoseOf($account, $manifest, $by);

            return $account;
        });
    }

    /**
     * Its name and what was typed. A right was given for the place it was typed for: with another shop or another
     * server it is over, or it would be shown to whoever stands there. And what was found at the one place is not
     * known to stand at the other, so nothing of it is read before it was seen there.
     *
     * @param  array<array-key, mixed>|null  $settings  all of them, null where they stay
     */
    public function change(ConnectAccount $account, ?string $name, ?array $settings, int $seen, User $by): ConnectAccount
    {
        $manifest = $this->manifestOf($account);
        $settings = $settings === null ? null : WhatWasTyped::withoutTheEmpty($manifest, $settings);
        $settings === null || $this->held(WhatWasTyped::unfit($manifest, $settings));

        return $this->move($account, $seen, function (ConnectAccount $now) use ($manifest, $name, $settings, $by): void {
            $now->isOver() && throw NotSo::because('account_is_over');
            $before = $now->state;
            $was = (array) $now->settings;
            $now->name = $name ?? $now->name;

            // The order of keys is no change.
            if ($settings === null || $settings == $was) {
                $now->isDirty('name') && $this->audit->log('enterprise.account.changed', $now, context: ['what' => 'renamed'], actor: $by);

                return;
            }

            $now->settings = $settings;
            $ended = $this->endSecrets($now, 'settings_changed', $by);
            $this->holdBack($now);
            $isWhole = WhatWasTyped::missing($manifest, $settings) === [];
            $this->into($now, $isWhole ? ConnectAccount::VALIDATED : ConnectAccount::DRAFT, null, $by);
            [$now->failing_since, $now->failing_why, $now->answered_at, $now->proven_at] = [null, null, null, null];
            $changed = array_keys(array_filter($settings + $was, static fn (mixed $_, string $key): bool => ($settings[$key] ?? null) !== ($was[$key] ?? null), ARRAY_FILTER_USE_BOTH));
            $this->written($now, 'settings_changed', $before, $by, ['settings' => $changed, 'secrets_ended' => $ended]);
            $this->audit->log('enterprise.account.changed', $now, context: ['settings' => $changed], actor: $by);
            $isWhole && $this->hosts->askForThoseOf($now, $manifest, $by);
        });
    }

    /**
     * The right to read, as pasted. It goes in and never out again.
     *
     * @param  array<array-key, mixed>  $secrets  by the key the manifest gives each; one left out stays as it is
     */
    public function giveSecrets(ConnectAccount $account, array $secrets, ?CarbonImmutable $endsAt, int $seen, User $by): ConnectAccount
    {
        $manifest = $this->manifestOf($account);
        $given = [];

        foreach ($secrets as $key => $value) {
            in_array($key, $manifest->secrets(), true) || throw NotSo::because('no_such_secret');
            $value = is_string($value) ? trim($value) : '';
            WhatWasTyped::isASecret($value) || throw NotSo::because("secret_unfit:{$key}");
            $given[$key] = $value;
        }

        $given === [] && throw NotSo::because('secret_unfit');
        $endsAt?->isPast() && throw NotSo::because('ends_in_the_past');

        return $this->kept($account, $manifest, $given, null, null, $endsAt, $seen, $by);
    }

    /** The page every provider's consent page leads back to, as it is typed at the provider. */
    public static function wayBack(): string
    {
        return Consent::wayBack();
    }

    /** Where a person goes to give the right on the provider's own page. */
    public function consentPage(ConnectAccount $account, User $by): string
    {
        $manifest = $this->manifestOf($account);
        $this->held($account->isOver() ? ['account_is_over'] : WhatWasTyped::missing($manifest, (array) $account->settings));

        try {
            return $this->entities->runOnly((int) $account->legal_entity_id, fn (): string => $this->consent->begin($account, $manifest, $by));
        } catch (Refused $refused) {
            // Only the number and the secret of the application can be missing here.
            throw $refused->detail === 'no_right' ? NotSo::because('secrets_of_the_application_first') : NotSo::of($refused);
        }
    }

    /** They came back from it. */
    public function consented(ConnectAccount $account, string $state, ?string $code, User $by): ConnectAccount
    {
        $manifest = $this->manifestOf($account);

        try {
            $got = $this->entities->runOnly((int) $account->legal_entity_id, fn (): array => $this->consent->end($account, $manifest, $by, $state, $code));
        } catch (Refused $refused) {
            throw NotSo::of($refused);
        }

        $short = $got['told']['token'] ?? null;
        $given = array_intersect_key($got['told'], array_flip($manifest->secrets()));
        $given === [] && $short === null && throw NotSo::because('consent_gave_nothing');

        return $this->kept($account, $manifest, $given, $short === null ? null : [$short, now()->addSeconds($got['lasts'] ?? 3_000)->toImmutable()], $got['scopes'], null, null, $by);
    }

    /** Nothing can be read with it from this moment. The sealed text itself is gone, not only crossed out. */
    public function takeBackSecrets(ConnectAccount $account, User $by): ConnectAccount
    {
        return $this->move($account, null, function (ConnectAccount $now) use ($by): void {
            $before = $now->state;
            $ended = $this->endSecrets($now, 'taken_back', $by);

            if ($ended === []) {
                return;
            }

            if (! in_array($now->state, [ConnectAccount::DRAFT, ...ConnectAccount::OVER], true)) {
                $this->into($now, ConnectAccount::NEEDS_AUTHORITY, 'taken_back', $by);
            }

            $this->written($now, 'secret_taken_back', $before, $by, ['secrets' => $ended]);
            $this->audit->log('enterprise.account.secret_taken_back', $now, context: ['secrets' => $ended], actor: $by);
        });
    }

    /**
     * What stands in the account, asked now. First how far the right reaches, where the provider tells: one that could
     * write there stops the account until somebody narrows it, though nothing here could use it.
     *
     * What was found belongs to the settings and the right it was asked with. Changed while the provider answered, it
     * says nothing any more.
     *
     * @return array{account: ConnectAccount, name: ?string, reach: array{told: list<string>|null, missing: list<string>, too_wide: list<string>}, found: int, elsewhere: int}
     */
    public function findSources(ConnectAccount $account, User $by): array
    {
        $manifest = $this->manifestOf($account);
        $asked = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectAccount => ConnectAccount::query()->find($account->id)) ?? throw NotSo::because('account_gone');
        $asked->isOver() && throw NotSo::because('account_is_over');
        $account = $asked;

        try {
            $told = $this->withoutARight($account, $this->look->rights($account));
            $tooWide = Rights::tooWide($manifest, $told);
            $name = $tooWide === [] ? $this->look->name($account) : null;
            $sources = $tooWide === [] ? $this->look->sources($account) : [];
            // Some say how far a right reaches only when they give it.
            $isToldNow = $told !== null;
            $told ??= $this->toldWithIt($account);
            $tooWide = Rights::tooWide($manifest, $told);
        } catch (Refused $refused) {
            throw NotSo::of($refused);
        }

        $reach = ['told' => $told, 'missing' => Rights::missing($manifest, $told), 'too_wide' => $tooWide];
        $elsewhere = 0;
        $now = $this->move($account, $asked->lock_version, function (ConnectAccount $now) use ($manifest, $told, $isToldNow, $tooWide, $sources, $by, &$elsewhere): void {
            $before = $now->state;
            $isToldNow && ConnectSecret::query()->where('connect_account_id', $now->id)->whereNull('ended_at')->update(['scopes' => json_encode($told)]);

            if ($tooWide !== []) {
                $this->into($now, ConnectAccount::NEEDS_AUTHORITY, 'right_too_wide', null);
                $this->written($now, 'right_too_wide', $before, $by, ['rights' => $tooWide]);
                $this->audit->log('enterprise.account.right_too_wide', $now, context: ['rights' => $tooWide], actor: $by);

                return;
            }

            if ($this->stopsFor($now, $manifest, $told, $before, $by)) {
                return;
            }

            $elsewhere = $this->seen($now, $sources, $manifest->tellsWhoseItIs(), $by);
            $this->written($now, 'sources_looked_for', $before, $by, ['found' => count($sources)]);
            $this->audit->log('enterprise.account.looked_into', $now, context: ['found' => count($sources)], actor: $by);
        });

        return ['account' => $now, 'name' => $name, 'reach' => $reach, 'found' => count($sources), 'elsewhere' => $elsewhere];
    }

    /** @return list<string>|null what was told with the right that is held, null where nothing was */
    private function toldWithIt(ConnectAccount $account): ?array
    {
        $all = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): array => ConnectSecret::query()->where('connect_account_id', $account->id)->whereNull('ended_at')->whereNotNull('scopes')->orderBy('id')->get()->pluck('scopes')->all());

        return $all === [] ? null : array_values(array_unique(array_merge(...$all)));
    }

    /**
     * What a provider tells of a right is shown and written down. Should one repeat the right itself, that is left out.
     *
     * @param  list<string>|null  $told
     * @return list<string>|null
     */
    private function withoutARight(ConnectAccount $account, ?array $told): ?array
    {
        $held = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): array => ConnectSecret::query()->where('connect_account_id', $account->id)->whereNull('ended_at')->pluck('sealed')->filter()->all());

        return $told === null ? null : array_values(array_filter($told, static fn (string $one): bool => ! array_any($held, static fn (string $secret): bool => stripos($one, $secret) !== false)));
    }

    /** A provider said that the right has ended. Whoever runs the account calls it; only a person gives a new one. */
    public function rightEnded(ConnectAccount $account, string $why = Refused::AUTHORITY_ENDED): ConnectAccount
    {
        return $this->move($account, null, function (ConnectAccount $now) use ($why): void {
            if (! in_array($now->state, [ConnectAccount::AUTHORISED, ConnectAccount::TESTED, ConnectAccount::ACTIVE], true)) {
                return;
            }

            $before = $now->state;
            $this->into($now, ConnectAccount::NEEDS_AUTHORITY, $why, null);
            $this->written($now, 'right_ended', $before, null, ['why' => $why]);
            $this->audit->log('enterprise.account.right_ended', $now, context: ['why' => $why]);
        });
    }

    /** Whether other settings or another right came after a line of the account. What was seen before says nothing of what it is now. */
    public function isAnotherSince(ConnectChange $line): bool
    {
        return $this->entities->runOnly((int) $line->legal_entity_id, static fn (): bool => ConnectChange::query()->where('connect_account_id', $line->connect_account_id)->where('id', '>', $line->id)->whereIn('what', ['settings_changed', 'secret_given'])->exists());
    }

    /**
     * One change of one account: its row held, the version the person saw compared, the next one written.
     *
     * @param  ?int  $seen  null where nothing was typed over an older view of it
     * @param  Closure(ConnectAccount): void  $change
     */
    public function move(ConnectAccount $account, ?int $seen, Closure $change): ConnectAccount
    {
        return $this->inside((int) $account->legal_entity_id, static function () use ($account, $seen, $change): ConnectAccount {
            $now = ConnectAccount::query()->lockForUpdate()->find($account->id) ?? throw NotSo::because('account_gone');

            if ($seen !== null && $seen !== $now->lock_version) {
                throw NotSo::because('changed_meanwhile');
            }

            $change($now);

            if (in_array($now->getOriginal('state'), ConnectAccount::OVER, true) && ! $now->isOver()) {
                throw NotSo::because('account_is_over');
            }

            if ($now->isDirty()) {
                $now->isDirty('lock_version') || $now->lock_version++;
                $now->save();
            }

            return $now;
        });
    }

    /**
     * @param  array<string, string>  $given
     * @param  array{0: string, 1: CarbonImmutable}|null  $short
     * @param  list<string>|null  $scopes
     */
    private function kept(ConnectAccount $account, Manifest $manifest, array $given, ?array $short, ?array $scopes, ?CarbonImmutable $endsAt, ?int $seen, User $by): ConnectAccount
    {
        $now = $this->move($account, $seen, function (ConnectAccount $now) use ($manifest, $given, $short, $scopes, $endsAt, $by): void {
            $now->isOver() && throw NotSo::because('account_is_over');
            $this->held(WhatWasTyped::missing($manifest, (array) $now->settings));
            $before = $now->state;
            // Another right can be that of another account at the same provider. The same one, given again, is not. But where the
            // account was stopped for how far it reaches, nobody knows that it reaches less now: it is looked into first.
            $wasStopped = $before === ConnectAccount::NEEDS_AUTHORITY && in_array($now->state_why, ['right_too_wide', 'right_beyond'], true);
            $was = ConnectSecret::query()->where('connect_account_id', $now->id)->whereNull('ended_at')->pluck('sealed', 'key');
            if ($wasStopped || array_any($given, static fn (string $value, string $key): bool => $was->get($key) !== $value)) {
                $this->holdBack($now);
                $now->proven_at = null;
            }

            // A short right was got with the old one, so it goes with it.
            $this->endSecrets($now, 'replaced', $by, [...array_keys($given), ConnectSecret::SHORT]);

            foreach ($given as $key => $value) {
                $this->keep($now, $key, $value, $scopes, $endsAt, $by);
            }

            $short === null || $this->keep($now, ConnectSecret::SHORT, $short[0], $scopes, $short[1], $by);
            $held = ConnectSecret::query()->where('connect_account_id', $now->id)->whereNull('ended_at')->pluck('key')->all();
            $isWhole = array_diff(array_column(array_filter($manifest->auth['secrets'], static fn (array $one): bool => ! ($one['optional'] ?? false)), 'key'), $held) === [];

            if ($isWhole && in_array($now->state, [ConnectAccount::DRAFT, ConnectAccount::VALIDATED, ConnectAccount::NEEDS_AUTHORITY], true)) {
                $this->into($now, ConnectAccount::AUTHORISED, null, $by);
            }

            // What failed for want of a right is not known to fail with this one. Any other failure stands until an answer says otherwise.
            if (in_array($now->failing_why, [Refused::AUTHORITY_ENDED, Refused::NOT_ALLOWED], true)) {
                [$now->failing_since, $now->failing_why] = [null, null];
            }

            $this->written($now, 'secret_given', $before, $by, ['secrets' => array_keys($given)]);
            $this->stopsFor($now, $manifest, $scopes, $now->state, $by);
            $this->audit->log('enterprise.account.secret_given', $now, context: ['secrets' => array_keys($given)], actor: $by);
            // Two people with the same page open: the second is told, though the row of the account may look the same.
            $now->lock_version++;
        });
        Gate::breakerOf($now)->recordSuccess();

        return $now;
    }

    /**
     * A right that reaches further than the one somebody agreed to is no right yet, though nothing in it could write. What
     * a provider tells for the first time is what the person has just given.
     *
     * @param  list<string>|null  $told
     */
    private function stopsFor(ConnectAccount $now, Manifest $manifest, ?array $told, string $before, User $by): bool
    {
        if ($told === null) {
            return false;
        }

        $now->rights_allowed ??= $told;
        $more = Rights::beyond($manifest, $told, $now->rights_allowed);

        if ($more === []) {
            return false;
        }

        $this->into($now, ConnectAccount::NEEDS_AUTHORITY, 'right_beyond', null);
        $this->written($now, 'right_beyond', $before, $by, ['rights' => $more]);
        $this->audit->log('enterprise.account.right_beyond', $now, context: ['rights' => $more], actor: $by);

        return true;
    }

    /** @param  list<string>|null  $scopes */
    private function keep(ConnectAccount $account, string $key, string $value, ?array $scopes, ?CarbonImmutable $endsAt, User $by): void
    {
        ConnectSecret::query()->create(['legal_entity_id' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'key' => $key, 'sealed' => $value, 'scopes' => $scopes, 'ends_at' => $endsAt, 'given_at' => now(), 'given_by' => $by->id]);
    }

    /**
     * @internal for {@see Moves}, inside {@see move()}
     *
     * @param  list<string>|null  $keys  null for all
     * @return list<string> those a person had given
     */
    public function endSecrets(ConnectAccount $account, string $why, User $by, ?array $keys = null): array
    {
        $held = ConnectSecret::query()->where('connect_account_id', $account->id)->whereNull('ended_at')->when($keys !== null, static fn ($query) => $query->whereIn('key', $keys))->get();

        foreach ($held as $one) {
            $one->update(['sealed' => null, 'ended_at' => now(), 'ended_by' => $by->id, 'ended_why' => $why]);
        }

        return array_values(array_diff($held->pluck('key')->all(), [ConnectSecret::SHORT]));
    }

    /**
     * What was found is written down and given to nobody, and what was held back is let go where it was seen again. What
     * a person gave to a company keeps its zone, its currency and whether tax is inside, because facts were read by them.
     *
     * @param  list<FoundSource>  $found
     * @param  bool  $isProof  whether the answer says whose the account is. Where it does not, one that was held back waits for a person
     * @return int how many of them already stand with other companies
     */
    private function seen(ConnectAccount $account, array $found, bool $isProof, User $by): int
    {
        $mine = $this->sourcesOf($account, static fn (Builder $all): Collection => $all->lockForUpdate()->get())->keyBy('key');
        $elsewhere = 0;

        foreach ($found as $one) {
            $told = array_filter(['currency' => $one->currency, 'is_tax_inside' => $one->isTaxInside], static fn (mixed $value): bool => $value !== null);
            $row = $mine->pull($one->key);

            if ($row === null) {
                // One that was given to somebody in this very moment is passed over by the database itself.
                $elsewhere += 1 - ConnectSource::query()->insertOrIgnore([
                    'legal_entity_id' => $account->legal_entity_id, 'held_by' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'kind' => $one->kind, 'key' => $one->key,
                    'name' => mb_substr($one->name, 0, 160), 'currency' => $one->currency, 'zone' => $one->zone ?? 'UTC', 'is_tax_inside' => $one->isTaxInside, 'state' => ConnectSource::FOUND, 'seen_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);

                continue;
            }

            $elsewhere += (int) $row->legal_entity_id === (int) $account->legal_entity_id ? 0 : 1;
            $isGiven = $row->state === ConnectSource::GIVEN;
            $other = $isGiven ? array_filter($told, static fn (mixed $value, string $field): bool => $row->{$field} !== null && $row->{$field} !== $value, ARRAY_FILTER_USE_BOTH) : [];
            $other === [] || $this->written($account, 'source_says_otherwise', $account->state, $by, ['source' => $row->id, 'told' => $other, 'kept' => $row->only(array_keys($other))]);
            // Its amounts are in the other one from now on. Read on, they would be told in the one that was.
            $why = match (true) {
                isset($other['currency']) => ConnectSource::IN_ANOTHER_CURRENCY,
                $isGiven && ! $isProof && $row->held_back_at !== null => ConnectSource::WHOSE_NOT_TOLD,
                default => null,
            };
            $row->update([
                'name' => mb_substr($one->name, 0, 160), ...array_diff_key($told, $other), ...(! $isGiven && $one->zone !== null ? ['zone' => $one->zone] : []), 'seen_at' => now(),
                'held_back_at' => $why === null ? null : ($row->held_back_at ?? now()), 'held_back_why' => $why,
            ]);
        }

        // Offered once and never given to anybody, and no longer there. One that was given stays until a person ends it, and is not read.
        $mine->each(static fn (ConnectSource $row): bool => $row->update($row->state === ConnectSource::FOUND
            ? ['state' => ConnectSource::ENDED, 'ended_at' => now(), 'ended_why' => 'not_there']
            : ['held_back_at' => $row->held_back_at ?? now(), 'held_back_why' => ConnectSource::NOT_THERE]));

        return $elsewhere;
    }

    /** With other settings or another right it is not known that a source is still the one a person gave to a company. */
    private function holdBack(ConnectAccount $account): void
    {
        $this->sourcesOf($account, static fn (Builder $all): int => $all->update(['held_back_at' => now(), 'held_back_why' => ConnectSource::NOT_SEEN_AGAIN]));
    }

    /**
     * What stands in the account now, also what was given to another company: whose account it is decides here.
     * For {@see Moves} and {@see Versions} too.
     *
     * @internal
     *
     * @template T
     *
     * @param  Closure(Builder<ConnectSource>): T  $does
     * @return T
     */
    public function sourcesOf(ConnectAccount $account, Closure $does): mixed
    {
        $legalEntityId = (int) $account->legal_entity_id;

        return $this->entities->runUnscoped(static fn (): mixed => $does(ConnectSource::query()->where('held_by', $legalEntityId)->where('connect_account_id', $account->id)->where('state', '<>', ConnectSource::ENDED)));
    }

    /** @internal for {@see Moves}, inside {@see move()} */
    public function into(ConnectAccount $account, string $state, ?string $why, ?User $by): void
    {
        $account->fill(['state' => $state, 'state_why' => $why, 'state_at' => now(), 'state_by' => $by?->id]);
    }

    /**
     * @internal for whoever changes an account inside {@see move()}
     *
     * @param  array<string, mixed>  $facts
     */
    public function written(ConnectAccount $account, string $what, ?string $before, ?User $by, array $facts = []): ConnectChange
    {
        return ConnectChange::query()->create(['legal_entity_id' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'what' => $what, 'state_before' => $before, 'state_after' => $account->state, 'facts' => (object) $facts, 'by' => $by?->id, 'at' => now()]);
    }

    /** What says that its connector is not kept up any more, or null. */
    public function retired(ConnectAccount $account): ?Manifest
    {
        return $this->manifests->retired($account);
    }

    public function manifestOf(ConnectAccount $account): Manifest
    {
        try {
            return $this->manifests->of($account);
        } catch (Refused $refused) {
            throw NotSo::of($refused);
        }
    }

    /** @param  list<string>  $problems */
    private function held(array $problems): void
    {
        $problems === [] || throw new NotSo($problems);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T
     */
    private function inside(int $company, Closure $does): mixed
    {
        return $this->entities->runOnly($company, static fn (): mixed => DB::transaction($does));
    }
}
