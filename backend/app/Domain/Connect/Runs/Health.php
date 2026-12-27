<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Way\Breakers;
use App\Domain\Connect\Way\Pace;
use App\Domain\Fabric\Contracts\Covered;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStorage;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Several;

/**
 * How an account does. That it let somebody in, or answered, is no reason to call it well: only a reading that came to
 * its end is, and one of each that was chosen. The states are those an Odoo account has, and beside them that nobody lets it read.
 *
 * Told of the sources in scope alone. That it holds others, for companies the reader does not see, is not said.
 */
final readonly class Health
{
    /** What a reading stands still for until a person does something, each with what that is. No other reading helps it. */
    private const FOR_A_PERSON = ['storage_not_approved' => 'decide_storage', 'costs_without_a_budget' => 'set_budget', 'costs_used_up' => 'set_budget', 'costs_without_a_price' => 'look_at_the_run'];

    public function __construct(private LegalEntityContext $entities, private Coverage $coverage, private Its $its, private Manifests $manifests) {}

    public function of(ConnectAccount $account): AccountState
    {
        return $this->ofAll(new Collection([$account]))[$account->id];
    }

    /**
     * Those of one company at once, for a page that tells of all of them. One that another company holds is told of too,
     * where a source of it was given to `$to`: its right is not spoken of then.
     *
     * @param  Collection<int, ConnectAccount>  $accounts
     * @param  ?Collection<int, ConnectSource>  $given  of these accounts, where whoever asks holds them already
     * @param  ?int  $to  the company it is told to, where some of them may be held by another
     * @return array<int, AccountState> by the number of the account
     */
    public function ofAll(Collection $accounts, ?Collection $given = null, ?int $to = null): array
    {
        $accounts = $accounts->keyBy('id');
        $sources = ($given ?? ConnectSource::query()->whereIn('connect_account_id', $accounts->keys())->where('state', ConnectSource::GIVEN)->get())->keyBy('id');
        $streams = ConnectStream::query()->whereIn('connect_source_id', $sources->keys())->where('is_on', true)->orderBy('id')->get()->keyBy('id');
        $halts = $this->its->halts($accounts->pluck('legal_entity_id')->merge($sources->pluck('legal_entity_id'))->map(intval(...))->unique()->values()->all());
        $covered = $this->coverage->ofAccounts($accounts, $sources, $streams, $halts);
        $ends = $this->rightsEndAt($to === null ? $accounts : $accounts->where('legal_entity_id', $to));
        $waits = $this->forAPerson($streams);
        $its = $streams->groupBy(static fn (ConnectStream $one): int => (int) $sources[$one->connect_source_id]->connect_account_id);
        $elsewhere = $this->givenElsewhere($accounts->except($sources->pluck('connect_account_id')->all()));
        $told = [];

        foreach ($accounts as $id => $account) {
            $streamsOfIt = ($its[$id] ?? new Collection)->values();
            $told[$id] = $this->told($account, $streamsOfIt, $streamsOfIt->toBase()->map(static fn (ConnectStream $one): Covered => $covered[$one->id]), $ends[$id] ?? null, $halts($account, (int) $account->legal_entity_id), isset($elsewhere[$id]), $waits[$id] ?? null);
        }

        return $told;
    }

    /**
     * @param  Collection<int, ConnectStream>  $streams
     * @param  Several<int, Covered>  $covered  in the same order
     */
    private function told(ConnectAccount $account, Collection $streams, Several $covered, ?CarbonImmutable $rightEndsAt, ?string $off, bool $isElsewhere, ?string $waitsFor): AccountState
    {
        $count = static fn (string ...$states): int => $covered->filter(static fn (Covered $one): bool => in_array($one->state, $states, true))->count();
        $broken = $covered->filter(static fn (Covered $one): bool => $one->state === Covered::PARTIAL || ($one->state === Covered::NEVER && $one->why !== null));
        // Nobody lets these be read, whatever came before: the source is held back, or its company stopped it.
        $halted = $covered->where('state', Covered::HALTED);
        // One nothing came of yet: on its way, or for so long that it is late.
        $never = $streams->filter(static fn (ConnectStream $stream, int $nth): bool => $covered[$nth]->state === Covered::NEVER && $covered[$nth]->why === null);
        $neverAndLate = $never->filter(static fn (ConnectStream $stream): bool => Rhythm::isLate($stream, null))->count();
        $breaker = Breakers::of($account);
        $aDay = $this->aDay($account);
        $evidence = [
            'asked_at' => $account->asked_at, 'answered_at' => $account->answered_at, 'whole_at' => $streams->max('whole_at'), 'failing_since' => $account->failing_since, 'resting_until' => $breaker->retryAt(),
            'streams' => $streams->count(), 'well' => $count(Covered::WHOLE), 'late' => $count(Covered::LATE) + $neverAndLate, 'broken' => $broken->count(), 'never' => $never->count(), 'with_holes' => $count(Covered::HOLES), 'halted' => $halted->count(), 'is_elsewhere' => $isElsewhere,
            'kept_aside' => (int) $covered->sum('keptAside'), 'asked_today' => $aDay === null ? null : Pace::usedToday((int) $account->id), 'a_day' => $aDay, 'right_ends_at' => $rightEndsAt,
        ];
        [$state, $why, $next] = $this->concluded($account, $off, $evidence, $broken->first()?->why, $halted->first()?->why, $isElsewhere, $waitsFor);

        // One that only waits for its first reading waits for nobody, but its right does. So does that of one that is read for others.
        if ($state === AccountState::UNKNOWN && ($next === 'wait' || $why === 'not_here') && self::endsSoon($evidence)) {
            [$why, $next] = ['right_ends_soon', 'renew_the_right'];
        }

        return new AccountState($state, $why, $next, $evidence, array_values($covered->all()), $off !== null ? ! $this->its->isStoppedForAll($account) : in_array($next, AccountState::OF_THE_ACCOUNT, true));
    }

    /**
     * What stands in the way before what is missing, and that before what is only late.
     *
     * @param  array<string, mixed>  $its
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    private function concluded(ConnectAccount $account, ?string $off, array $its, ?string $why, ?string $halted, bool $isElsewhere, ?string $waitsFor): array
    {
        $goesOn = static fn (string $code): string => match ($code) {
            'off' => 'turn_on',
            'source_held_back' => 'look_into_the_account',
            default => 'let_go_on',
        };

        return match (true) {
            $off !== null => [AccountState::HALTED, $off, $goesOn($off)],
            $account->state === ConnectAccount::NEEDS_AUTHORITY => [AccountState::FAILING, 'state_needs_authority', 'renew_the_right'],
            in_array($account->state, [ConnectAccount::PAUSED, ConnectAccount::DISCONNECTED, ConnectAccount::RETIRED], true) => [AccountState::HALTED, 'state_'.$account->state, $account->state === ConnectAccount::PAUSED ? 'resume' : null],
            $account->state !== ConnectAccount::ACTIVE => [AccountState::UNKNOWN, 'state_'.$account->state, 'finish_connecting'],
            $its['failing_since'] !== null => [AccountState::FAILING, (string) $account->failing_why, match ($account->failing_why) {
                Refused::AUTHORITY_ENDED => 'renew_the_right',
                Refused::NOT_ALLOWED => 'widen_the_right',
                Refused::BAD_QUESTION, Refused::ERROR_INSIDE, Refused::NOT_AN_ANSWER => 'look_at_the_run',
                default => 'wait',
            }],
            $isElsewhere => [AccountState::UNKNOWN, 'not_here', null],
            $its['streams'] === 0 => [AccountState::UNKNOWN, 'nothing_chosen', 'choose_what_is_read'],
            // Nothing of what was chosen may be read, or a part of it may not: what was read before is no reason to call it well.
            $halted !== null && $its['halted'] === $its['streams'] => [AccountState::HALTED, $halted, $goesOn($halted)],
            $waitsFor !== null => [AccountState::DEGRADED, $waitsFor, self::FOR_A_PERSON[$waitsFor]],
            $halted !== null => [$its['whole_at'] === null ? AccountState::UNKNOWN : AccountState::DEGRADED, $halted, $goesOn($halted)],
            $its['broken'] > 0 => [AccountState::DEGRADED, $why ?? 'partial', 'look_at_the_run'],
            $its['whole_at'] === null => [AccountState::UNKNOWN, 'never', 'wait'],
            $its['late'] > 0 => [AccountState::DEGRADED, 'late', 'read_now'],
            $its['with_holes'] > 0 => [AccountState::DEGRADED, 'holes', 'read_the_days'],
            $its['never'] > 0 => [AccountState::UNKNOWN, 'never', 'wait'],
            $its['kept_aside'] > 0 => [AccountState::DEGRADED, 'kept_aside', 'look_at_what_was_refused'],
            self::endsSoon($its) => [AccountState::HEALTHY, 'right_ends_soon', 'renew_the_right'],
            default => [AccountState::HEALTHY, null, null],
        };
    }

    /**
     * Why a reading of an account waits for a person. Once somebody has said yes to a storage it waits for the clock alone.
     *
     * @param  Collection<int, ConnectStream>  $streams
     * @return array<int, string> by the number of the account
     */
    private function forAPerson(Collection $streams): array
    {
        // As in {@see Due}, which lets it go on by this.
        $yes = ConnectStorage::query()->whereColumn('connect_storages.connect_account_id', 'connect_runs.connect_account_id')->where('connect_storages.state', ConnectStorage::APPROVED)->whereColumn('connect_storages.decided_at', '>=', 'connect_runs.updated_at');

        return ConnectRun::query()->whereIn('connect_stream_id', $streams->modelKeys())->where('state', ConnectRun::STOPPED)->whereIn('why', array_keys(self::FOR_A_PERSON))
            ->where(static fn (Builder $either): Builder => $either->where('why', '<>', 'storage_not_approved')->orWhereNotExists($yes))
            ->orderByDesc('id')->toBase()->pluck('why', 'connect_account_id')->all();
    }

    /**
     * Those whose sources were all given to other companies. That is all that is said of it here, and not to whom.
     *
     * @param  Collection<int, ConnectAccount>  $accounts  that hold no source of the company that is told
     * @return array<int, int> by their number
     */
    private function givenElsewhere(Collection $accounts): array
    {
        return $accounts->isEmpty() ? [] : $this->entities->runUnscoped(static fn (): array => ConnectSource::query()->whereIn('connect_account_id', $accounts->modelKeys())->where('state', ConnectSource::GIVEN)
            ->distinct()->pluck('connect_account_id', 'connect_account_id')->all());
    }

    /** @param  array<string, mixed>  $its */
    private static function endsSoon(array $its): bool
    {
        return $its['right_ends_at']?->lessThan(now()->addDays(7)) === true;
    }

    private function aDay(ConnectAccount $account): ?int
    {
        try {
            $aDay = $account->origin === ConnectAccount::FILE ? null : $this->manifests->of($account)->limits['a_day'] ?? null;
        } catch (Refused) {
            $aDay = null;
        }

        return $aDay === null ? null : (int) $aDay;
    }

    /**
     * A short right that is exchanged by itself is no end anybody has to know of.
     *
     * @param  Collection<int, ConnectAccount>  $accounts
     * @return array<int, CarbonImmutable>
     */
    private function rightsEndAt(Collection $accounts): array
    {
        $ends = [];

        foreach ($accounts->groupBy('legal_entity_id') as $company => $its) {
            $ends += $this->entities->runOnly((int) $company, static fn (): array => ConnectSecret::query()->whereIn('connect_account_id', $its->modelKeys())->whereNull('ended_at')->whereNotNull('ends_at')->where('key', '<>', 'short')
                ->groupBy('connect_account_id')->selectRaw('connect_account_id, min(ends_at) as ends')->toBase()->pluck('ends', 'connect_account_id')->all());
        }

        return array_map(static fn (string $one): CarbonImmutable => CarbonImmutable::parse($one), $ends);
    }
}
