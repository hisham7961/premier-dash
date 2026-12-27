<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Connect\Way\Pace;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Intake\Intake;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectRunKeys;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carries a reading out, one slice at a time.
 *
 * Whoever carries it has a lease, and each page prolongs it. The page, how far it came and what was counted are one
 * transaction that begins with asking whether the lease is still held: a worker that was killed leaves nothing half
 * done, and one that was taken for dead and comes back writes nothing. A page that is asked for a second time is met
 * as the same.
 */
final readonly class Runner
{
    /** Refusals of our own that no waiting and no decision mends for this reading. */
    private const NEVER_ASKED = ['before_its_history', 'nothing_to_ask', 'no_numbers_yet', 'question_not_named', 'dataset_not_named', 'manifest_gone'];

    /** So often something that is no answer is asked for at the same place. */
    private const STUMBLES = 4;

    public function __construct(
        private LegalEntityContext $entities,
        private ReadsASource $reader,
        private TakesFactsIn $facts,
        private Manifests $manifests,
        private Its $its,
        private InLine $line,
        private Gone $gone,
        private Refusals $refusals,
        private Ending $ending,
        private Again $again,
        private EndOfARight $rights,
    ) {}

    /**
     * One slice.
     *
     * @param  ?string  $turn  of the job that comes for it; one whose turn it is not any more finds nothing to do
     * @return ?int in how many seconds it goes on, or null where nobody has to come again
     */
    public function take(int $company, int $run, ?string $turn = null): ?int
    {
        return $this->entities->runOnly($company, function () use ($run, $turn): ?int {
            $run = ConnectRun::query()->find($run);

            if ($run === null || ! in_array($run->state, [ConnectRun::QUEUED, ConnectRun::RUNNING], true)) {
                return null;
            }

            $source = ConnectSource::query()->findOrFail($run->connect_source_id);
            $account = $this->its->account($source);
            $claimed = $this->claim($run, $source, $account, $turn);

            if (! $claimed instanceof ConnectRun) {
                return $claimed;
            }

            try {
                return $this->carry($claimed, $source, $account);
            } catch (LeaseLost) {
                return null;
            } catch (Refused $refused) {
                return $this->wentWrong($claimed, $account, $refused);
            }
        });
    }

    /** The worker with this lease was killed, or something of ours broke. It is taken up again where it was, a few times; of one another worker has nothing is said. */
    public function brokeOff(int $company, int $run, string $lease): ?int
    {
        return $this->entities->runOnly($company, fn (): ?int => DB::transaction(function () use ($run, $lease): ?int {
            $now = ConnectRun::query()->lockForUpdate()->find($run);

            return $now === null || $now->state !== ConnectRun::RUNNING || $now->lease !== $lease ? null : $this->tryAgain($now, 'the_worker_stopped', null, null, isCounted: true);
        }));
    }

    /** @return ConnectRun|int|null the run with its lease, or when to come again */
    private function claim(ConnectRun $run, ConnectSource $source, ConnectAccount $account, ?string $turn): ConnectRun|int|null
    {
        return DB::transaction(function () use ($run, $source, $account, $turn): ConnectRun|int|null {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['connect:account:'.$account->id]);
            $now = ConnectRun::query()->lockForUpdate()->findOrFail($run->id);
            $moment = CarbonImmutable::now();
            $wasCutOff = $now->state === ConnectRun::RUNNING;

            if ($wasCutOff ? $now->lease_until?->isFuture() === true : $now->state !== ConnectRun::QUEUED) {
                return null;
            }

            if ($turn !== null && $now->turn !== $turn) {
                return null;
            }

            if ($now->due_at->greaterThan($moment)) {
                return (int) ceil($moment->diffInSeconds($now->due_at, true));
            }

            // As long as it stood in our own line nobody was asked, so that is no silence of the provider.
            $stood = max(0, (int) ($wasCutOff ? $now->lease_until : $now->due_at)?->diffInSeconds($moment));
            $why = $this->its->whyNot($source, $account);
            $asksNobody = $now->mode === Taking::REPLAY && ! isset($now->cursor['keys']);

            if ($why !== null && ! ($asksNobody && str_starts_with($why, 'state_'))) {
                $this->halt($now, $why);

                return null;
            }

            $waits = $asksNobody ? null : ($this->line->waits($now) ?? $this->quotaOfThePast($now, $account));

            if ($waits !== null) {
                $now->update(['state' => ConnectRun::QUEUED, 'lease' => null, 'lease_until' => null, 'due_at' => $moment->addSeconds($waits), 'beat_at' => $now->beat_at?->addSeconds($stood + $waits)]);

                return $waits;
            }

            if ($wasCutOff && $now->tries >= (int) config('premier.connect.tries')) {
                $this->ending->over($now, 'the_worker_stopped');

                return null;
            }

            $now->update([
                'state' => ConnectRun::RUNNING, 'why' => null, 'detail' => null, 'lease' => $turn === null || $turn === $now->lease ? (string) Str::uuid() : $turn, 'lease_until' => $moment->addSeconds((int) config('premier.connect.lease_seconds')),
                'began_at' => $now->began_at ?? $moment, 'beat_at' => $now->beat_at?->addSeconds($stood) ?? $moment, 'slices' => $now->slices + 1, 'tries' => $now->tries + ($wasCutOff ? 1 : 0), 'manifest_version' => $account->manifest_version,
            ]);
            ConnectStream::query()->whereKey($now->connect_stream_id)->update(['asked_at' => $moment]);

            return $now;
        });
    }

    /** @return ?int in how many seconds it goes on */
    private function carry(ConnectRun $run, ConnectSource $source, ConnectAccount $account): ?int
    {
        $stream = $run->stream;
        $reads = $this->its->reads($account, $stream->dataset);
        $since = hrtime(true);
        $isOver = fn (int $pages): bool => $pages >= (int) config('premier.connect.slice_pages') || (hrtime(true) - $since) / 1e9 >= (int) config('premier.connect.slice_seconds');

        if ($run->mode === Taking::REPLAY) {
            $isDone = isset($run->cursor['keys']) ? $this->oneByOne($run, $source, $account, $reads, $isOver)
                : $this->again->carry($run, $source, $account, $reads, fn (array $rows, array $refused, array $cursor, bool $isLast) => $this->takeIn($run, $source, $account, $reads, new Page($rows, $refused, $cursor, $isLast)), $isOver);

            return $isDone ? $this->finish($run, $source, $account, $reads) : $this->pause($run, $since);
        }

        if ($run->read_at === null) {
            $pages = 0;

            foreach ($this->reader->pages($source, $stream->dataset, $this->wanted($run, $reads, $source)->countedAs(self::countsAs($run))) as $page) {
                $this->takeIn($run, $source, $account, $reads, $page);
                $pages++;

                // Only where it is known how to go on: a part of a page is asked for again with the whole of it.
                if (! $page->isLast && $page->cursor !== null && $isOver($pages)) {
                    return $this->pause($run, $since);
                }
            }

            if ($run->read_at === null) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'ended_without_an_end');
            }
        }

        $this->took($run, $since);

        return $this->finish($run, $source, $account, $reads);
    }

    /**
     * Rows that were turned down are asked for again, each by its number. What was wrong with them was not kept, so the
     * source has to say them once more.
     *
     * @param  Closure(int): bool  $isOver
     */
    private function oneByOne(ConnectRun $run, ConnectSource $source, ConnectAccount $account, Reads $reads, Closure $isOver): bool
    {
        $pages = 0;

        while (($keys = array_values((array) ($run->cursor['keys'] ?? []))) !== [] && $run->read_at === null) {
            $rest = array_slice($keys, 1);
            $page = new Page([], [], null, true);

            try {
                foreach ($this->reader->pages($source, $reads->dataset, new Wanted($run->mode, key: (string) $keys[0])) as $page) {
                    break;
                }
            } catch (Refused $refused) {
                // One the provider has no more is no reason to leave the others.
                $refused->why === Refused::GONE || throw $refused;
                $run->told = ['not_there' => (int) ($run->told['not_there'] ?? 0) + 1] + (array) $run->told;
            }

            // What comes back under another number than the one that was asked for is not the thing that was turned down.
            $its = array_values(array_filter($page->rows, static fn (Row $row): bool => Intake::keyOf($row->key) === (string) $keys[0]));
            $others = array_fill(0, count($page->rows) - count($its), ['key' => null, 'why' => 'another_number', 'field' => 'key']);
            $this->takeIn($run, $source, $account, $reads, new Page($its, [...$page->refused, ...$others], ['keys' => $rest], $rest === [], null, $page->unknownWords, $page->missing, notThere: $page->notThere));

            if ($rest !== [] && $isOver(++$pages)) {
                return false;
            }
        }

        return true;
    }

    /** All its pages are one picture of the moment it began. One that lay still for long meanwhile tells of now. */
    private static function countsAs(ConnectRun $run): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        return $run->began_at !== null && $run->began_at->greaterThan($now->subHours((int) config('premier.connect.wait_hours'))) ? $run->began_at : $now;
    }

    private function wanted(ConnectRun $run, Reads $reads, ConnectSource $source): Wanted
    {
        $zone = Rhythm::zone($reads, $source);

        if ($run->cursor !== null) {
            return new Wanted($run->mode, since: $run->since_at, cursor: $run->cursor);
        }

        if (! Rhythm::goesByTime($reads)) {
            return new Wanted($run->mode, cursor: $run->mode === Taking::INCREMENTAL ? $run->cursor_before : null);
        }

        $oldest = Rhythm::oldest($reads, $source);
        $since = $run->since_at;

        if ($run->from_day !== null && $run->to_day !== null) {
            // What changed since a day is asked up to now when it is to be compared: one that changed again later is told there and nowhere else.
            if ($run->mode === Taking::BACKFILL || ($reads->by['kind'] ?? null) === 'day') {
                return new Wanted($run->mode, days: new Span(CarbonImmutable::parse($run->from_day->format('Y-m-d'), 'UTC'), CarbonImmutable::parse($run->to_day->format('Y-m-d'), 'UTC')));
            }

            $since = CarbonImmutable::parse($run->from_day->format('Y-m-d'), $zone);
        } elseif ($run->mode === Taking::FULL) {
            $since = Rhythm::wantedFrom($run->stream, $reads, $source);
        }

        // It was not read for longer than the provider remembers. What lies between is a hole and is told as one.
        if ($since !== null && $since->lessThan($oldest)) {
            $since = $oldest;
        }

        if ($run->from_day === null && $since !== null && ($run->since_at === null || ! $run->since_at->equalTo($since))) {
            $run->update(['since_at' => $since->utc()]);
        }

        return new Wanted($run->mode, since: $since);
    }

    /** The page, how far it came, what was turned down and what was counted: one transaction, and only while the lease is held. */
    private function takeIn(ConnectRun $run, ConnectSource $source, ConnectAccount $account, Reads $reads, Page $page): void
    {
        // Stopped while the page was on its way, it is not taken in. It is asked for again when it goes on.
        $why = $this->its->whyNot($source->refresh(), $this->its->account($source));

        if ($why !== null && ($run->mode !== Taking::REPLAY || isset($page->cursor['keys']) || ! str_starts_with($why, 'state_'))) {
            throw new Refused(Refused::NOT_ASKED, $why);
        }

        $new = DB::transaction(function () use ($run, $source, $account, $reads, $page): array {
            $now = CarbonImmutable::now();
            $isHeld = ConnectRun::query()->whereKey($run->id)->where('lease', $run->lease)->where('state', ConnectRun::RUNNING)
                ->update(['lease_until' => $now->addSeconds((int) config('premier.connect.lease_seconds'))] + ($page->isWaiting ? [] : ['beat_at' => $now, 'tries' => 0]));

            if ($isHeld !== 1) {
                throw new LeaseLost;
            }

            // Told that it is not ready is no page. Otherwise one that never is would be waited for without an end.
            if ($page->isWaiting) {
                $run->fill(['cursor' => $page->cursor])->save();

                return $run->getAttributes();
            }

            $taken = $this->facts->take($source->asScope($account->provider), $reads->dataset, $page->rows, new Taking(isset($page->cursor['keys']) ? Taking::BACKFILL : $run->mode, $account->provider, (int) $account->manifest_version, (int) $run->id, byUser: $run->asked_by === null ? null : (int) $run->asked_by));
            // Only what can be kept as a number of a thing is written down: one that is somebody's address or telephone is not.
            $refused = array_map(static fn (array $one): array => [...$one, 'key' => $one['key'] === null ? null : Intake::keyOf($one['key'])], [...$page->refused, ...$taken->refused]);
            $keys = array_values(array_unique(array_filter(array_map(static fn (Row $row): ?string => Intake::keyOf($row->key), $page->rows), is_string(...))));
            $fresh = $this->refusals->keep($run, $reads->dataset, $refused);
            $down = array_filter(array_column($refused, 'key'), is_string(...));
            $this->refusals->cameIn($run, $reads->dataset, array_values(array_diff($keys, $down)));

            if (Gone::isAsked($run, $reads) && ($keys !== [] || $down !== [])) {
                ConnectRunKeys::query()->create(['legal_entity_id' => $run->legal_entity_id, 'connect_run_id' => $run->id, 'keys' => array_values(array_unique([...$keys, ...$down]))]);
            }

            $told = self::told($run->told ?? [], $page, count(array_filter($refused, static fn (array $one): bool => $one['key'] === null)));
            $run->fill([
                'cursor' => $page->isLast ? $page->cursor : ($page->cursor ?? $run->cursor), 'read_at' => $page->isLast ? $now : null, 'pages' => $run->pages + 1,
                'rows_seen' => $run->rows_seen + $taken->seen + count($page->refused), 'rows_fresh' => $run->rows_fresh + $taken->fresh, 'rows_changed' => $run->rows_changed + $taken->changed,
                'rows_same' => $run->rows_same + $taken->same, 'rows_older' => $run->rows_older + $taken->older, 'rows_gone' => $run->rows_gone + $taken->gone, 'rows_refused' => $run->rows_refused + count($refused),
                'told_total' => $page->toldTotal ?? $run->told_total, 'told' => $told, 'tries' => 0, 'beat_at' => $now,
            ])->save();

            $last = max([null, ...array_map(static fn (Row $row): ?CarbonImmutable => $row->seenAt, $page->rows)]);

            if ($last !== null && $last->lessThanOrEqualTo($now->addDay()) && $run->mode !== Taking::REPLAY) {
                ConnectStream::query()->whereKey($run->connect_stream_id)->where(static fn ($either) => $either->whereNull('told_at')->orWhere('told_at', '<', $last))->update(['told_at' => $last]);
            }

            if ($fresh > 0) {
                $this->ending->tell($run, $run->stream, SourceNews::REFUSED, ['rows' => $fresh, 'why' => (string) $refused[0]['why']]);
            }

            return $run->getAttributes();
        });
        $run->setRawAttributes($new, true);
    }

    private function finish(ConnectRun $run, ConnectSource $source, ConnectAccount $account, Reads $reads): null
    {
        DB::transaction(function () use ($run, $source, $account, $reads): void {
            $now = ConnectRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($now->lease !== $run->lease || $now->state !== ConnectRun::RUNNING) {
                throw new LeaseLost;
            }

            [$gone, $doubt] = $this->gone->of($now, $reads, $source, $account);
            $now->rows_gone += $gone->gone;
            $doubt ??= ($reads->by['kind'] ?? null) === 'numbers' && ($now->told['not_there'] ?? 0) > 0 ? 'numbers_not_there' : null;
            $this->ending->whole($now, $reads, $source, $doubt);
        });

        return null;
    }

    /** Back into the line, so that somebody else has a turn. */
    private function pause(ConnectRun $run, int $since): int
    {
        $this->took($run, $since);
        ConnectRun::query()->whereKey($run->id)->where('lease', $run->lease)->where('state', ConnectRun::RUNNING)
            ->update(['state' => ConnectRun::QUEUED, 'lease' => null, 'lease_until' => null, 'due_at' => now()]);

        return 0;
    }

    private function took(ConnectRun $run, int $since): void
    {
        ConnectRun::query()->whereKey($run->id)->where('lease', $run->lease)->increment('seconds', (int) ceil((hrtime(true) - $since) / 1e9));
    }

    private function wentWrong(ConnectRun $run, ConnectAccount $account, Refused $refused): ?int
    {
        // An account whose right ended is stopped as a whole, once, before the reading lets go of its place.
        if ($refused->why === Refused::AUTHORITY_ENDED) {
            $this->rights->of($account);
        }

        return DB::transaction(function () use ($run, $refused): ?int {
            $now = ConnectRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($now->lease !== $run->lease || $now->state !== ConnectRun::RUNNING) {
                return null;
            }

            if ($refused->mayPass()) {
                // To be told to wait is no fault of anybody. A provider that is down is asked only so often.
                return $this->tryAgain($now, $refused->why, $refused->detail, $refused->againAfter, isCounted: $refused->why === Refused::THEIR_FAULT && $refused->detail !== 'resting');
            }

            if (Refused::mayBeAStumble($refused->why, $refused->detail)) {
                return $this->tryAgain($now, $refused->why, $refused->detail, null, isCounted: true, most: self::STUMBLES);
            }

            if ($refused->why === Refused::AUTHORITY_ENDED || ($refused->why === Refused::NOT_ASKED && ! in_array($refused->detail, self::NEVER_ASKED, true))) {
                $this->halt($now, $refused->why === Refused::AUTHORITY_ENDED ? 'state_'.ConnectAccount::NEEDS_AUTHORITY : Refusals::code((string) $refused->detail));

                return null;
            }

            $this->ending->over($now, $refused->why, $refused->detail);

            return null;
        });
    }

    /** It waits, longer each time and never as long as another one that began to wait with it. */
    private function tryAgain(ConnectRun $run, string $why, ?string $detail, ?int $after, bool $isCounted, ?int $most = null): ?int
    {
        $tries = $run->tries + ($isCounted ? 1 : 0);
        $silent = (int) ($run->beat_at ?? $run->created_at)->diffInSeconds(now(), true);

        if ($tries >= ($most ?? (int) config('premier.connect.tries')) || $silent >= 3_600 * (int) config('premier.connect.wait_hours')) {
            $this->ending->over($run, $why, $detail);

            return null;
        }

        $longest = (int) config('premier.connect.longest_pause_seconds');
        $pause = min($longest, (int) config('premier.connect.pause_seconds') * 2 ** max(0, $tries - 1));
        // Told to wait again and again it is asked the more seldom the longer nothing came.
        $wait = max($after ?? 0, $isCounted || $after === null ? $pause : 0, min($longest, intdiv($silent, 10)));
        $wait += random_int(0, max(1, min(300, intdiv($wait, 4))));
        $run->update(['state' => ConnectRun::QUEUED, 'why' => $why, 'detail' => $detail === null ? null : Refusals::code($detail), 'tries' => $tries, 'due_at' => now()->addSeconds($wait), 'lease' => null, 'lease_until' => null]);

        return $wait;
    }

    /** It keeps its place and what it has. Whoever took away what stood in its way decides that it goes on. */
    private function halt(ConnectRun $run, string $why): void
    {
        $run->update(['state' => ConnectRun::STOPPED, 'why' => $why, 'detail' => null, 'lease' => null, 'lease_until' => null]);
    }

    /** The past may use only a part of what the provider allows in a day, so that what is new never waits for it. */
    private function quotaOfThePast(ConnectRun $run, ConnectAccount $account): ?int
    {
        $aDay = $this->manifests->of($account)->limits['a_day'] ?? null;

        return $run->lane !== ConnectRun::PAST || $aDay === null || Pace::usedToday((int) $account->id) * 100 < (int) $aDay * (int) config('premier.connect.past_of_a_day')
            ? null : (int) now('UTC')->diffInSeconds(now('UTC')->endOfDay(), true) + random_int(1, 600);
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private static function told(array $told, Page $page, int $withoutANumber): array
    {
        foreach ($page->unknownWords as $word => $times) {
            $word = preg_match('/^[\pL\pN_:. -]{1,80}$/uD', (string) $word) === 1 ? (string) $word : 'other';

            if (isset($told['words'][$word]) || count($told['words'] ?? []) < 50) {
                $told['words'][$word] = ($told['words'][$word] ?? 0) + $times;
            }
        }

        // A field is missing only where no page had it.
        if ($page->rows !== []) {
            $told['missing'] = array_values(isset($told['missing']) ? array_intersect($told['missing'], $page->missing) : $page->missing);
        }

        $page->notThere === 0 || $told['not_there'] = ($told['not_there'] ?? 0) + $page->notThere;
        $withoutANumber === 0 || $told['no_number'] = ($told['no_number'] ?? 0) + $withoutANumber;

        return $told;
    }
}
