<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Build\Difference;
use App\Domain\Connect\Build\NotBuilt;
use App\Domain\Connect\Build\WouldChange;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Runs\Ending;
use App\Domain\Connect\Runs\EndOfARight;
use App\Domain\Connect\Runs\RunDesk;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectRun;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * By which version of its connector an account is read. A newer one is never taken by itself: its contract is held, what
 * it says otherwise and what of the facts it would read otherwise is shown, a page comes by it, and a person says so. The
 * one before stays, and one step leads back to it. What was read by the old one stands until somebody asks for it to be
 * read again, which is a replay of {@see RunDesk} and makes nothing twice.
 */
final readonly class Versions
{
    /** What of a dataset is a place in a list of its provider, and means nothing once it is asked otherwise. */
    private const HOW_IT_IS_ASKED = ['ask' => 1, 'pages' => 1, 'by' => 1, 'days' => 1, 'parts' => 1, 'report' => 1, 'made' => 1];

    public function __construct(
        private AccountDesk $desk,
        private Proof $proof,
        private Manifests $manifests,
        private WouldChange $would,
        private LegalEntityContext $entities,
        private Ending $ending,
        private EndOfARight $rights,
        private AuditLogger $audit,
    ) {}

    /** The version a new account would get, where it is another than this one's. */
    public function newer(ConnectAccount $account): ?Manifest
    {
        $newest = $account->origin === ConnectAccount::FILE ? null : $this->manifests->newest($account->origin, $account->provider, (int) $account->legal_entity_id);

        return $newest === null || $newest->version === $account->manifest_version ? null : $newest;
    }

    /**
     * What going over to it means. The digest stands for all of it: whoever says yes says it to this.
     *
     * @param  Closure(int): bool  $mayBeSeen  whether whoever asks may see what is read for a company
     * @return array{version: int, before: ?int, contract: array<string, mixed>, differs: list<array<string, mixed>>, in_short: array<string, int>, missing: list<string>, rights_more: list<string>, asked_otherwise: list<string>, gone: list<string>, would_change: list<array<string, mixed>>, has_others: bool, may_move: bool, digest: string}
     */
    public function look(ConnectAccount $account, int $version, Closure $mayBeSeen): array
    {
        [$now, $next] = [$this->desk->manifestOf($account), $this->find($account, $version)];
        $company = LegalEntity::query()->findOrFail($account->legal_entity_id);
        $contract = $this->proof->contract($company, $account->origin, $next);
        $differs = Difference::of($now->told, $next->told);
        [$changes, $hasOthers] = [[], false];

        foreach ($this->given($account) as $source) {
            if (! $mayBeSeen((int) $source->legal_entity_id)) {
                $hasOthers = true;

                continue;
            }

            foreach ($this->streamsOf($source) as $stream) {
                if (! isset($next->datasets[$stream->dataset])) {
                    continue;
                }

                try {
                    $of = LegalEntity::query()->findOrFail($source->legal_entity_id);
                    $changes[] = ['source' => (int) $source->id, 'dataset' => $stream->dataset] + $this->would->of($of, $source, $stream->dataset, $next->told);
                } catch (NotBuilt) {
                    $changes[] = ['source' => (int) $source->id, 'dataset' => $stream->dataset, 'not_known' => true];
                }
            }
        }

        $missing = [...WhatWasTyped::missing($next, (array) $account->settings), ...array_map(static fn (string $key): string => "secret_missing:{$key}", array_values(array_diff(self::needed($next), self::needed($now))))];
        $told = [
            'version' => $next->version, 'before' => $account->manifest_version, 'contract' => $contract, 'differs' => $differs, 'in_short' => Difference::inShort($differs), 'missing' => $missing,
            'rights_more' => array_values(array_diff($next->auth['reads'], $now->auth['reads'])), 'asked_otherwise' => self::askedOtherwise($now, $next), 'gone' => array_values(array_diff(array_keys($now->datasets), array_keys($next->datasets))),
            'would_change' => $changes, 'has_others' => $hasOthers, 'may_move' => $contract['state'] === 'passed' && $missing === [],
        ];

        return $told + ['digest' => hash('sha256', (string) json_encode([$now->digest(), $next->digest(), $missing, $changes], JSON_THROW_ON_ERROR))];
    }

    /**
     * It is read by that version from now on. A page has to come by it first, where the account has a right that holds.
     *
     * @param  string  $digest  of what was shown
     * @param  Closure(int): bool  $mayBeSeen
     */
    public function moveTo(ConnectAccount $account, int $version, #[\SensitiveParameter] string $digest, Closure $mayBeSeen, int $seen, User $by): ConnectAccount
    {
        $account = $this->fresh($account);
        $account->isOver() && throw NotSo::because('account_is_over');
        $seen === $account->lock_version || throw NotSo::because('changed_meanwhile');
        $told = $this->look($account, $version, $mayBeSeen);
        $told['contract']['state'] === 'passed' || throw NotSo::because('version_not_proven');
        $told['missing'] === [] || throw new NotSo($told['missing']);
        hash_equals($told['digest'], $digest) || throw NotSo::because('look_again');
        $next = $this->find($account, $version);
        $isAsked = in_array($account->state, [ConnectAccount::AUTHORISED, ConnectAccount::TESTED, ConnectAccount::ACTIVE], true) && $this->given($account)->contains(static fn (ConnectSource $one): bool => $one->held_back_at === null);

        if ($isAsked) {
            try {
                $page = $this->proof->onePage($account, null, null, $next);
            } catch (Refused $refused) {
                throw NotSo::of($this->rights->heard($account, $refused));
            }

            $page['taken'] > 0 || $page['refused_all'] === 0 || throw NotSo::because('nothing_fits');
        }

        return $this->changed($account, $next, $seen, 'version_moved', $isAsked ? now()->toImmutable() : null, $by, ['in_short' => $told['in_short'], 'proven_before' => $account->proven_at?->toIso8601String()]);
    }

    /**
     * One step back, to the version it was read by before. Where a page came by that one, with these settings and this
     * right, nothing has to be shown again; otherwise somebody tries it first.
     */
    public function back(ConnectAccount $account, int $seen, User $by): ConnectAccount
    {
        $account = $this->fresh($account);
        $account->isOver() && throw NotSo::because('account_is_over');
        $account->version_before !== null || throw NotSo::because('no_version_before');

        $before = $this->find($account, $account->version_before);
        $missing = $this->missing($account, $before);
        $missing === [] || throw new NotSo($missing);

        return $this->changed($account, $before, $seen, 'version_back', $this->provenBefore($account), $by);
    }

    /** When a page came by the version before, as far as that still says anything of the account. */
    private function provenBefore(ConnectAccount $account): ?CarbonImmutable
    {
        $moved = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectChange => ConnectChange::query()->where('connect_account_id', $account->id)->where('what', 'version_moved')->orderByDesc('id')->first());
        $at = $moved?->facts['proven_before'] ?? null;

        return $moved === null || $at === null || $this->desk->isAnotherSince($moved) ? null : CarbonImmutable::parse($at);
    }

    /** @return list<string> what that version reads with and the account does not have */
    private function missing(ConnectAccount $account, Manifest $of): array
    {
        $held = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): array => ConnectSecret::query()->where('connect_account_id', $account->id)->whereNull('ended_at')->pluck('key')->all());
        // One that waits for its right as a whole gets all of it at once, by the version it runs on then.
        $needed = $held === [] ? [] : array_diff(self::needed($of), $held);

        return [...WhatWasTyped::missing($of, (array) $account->settings), ...array_map(static fn (string $key): string => "secret_missing:{$key}", array_values($needed))];
    }

    /** @param  array<string, mixed>  $facts */
    private function changed(ConnectAccount $account, Manifest $next, int $seen, string $what, ?CarbonImmutable $provenAt, User $by, array $facts = []): ConnectAccount
    {
        $now = $this->desk->manifestOf($account);

        return $this->desk->move($account, $seen, function (ConnectAccount $its) use ($now, $next, $what, $provenAt, $by, $facts): void {
            $before = $its->state;
            $was = $its->manifest_version;
            $its->fill(['manifest_version' => $next->version, 'version_before' => $what === 'version_back' ? null : $was, 'proven_at' => $provenAt]);

            // Switched on, and nothing shows that this version reads: somebody tries it first.
            if ($provenAt === null && in_array($its->state, [ConnectAccount::TESTED, ConnectAccount::ACTIVE], true)) {
                $this->desk->into($its, ConnectAccount::AUTHORISED, 'test_first', $by);
            }

            $this->beginAnew($its, $now, $next);
            $this->desk->written($its, $what, $before, $by, ['from' => $was, 'to' => $next->version] + $facts);
            $this->audit->log("enterprise.account.{$what}", $its, context: ['from' => $was, 'to' => $next->version], actor: $by);
        });
    }

    /** A reading under way began with other questions. It ends with what it has whole, and what is missing is read by the version that holds now. */
    private function beginAnew(ConnectAccount $account, Manifest $now, Manifest $next): void
    {
        $otherwise = self::askedOtherwise($now, $next);

        foreach ($this->given($account) as $source) {
            $this->entities->runOnly((int) $source->legal_entity_id, function () use ($source, $next, $otherwise): void {
                foreach (ConnectRun::query()->where('connect_source_id', $source->id)->whereIn('state', ConnectRun::LIVE)->orderBy('id')->get() as $run) {
                    $this->ending->over($run, 'version_changed');
                }

                foreach (ConnectStream::query()->where('connect_source_id', $source->id)->orderBy('id')->get() as $stream) {
                    $isThere = isset($next->datasets[$stream->dataset]);
                    $stream->update([
                        ...(in_array($stream->dataset, $otherwise, true) || ! $isThere ? ['cursor' => null] : []),
                        ...($isThere ? ($stream->is_on ? ['next_at' => now()] : []) : ['is_on' => false, 'next_at' => null]),
                    ]);
                }
            });
        }
    }

    private function find(ConnectAccount $account, int $version): Manifest
    {
        $version !== $account->manifest_version || throw NotSo::because('version_is_this_one');

        try {
            return $this->manifests->of((clone $account)->fill(['manifest_version' => $version]));
        } catch (Refused $refused) {
            throw NotSo::of($refused);
        }
    }

    /** @return list<string> datasets of both whose questions are others now */
    private static function askedOtherwise(Manifest $now, Manifest $next): array
    {
        $how = static fn (Manifest $of, string $dataset): array => array_intersect_key($of->told['datasets'][$dataset], self::HOW_IT_IS_ASKED);

        return array_values(array_filter(array_keys(array_intersect_key($now->datasets, $next->datasets)), static fn (string $one): bool => $how($now, $one) != $how($next, $one)));
    }

    /** @return list<string> */
    private static function needed(Manifest $manifest): array
    {
        return array_column(array_filter($manifest->auth['secrets'] ?? [], static fn (array $one): bool => ! ($one['optional'] ?? false)), 'key');
    }

    /** @return Collection<int, ConnectSource> */
    private function given(ConnectAccount $account): Collection
    {
        return $this->desk->sourcesOf($account, static fn (Builder $all): Collection => $all->where('state', ConnectSource::GIVEN)->orderBy('id')->get());
    }

    /** @return Collection<int, ConnectStream> */
    private function streamsOf(ConnectSource $source): Collection
    {
        return $this->entities->runOnly((int) $source->legal_entity_id, static fn (): Collection => ConnectStream::query()->where('connect_source_id', $source->id)->orderBy('id')->get());
    }

    private function fresh(ConnectAccount $account): ConnectAccount
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectAccount => ConnectAccount::query()->find($account->id)) ?? throw NotSo::because('account_gone');
    }
}
