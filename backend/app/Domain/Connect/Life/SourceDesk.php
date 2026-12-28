<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whose a store, an ad account or a bank account is. Only a person says it, and for a company they may say it for.
 *
 * Once facts were read from a row its company never changes: given to another one, the row ends and a new one begins,
 * and what was read before stays with whom it was read for. Given to a company that had it before, it is
 * the row it was read into then, also where it was read through an account that is over now: the same store told twice
 * would be the same money counted twice. Given to the company
 * it stands with, it is only said again that it is still the same: where a provider does not tell whose an account is,
 * that is what a new right waits for.
 */
final readonly class SourceDesk
{
    public function __construct(private AuditLogger $audit, private LegalEntityContext $entities, private Manifests $manifests) {}

    /**
     * @param  string  $zone  in which its days are counted. A person confirms it, because a figure of a day hangs on it
     * @param  ?string  $currency  where the provider does not tell
     * @param  ?int  $brand  of that company, where the whole of it is one brand's
     * @param  bool  $isAnother  whether the person saw what looks like the same one and says that it is not
     * @param  ?int  $goesOnFrom  the one that was read before and is this very one, by the word of that person
     */
    public function give(ConnectSource $source, LegalEntity $to, string $zone, ?string $currency, User $by, ?int $brand = null, bool $isAnother = false, ?int $goesOnFrom = null): ConnectSource
    {
        in_array($zone, timezone_identifiers_list(), true) || throw NotSo::because('zone_missing');
        $currency === null || preg_match('/^[A-Z]{3}$/D', $currency) === 1 || throw NotSo::because('setting_unfit:currency');

        if (! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_ASSIGN_SOURCES, (int) $to->id)) {
            throw NotSo::because('company_out_of_reach');
        }

        $given = DB::transaction(function () use ($source, $to, $zone, $currency, $by, $brand, $isAnother, $goesOnFrom): ConnectSource {
            $now = $this->held($source);
            $isGiven = $now->state === ConnectSource::GIVEN;
            $isSaidAgain = $now->held_back_why === ConnectSource::WHOSE_NOT_TOLD;

            if ($isSaidAgain) {
                $now->update(['held_back_at' => null, 'held_back_why' => null]);
            }

            if ($isGiven && (int) $now->legal_entity_id === (int) $to->id) {
                $isSaidAgain || throw NotSo::because('same_company');
                $this->written($now, 'source_given', $by, ['source' => $now->id, 'again' => true]);
                $this->told('enterprise.source.given', $now, [(int) $to->id, (int) $now->held_by], $by);

                return $now;
            }

            $before = $this->isReadOnce($now, $to, $now->currency ?? $currency, $isAnother, $goesOnFrom);
            $given = ['zone' => $zone, 'currency' => $now->currency ?? $currency, 'state' => ConnectSource::GIVEN, 'given_at' => now(), 'given_by' => $by->id, 'strategy_brand_id' => $brand];

            if ($isGiven) {
                $this->end($now, 'given_elsewhere', $by);
            }

            // A row nothing was ever read from may simply be told whose it is.
            $row = match (true) {
                $before !== null => $this->again($before, $now, $given, $by),
                $isGiven => $this->entities->runOnly((int) $to->id, static fn (): ConnectSource => ConnectSource::query()->create([...self::same($now), ...$given, 'legal_entity_id' => $to->id])),
                default => tap($now, static fn (ConnectSource $one): bool => $one->update([...$given, 'legal_entity_id' => $to->id])),
            };

            $this->written($row, 'source_given', $by, ['source' => $row->id, 'before' => (int) $row->id === (int) $now->id ? null : $now->id]);
            $this->told('enterprise.source.given', $row, [(int) $to->id, (int) $source->legal_entity_id, (int) $now->held_by], $by);

            return $row;
        });
        // An account that waited for just this waits no more. Said once the source is let go: whoever changes an account holds it first and its sources after it.
        $this->entities->runOnly((int) $given->held_by, static fn (): int => ConnectAccount::query()->whereKey($given->connect_account_id)->where('state_why', 'needs_a_source')->update(['state_why' => null]));

        return $given;
    }

    /**
     * One thing is read through one account. Through a second one each of its orders would be there twice, and nothing
     * takes two sources for one by their keys. Where the key of the provider names one thing whoever asks, a second one is
     * not given; where it does not, one that is called the same and counts in the same currency is shown first.
     *
     * @return ?ConnectSource the row it had when this company had it last, with everything that was read from it
     */
    private function isReadOnce(ConnectSource $source, LegalEntity $to, ?string $currency, bool $isAnother, ?int $goesOnFrom): ?ConnectSource
    {
        $account = $this->entities->runOnly((int) $source->held_by, static fn (): ConnectAccount => ConnectAccount::query()->findOrFail($source->connect_account_id));

        try {
            $isOneEverywhere = $account->origin === ConnectAccount::FILE ? false : $this->manifests->of($account)->isOneEverywhere() ?? false;
        } catch (Refused) {
            $isOneEverywhere = false;
        }

        // Two people who give it at the same moment take turns, and the second finds what the first gave.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["connect:sources:{$account->provider}:{$source->kind}"]);
        $others = $this->entities->runUnscoped(static fn () => ConnectSource::query()->join('connect_accounts as a', 'a.id', '=', 'connect_sources.connect_account_id')
            ->where('connect_sources.state', ConnectSource::GIVEN)->where('connect_sources.kind', $source->kind)->where('connect_sources.connect_account_id', '<>', $account->id)->where('a.provider', $account->provider)
            ->orderBy('connect_sources.id')->get(['connect_sources.id', 'connect_sources.key', 'connect_sources.name', 'connect_sources.currency']));
        $same = $isOneEverywhere ? $others->where('key', $source->key) : collect();
        $same->isEmpty() || throw new NotSo(['read_already'], $same->pluck('id')->map(intval(...))->values()->all());
        $isAlike = static fn (ConnectSource $one): bool => mb_strtolower(trim($one->name)) === mb_strtolower(trim($source->name)) && ($one->currency === $currency || $one->currency === null || $currency === null);
        $alike = $isOneEverywhere || $isAnother ? collect() : $others->filter($isAlike);
        $alike->isEmpty() || throw new NotSo(['looks_like_one'], $alike->pluck('id')->map(intval(...))->values()->all());

        $before = $this->before($source, $to, $account);
        $its = $before->firstWhere(static fn (ConnectSource $one): bool => (int) $one->connect_account_id === (int) $account->id && $one->key === $source->key)
            ?? ($isOneEverywhere ? $before->firstWhere('key', $source->key) : null);

        if ($its !== null || $isAnother || $isOneEverywhere) {
            return $its;
        }

        // Whether it is the one that was read through an account that is over, only a person knows.
        $was = $before->filter(static fn (ConnectSource $one): bool => (int) $one->connect_account_id !== (int) $account->id && ($one->key === $source->key || $isAlike($one)));

        return $was->isEmpty() ? null : $was->firstWhere('id', $goesOnFrom) ?? throw new NotSo(['was_read_before'], $was->pluck('id')->map(intval(...))->values()->all());
    }

    /**
     * What this company had of the provider and has no more, the last first: of the same account all of it, and of another
     * one whatever was ever read.
     *
     * @return Collection<int, ConnectSource>
     */
    private function before(ConnectSource $now, LegalEntity $to, ConnectAccount $account): Collection
    {
        return $this->entities->runOnly((int) $to->id, static fn (): Collection => ConnectSource::query()->whereIn('connect_account_id', static fn (QueryBuilder $its): QueryBuilder => $its->select('id')->from('connect_accounts')->where('provider', $account->provider)->where('origin', $account->origin))->where('kind', $now->kind)->where('state', ConnectSource::ENDED)->whereNotNull('given_at')
            ->where(static fn (Builder $either): Builder => $either->where('connect_account_id', $now->connect_account_id)
                ->orWhereExists(static fn (QueryBuilder $read): QueryBuilder => $read->from('connect_streams')->whereColumn('connect_streams.connect_source_id', 'connect_sources.id')->whereColumn('connect_streams.legal_entity_id', 'connect_sources.legal_entity_id')))
            ->orderByDesc('id')->lockForUpdate()->get());
    }

    /**
     * It goes on where it ended, through the account it is read by now. Where its days, its currency or its tax are told in another way now, everything is read
     * once more and what stands is put right by it: a person chooses again what is read.
     *
     * @param  array<string, mixed>  $given
     */
    private function again(ConnectSource $before, ConnectSource $now, array $given, User $by): ConnectSource
    {
        $now->state === ConnectSource::ENDED || $this->end($now, 'given_again', $by);

        return $this->entities->runOnly((int) $before->legal_entity_id, static function () use ($before, $now, $given): ConnectSource {
            $before->update([...self::same($now), ...$given, 'held_before' => [...$before->held_before, [$before->given_at?->toIso8601String(), $before->ended_at?->toIso8601String()]], 'currency' => $given['currency'] ?? $before->currency, 'is_tax_inside' => $now->is_tax_inside ?? $before->is_tax_inside, 'ended_at' => null, 'ended_by' => null, 'ended_why' => null,
                // The word it waited for is said by giving it.
                ...($before->held_back_why === ConnectSource::WHOSE_NOT_TOLD ? ['held_back_at' => null, 'held_back_why' => null] : [])]);

            if ($before->wasChanged(['zone', 'currency', 'is_tax_inside'])) {
                ConnectStream::query()->where('connect_source_id', $before->id)->update(['is_on' => false, 'next_at' => null, 'mark_at' => null, 'cursor' => null, 'covers' => '[]', 'whole_at' => null]);
            }

            return $before;
        });
    }

    /** Nothing more is read from it. It stands with whoever holds the account again, to be given anew. */
    public function takeBack(ConnectSource $source, User $by): ConnectSource
    {
        return DB::transaction(function () use ($source, $by): ConnectSource {
            $now = $this->held($source);
            $now->state === ConnectSource::GIVEN || throw NotSo::because('source_is_over');
            $this->end($now, 'given_back', $by);
            $this->entities->runOnly((int) $now->held_by, static fn (): ConnectSource => ConnectSource::query()->create([...self::same($now), 'legal_entity_id' => $now->held_by, 'state' => ConnectSource::FOUND]));
            $this->written($now, 'source_given_back', $by, ['source' => $now->id]);
            $this->told('enterprise.source.given_back', $now, [(int) $now->legal_entity_id, (int) $now->held_by], $by);

            return $now;
        });
    }

    private function held(ConnectSource $source): ConnectSource
    {
        $now = $this->entities->runOnly((int) $source->legal_entity_id, static fn (): ?ConnectSource => ConnectSource::query()->lockForUpdate()->find($source->id));

        return $now === null || $now->state === ConnectSource::ENDED ? throw NotSo::because('source_is_over') : $now;
    }

    private function end(ConnectSource $source, string $why, User $by): void
    {
        $source->update(['state' => ConnectSource::ENDED, 'ended_at' => now(), 'ended_by' => $by->id, 'ended_why' => $why]);
    }

    /** @return array<string, mixed> what is the same of it wherever it stands. The brand is one of the company and does not go along. */
    private static function same(ConnectSource $source): array
    {
        return $source->only(['connect_account_id', 'held_by', 'kind', 'key', 'name', 'currency', 'zone', 'is_tax_inside', 'seen_at', 'held_back_at', 'held_back_why']);
    }

    /**
     * On the trail of each company it touches: whose it is now, whose it was, and who holds the account. None of the
     * lines says which the others are.
     *
     * @param  list<int>  $companies
     */
    private function told(string $what, ConnectSource $source, array $companies, User $by): void
    {
        foreach (array_unique($companies) as $company) {
            $this->audit->log($what, $company === (int) $source->legal_entity_id ? $source : null, context: ['legal_entity_id' => $company, 'provider_key' => $source->key], actor: $by);
        }
    }

    /** @param  array<string, mixed>  $facts */
    private function written(ConnectSource $source, string $what, User $by, array $facts): void
    {
        // The line stands with the account, so its company is the one that holds it, and it names no other one.
        $this->entities->runOnly((int) $source->held_by, static function () use ($source, $what, $by, $facts): void {
            $state = (string) ConnectAccount::query()->whereKey($source->connect_account_id)->value('state');
            ConnectChange::query()->create(['legal_entity_id' => $source->held_by, 'connect_account_id' => $source->connect_account_id, 'what' => $what, 'state_before' => $state, 'state_after' => $state, 'facts' => array_filter($facts), 'by' => $by->id, 'at' => now()]);
        });
    }
}
