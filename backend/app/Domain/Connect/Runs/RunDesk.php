<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Made;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Connect\Reading\Making;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taking;
use App\Jobs\Enterprise\ReadASource;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Where a reading is asked for, halted and let go on.
 *
 * What is new and what is past are read beside each other, so ten years of history do not hold up this morning. Of each
 * there is one at a time for a stream: asked for twice it is the same one, and the database holds it to that.
 */
final readonly class RunDesk
{
    /** Halted by a person: only a person lets it go on. */
    public const BY_A_PERSON = 'by_a_person';

    /** What broke a reading off and has nothing to do with the place it was at. */
    private const MAY_PASS = [Refused::TOO_FAST, Refused::THEIR_FAULT, 'the_worker_stopped', 'turned_off', 'replaced'];

    public function __construct(private LegalEntityContext $entities, private Its $its, private AuditLogger $audit, private Ending $ending) {}

    /**
     * @param  ?Span  $days  for `backfill`, `reconcile` and `replay`; both ends in it, in the days of the source
     * @param  ?User  $by  nobody is the clock
     * @param  bool  $isBelieved  somebody looked, and as much as is missing really is gone
     *
     * @throws RunRefused
     */
    public function ask(ConnectStream $stream, string $mode, ?Span $days = null, ?User $by = null, bool $isBelieved = false): ConnectRun
    {
        return $this->begin($stream, $mode, $days, $by, $isBelieved, null);
    }

    /**
     * Rows that were turned down, asked for again by their numbers.
     *
     * @param  non-empty-list<string>  $keys
     *
     * @throws RunRefused
     */
    public function askForThese(ConnectStream $stream, array $keys, User $by): ConnectRun
    {
        return $this->begin($stream, Taking::REPLAY, null, $by, false, $keys);
    }

    /** @param  ?non-empty-list<string>  $keys */
    private function begin(ConnectStream $stream, string $mode, ?Span $days, ?User $by, bool $isBelieved, ?array $keys): ConnectRun
    {
        return $this->entities->runOnly((int) $stream->legal_entity_id, function () use ($stream, $mode, $days, $by, $isBelieved, $keys): ConnectRun {
            $source = ConnectSource::query()->findOrFail($stream->connect_source_id);
            $account = $this->its->account($source);
            $this->mayBe($source, $account, $stream, $mode, $days, $keys);

            $run = DB::transaction(function () use ($stream, $source, $account, $mode, $days, $by, $isBelieved, $keys): ConnectRun {
                $now = ConnectStream::query()->lockForUpdate()->findOrFail($stream->id);
                $lane = $mode === Taking::INCREMENTAL ? ConnectRun::NEWS : ConnectRun::PAST;
                $live = ConnectRun::query()->where('connect_stream_id', $now->id)->where('lane', $lane)->whereIn('state', ConnectRun::LIVE)->lockForUpdate()->first();

                if ($live !== null) {
                    $isSame = $live->mode === $mode && $live->from_day?->toDateString() === $days?->from->toDateString() && $live->to_day?->toDateString() === $days?->to->toDateString()
                        && ($keys === null) === ! isset($live->cursor['keys']) && $this->takesUp($live, $now, $keys, $isBelieved, $by);

                    if ($live->state !== ConnectRun::STOPPED) {
                        return $isSame || $by === null ? $live : throw new RunRefused('another_one_reads');
                    }

                    if ($isSame && ($by !== null || $live->why !== self::BY_A_PERSON)) {
                        return $this->again($live);
                    }

                    // The clock takes nothing out of the hands of whoever halted it, and no place from what is past.
                    if ($by === null && ($lane === ConnectRun::PAST || $live->why === self::BY_A_PERSON)) {
                        return $live;
                    }

                    // Somebody wants something else now. What came of it stays, and what it lacked is told.
                    $this->ending->over($live, 'replaced');
                    $now->refresh();
                }

                $run = ConnectRun::query()->create([
                    'legal_entity_id' => (int) $now->legal_entity_id, 'connect_source_id' => (int) $source->id, 'connect_stream_id' => (int) $now->id, 'connect_account_id' => (int) $account->id,
                    'lane' => $lane, 'mode' => $mode, 'from_day' => $days?->from->toDateString(), 'to_day' => $days?->to->toDateString(),
                    'since_at' => $lane === ConnectRun::NEWS ? $now->mark_at : null, 'cursor_before' => $lane === ConnectRun::NEWS ? $now->cursor : null, 'cursor' => $keys === null ? null : ['keys' => $keys],
                    'asked_by' => $by?->id, 'is_believed' => $isBelieved && $by !== null, 'due_at' => now(),
                ]);

                if ($by !== null) {
                    $this->audit->log('enterprise.runs.asked', $run, context: self::facts($run, $now->dataset) + ['is_believed' => $run->is_believed], actor: $by);
                }

                return $run;
            });

            // One that stands in the line already keeps its turn in it.
            if ($run->wasRecentlyCreated || $run->wasChanged('state')) {
                ReadASource::next($run);
            }

            return $run;
        });
    }

    /**
     * What is asked for beyond the reading that is live already, put to it while nobody carries it: further rows, or that
     * somebody looked and believes what is missing. Where it is locked and its stream too.
     *
     * @param  ?non-empty-list<string>  $keys
     * @return bool whether everything that is asked for comes of it
     */
    private function takesUp(ConnectRun $live, ConnectStream $stream, ?array $keys, bool $isBelieved, ?User $by): bool
    {
        $more = $keys === null ? [] : array_values(array_diff($keys, array_map(strval(...), (array) $live->cursor['keys'])));
        $isMoreBelieved = $isBelieved && $by !== null && ! $live->is_believed;

        if ($more === [] && ! $isMoreBelieved) {
            return true;
        }

        // While it is carried its place is about to be written by whoever carries it.
        if ($live->state === ConnectRun::RUNNING || $live->read_at !== null) {
            return false;
        }

        $live->update($more === [] ? ['is_believed' => true] : ['cursor' => ['keys' => [...$live->cursor['keys'], ...$more]]]);
        $this->audit->log('enterprise.runs.asked', $live, context: self::facts($live, $stream->dataset) + ['is_believed' => $live->is_believed], actor: $by);

        return true;
    }

    /**
     * The clock goes on where a reading broke off, with the question that one had and from the page it broke off at. Null
     * where the next one has to begin anew: the question or the reader is another now, the place is too old, or what broke
     * it off would do so again.
     */
    public function goOnWhereItBroke(ConnectStream $stream, string $lane): ?ConnectRun
    {
        return $this->entities->runOnly((int) $stream->legal_entity_id, function () use ($stream, $lane): ?ConnectRun {
            $source = ConnectSource::query()->findOrFail($stream->connect_source_id);
            $account = $this->its->account($source);
            $reads = $this->its->reads($account, $stream->dataset);

            $run = DB::transaction(function () use ($stream, $lane, $source, $account, $reads): ?ConnectRun {
                $now = ConnectStream::query()->lockForUpdate()->findOrFail($stream->id);
                $of = static fn (): Builder => ConnectRun::query()->where('connect_stream_id', $now->id)->where('lane', $lane);
                $last = $of()->whereIn('mode', $lane === ConnectRun::NEWS ? [Taking::INCREMENTAL] : [Taking::FULL, Taking::BACKFILL])->latest('id')->first();

                if ($last === null || ! $now->is_on || ! self::hasItsPlace($last, $now, $reads, $source, $account) || $of()->whereIn('state', ConnectRun::LIVE)->exists()) {
                    return null;
                }

                $place = $last->cursor;

                // A report that was ordered so long ago is ordered anew, for the same days.
                if (isset($place['at']['report'])) {
                    $place = array_diff_key($place, ['at' => 0, 'pages' => 0, 'rows' => 0, 'before' => 0]);
                }

                $place = Making::goneOnFrom((array) $place);

                return ConnectRun::query()->create($last->only(['legal_entity_id', 'connect_source_id', 'connect_stream_id', 'connect_account_id', 'lane', 'mode', 'since_at', 'cursor_before', 'began_at'])
                    + ['from_day' => $last->from_day?->toDateString(), 'to_day' => $last->to_day?->toDateString(), 'cursor' => $place, 'goes_on_from' => (int) $last->id, 'due_at' => now()]);
            });
            $run === null || ReadASource::next($run);

            return $run;
        });
    }

    private static function hasItsPlace(ConnectRun $run, ConnectStream $stream, Reads $reads, ConnectSource $source, ConnectAccount $account): bool
    {
        $mayPass = in_array($run->why, self::MAY_PASS, true) || Refused::mayBeAStumble((string) $run->why, $run->detail);
        $begins = $run->from_day?->toDateString() ?? $run->since_at?->setTimezone(Rhythm::zone($reads, $source))->toDateString();

        // Nothing came yet and a report is being made: whoever comes next waits for that one, and orders no second for the same days.
        $isMaking = $run->state === ConnectRun::FAILED && isset($run->cursor['at'][Made::PLACE]);

        return ($run->state === ConnectRun::PARTIAL || $isMaking) && $mayPass && $run->read_at === null && ($run->cursor ?? []) !== []
            && $run->ended_at?->greaterThan(now()->subHours((int) config('premier.connect.wait_hours'))) === true
            // The place in a list one account was given means nothing to another, though the source be the same.
            && (int) $run->connect_account_id === (int) $account->id && $run->manifest_version === $account->manifest_version && ($isMaking || ! Gone::isAsked($run, $reads))
            && ($run->lane === ConnectRun::NEWS
                ? $run->from_day === null && $run->since_at?->getTimestamp() === $stream->mark_at?->getTimestamp() && $run->cursor_before == $stream->cursor
                : $stream->from_day === null || $begins === null || $begins >= $stream->from_day->toDateString());
    }

    /** Halt one reading where it is. The page that is on its way is not taken in, and it is asked for again when it goes on. */
    public function stop(ConnectRun $run, User $by): ConnectRun
    {
        return $this->entities->runOnly((int) $run->legal_entity_id, fn (): ConnectRun => DB::transaction(function () use ($run, $by): ConnectRun {
            $now = ConnectRun::query()->lockForUpdate()->findOrFail($run->id);

            if (! in_array($now->state, ConnectRun::LIVE, true)) {
                throw new RunRefused('it_is_over');
            }

            if ($now->state !== ConnectRun::STOPPED || $now->why !== self::BY_A_PERSON) {
                $now->update(['state' => ConnectRun::STOPPED, 'why' => self::BY_A_PERSON, 'detail' => null, 'stopped_by' => (int) $by->id, 'lease' => null, 'lease_until' => null]);
                $this->audit->log('enterprise.runs.halted', $now, context: self::facts($now, $now->stream->dataset), actor: $by);
            }

            return $now;
        }));
    }

    /** @throws RunRefused */
    public function goOn(ConnectRun $run, User $by): ConnectRun
    {
        return $this->entities->runOnly((int) $run->legal_entity_id, function () use ($run, $by): ConnectRun {
            $source = ConnectSource::query()->findOrFail($run->connect_source_id);
            $why = $run->mode === Taking::REPLAY ? null : $this->its->whyNot($source, $this->its->account($source));

            if ($why !== null) {
                throw new RunRefused('not_now', ['why' => $why]);
            }

            $now = DB::transaction(function () use ($run, $by): ConnectRun {
                $now = ConnectRun::query()->lockForUpdate()->findOrFail($run->id);

                if (! $now->isLive()) {
                    throw new RunRefused('it_is_over');
                }

                if ($now->state === ConnectRun::STOPPED) {
                    $this->again($now);
                    $this->audit->log('enterprise.runs.went_on', $now, context: self::facts($now, $now->stream->dataset), actor: $by);
                }

                return $now;
            });
            ! $now->wasChanged('state') || ReadASource::next($now);

            return $now;
        });
    }

    /** The clock lets one go on once nothing stands in its way. One that a person halted in the meantime it leaves alone. */
    public function letGoOn(ConnectRun $run): bool
    {
        return DB::transaction(function () use ($run): bool {
            $now = ConnectRun::query()->lockForUpdate()->findOrFail($run->id);

            if (! self::waitsForTheClock($now)) {
                return false;
            }

            ReadASource::next($this->again($now));

            return true;
        });
    }

    public static function waitsForTheClock(ConnectRun $run): bool
    {
        return $run->state === ConnectRun::STOPPED && $run->why !== self::BY_A_PERSON;
    }

    /** A halted one takes its place in the line again, where it was. Of a run that is locked. */
    private function again(ConnectRun $run): ConnectRun
    {
        // While it was halted nobody was asked, so nobody was silent.
        $run->update(['state' => ConnectRun::QUEUED, 'why' => null, 'detail' => null, 'stopped_by' => null, 'due_at' => now(), 'beat_at' => $run->beat_at === null ? null : now(), 'tries' => 0]);

        return $run;
    }

    /**
     * @param  ?list<string>  $keys
     *
     * @throws RunRefused
     */
    private function mayBe(ConnectSource $source, ConnectAccount $account, ConnectStream $stream, string $mode, ?Span $days, ?array $keys = null): void
    {
        in_array($mode, ConnectRun::MODES, true) || throw new RunRefused('unknown_mode');
        $why = $this->its->whyNot($source, $account) ?? ($stream->is_on || ($mode === Taking::REPLAY && $keys === null) ? null : 'turned_off');

        // What was read already is gone over without asking anybody, so only the center has to be on for it.
        if ($why !== null && ! ($mode === Taking::REPLAY && $keys === null && str_starts_with($why, 'state_'))) {
            throw new RunRefused('not_now', ['why' => $why]);
        }

        try {
            $reads = $this->its->reads($account, $stream->dataset);
        } catch (Refused $refused) {
            throw new RunRefused('not_now', ['why' => $refused->detail ?? $refused->why]);
        }

        if ($keys !== null && $reads->one === null) {
            throw new RunRefused('not_one_by_one');
        }

        if (in_array($mode, [Taking::FULL, Taking::INCREMENTAL, Taking::REPLAY], true)) {
            return;
        }

        $kind = $reads->by['kind'] ?? 'none';

        if (! Rhythm::goesByTime($reads)) {
            throw new RunRefused($mode === Taking::RECONCILE && $kind === 'none' ? 'compared_with_every_reading' : 'not_by_days');
        }

        if ($days === null) {
            throw new RunRefused('days_are_needed');
        }

        $oldest = Rhythm::oldestToAsk($reads, $source);

        if ($days->from->toDateString() < $oldest->toDateString()) {
            throw new RunRefused('before_its_history', ['day' => $oldest->toDateString()]);
        }

        if ($days->to->toDateString() > now()->setTimezone(Rhythm::zone($reads, $source))->toDateString()) {
            throw new RunRefused('days_to_come');
        }
    }

    /** @return array<string, mixed> */
    public static function facts(ConnectRun $run, string $dataset): array
    {
        return [
            'legal_entity_id' => (int) $run->legal_entity_id, 'source' => (int) $run->connect_source_id, 'dataset' => $dataset, 'mode' => $run->mode,
            'from' => $run->from_day?->toDateString(), 'to' => $run->to_day?->toDateString(),
        ];
    }
}
