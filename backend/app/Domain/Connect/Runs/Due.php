<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taking;
use App\Jobs\Enterprise\ReadASource;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStorage;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What is due at this minute. It looks over all companies for numbers only; each is then gone into by itself, so one
 * that fails holds up no other. Nothing is asked of a provider here.
 */
final readonly class Due
{
    /** So many are put into the line in one minute. The rest is due with the next, the longest waiting first. */
    public const AT_ONCE = 200;

    /** The same hole is read again so often by itself. Then it stays a hole until somebody looks. */
    private const HOLE_TRIES = 3;

    public function __construct(private LegalEntityContext $entities, private RunDesk $desk, private Its $its, private Ending $ending) {}

    /** @return array{taken_up: int, gone_on: int, asked: int, mended: int, late: int} */
    public function work(): array
    {
        return ['taken_up' => $this->takeUp(), 'gone_on' => $this->goOn(), 'asked' => $this->ask(), 'mended' => $this->mend(), 'late' => $this->late()];
    }

    /** Readings whose worker was killed, and those whose place in the queue was lost with it. */
    private function takeUp(): int
    {
        $lost = $this->all(static fn (): Builder => ConnectRun::query()
            ->where(static fn (Builder $either): Builder => $either
                ->where(static fn (Builder $its): Builder => $its->where('state', ConnectRun::RUNNING)->where('lease_until', '<', now())
                    // One a job was sent for already has five minutes too.
                    ->where(static fn (Builder $sent): Builder => $sent->whereColumn('updated_at', '<=', 'lease_until')->orWhere('updated_at', '<', now()->subMinutes(5))))
                ->orWhere(static fn (Builder $its): Builder => $its->where('state', ConnectRun::QUEUED)->where('due_at', '<', now()->subMinutes(5))->where('updated_at', '<', now()->subMinutes(5))))->orderBy('due_at'));

        return $this->each($lost, static function (ConnectRun $run): bool {
            ReadASource::sendAgain($run);

            return true;
        });
    }

    /** What was halted because nothing might be asked goes on once it may again. What a person halted waits for a person. */
    private function goOn(): int
    {
        $halted = $this->all(static fn (): Builder => ConnectRun::query()->where('state', ConnectRun::STOPPED)->where('why', '<>', RunDesk::BY_A_PERSON)
            // Whoever holds the budget is asked again by the hour.
            ->where(static fn (Builder $either): Builder => $either->whereNotIn('why', ['costs_without_a_budget', 'costs_used_up', 'costs_without_a_price'])->orWhere('updated_at', '<', now()->subHour()))
            // To find out where the report lies the provider is asked again, so it waits until somebody has said yes since.
            ->where(static fn (Builder $either): Builder => $either->where('why', '<>', 'storage_not_approved')->orWhereExists(static fn (QueryBuilder $yes): QueryBuilder => $yes->from('connect_storages')
                ->whereColumn('connect_storages.connect_account_id', 'connect_runs.connect_account_id')->where('connect_storages.state', ConnectStorage::APPROVED)->whereColumn('connect_storages.decided_at', '>=', 'connect_runs.updated_at')))->orderBy('updated_at'));

        return $this->each($halted, function (ConnectRun $run): bool {
            // Whatever comes of it, the others are looked at before it is again.
            $run->touch();
            $source = ConnectSource::query()->findOrFail($run->connect_source_id);

            if ($source->state !== ConnectSource::GIVEN) {
                DB::transaction(function () use ($run): void {
                    $now = ConnectRun::query()->lockForUpdate()->findOrFail($run->id);
                    RunDesk::waitsForTheClock($now) && $this->ending->over($now, 'source_of_no_company');
                });

                return false;
            }

            return $this->its->whyNot($source, $this->its->account($source)) === null && $this->desk->letGoOn($run);
        });
    }

    /** What is new, by the rhythm of each stream, and once a week the last days to compare. */
    private function ask(): int
    {
        return $this->each($this->streams(static fn (Builder $its): Builder => $its->where('next_at', '<=', now())->orderBy('next_at')), function (ConnectStream $stream): bool {
            ConnectStream::query()->whereKey($stream->id)->update(['next_at' => Rhythm::next($stream, CarbonImmutable::now())]);
            $source = ConnectSource::query()->findOrFail($stream->connect_source_id);
            $account = $this->its->account($source);

            if ($this->its->whyNot($source, $account) !== null) {
                return false;
            }

            $reads = $this->its->reads($account, $stream->dataset);

            // One that tells what is new since a mark has to give the first mark first.
            if (($reads->by['kind'] ?? 'none') === 'cursor' && $stream->cursor === null) {
                $this->desk->goOnWhereItBroke($stream, ConnectRun::PAST) ?? $this->desk->ask($stream, Taking::FULL);

                return true;
            }

            $this->desk->goOnWhereItBroke($stream, ConnectRun::NEWS) ?? $this->desk->ask($stream, Taking::INCREMENTAL);

            if ($stream->compare_at?->isPast() === true) {
                $days = $this->lastDays($stream, $source);
                ConnectStream::query()->whereKey($stream->id)->update(['compare_at' => now()->addDays((int) config('premier.connect.compare_every_days'))]);
                $days === null || $this->desk->ask($stream, Taking::RECONCILE, $days);
            }

            return true;
        });
    }

    /** Holes are read again by themselves, one at a time and each only so often. */
    private function mend(): int
    {
        $candidates = $this->lookedAt('holes_looked_at', static fn (Builder $its): Builder => $its->where('state', '<>', ConnectStream::STANDS)->whereNotNull('from_day')
            ->whereRaw("(jsonb_array_length(covers) > 1 or covers = '[]'::jsonb or (covers->0->>0)::timestamptz > least(from_day + interval '9 hours', from_day::timestamp at time zone (select s.zone from connect_sources s where s.id = connect_source_id and s.legal_entity_id = connect_streams.legal_entity_id)))")
            ->whereDoesntHave('runs', static fn (Builder $run): Builder => $run->where('lane', ConnectRun::PAST)
                ->where(static fn (Builder $either): Builder => $either->whereIn('state', ConnectRun::LIVE)->orWhere('ended_at', '>', now()->subHours(6)))));

        return $this->each($candidates, function (ConnectStream $stream): bool {
            $source = ConnectSource::query()->findOrFail($stream->connect_source_id);
            $account = $this->its->account($source);

            if ($this->its->whyNot($source, $account) !== null) {
                return false;
            }

            // One that broke off goes on where it was, and is no further try of the same hole.
            if ($this->desk->goOnWhereItBroke($stream, ConnectRun::PAST) !== null) {
                return true;
            }

            $reads = $this->its->reads($account, $stream->dataset);
            $covers = Covers::read($stream->covers);
            $wanted = Rhythm::wantedFrom($stream, $reads, $source);
            $zone = Rhythm::zone($reads, $source);
            $today = CarbonImmutable::now()->setTimezone($zone);
            $holes = $covers->isEmpty() ? ($wanted === null ? [] : [['from' => $wanted, 'to' => $today]]) : $covers->holes($wanted);

            foreach (array_reverse($holes) as $hole) {
                $from = max($hole['from']->setTimezone($zone)->startOfDay(), Rhythm::oldest($reads, $source));
                $to = min($hole['to']->setTimezone($zone)->startOfDay(), $today->startOfDay());

                if ($to->lessThan($from) || ConnectRun::query()->where('connect_stream_id', $stream->id)->where('mode', Taking::BACKFILL)->whereNull('asked_by')->whereNull('goes_on_from')
                    ->where('to_day', $to->toDateString())->where('created_at', '>', now()->subDays(30))->count() >= self::HOLE_TRIES) {
                    continue;
                }

                $this->desk->ask($stream, Taking::BACKFILL, new Span($from, $to));

                return true;
            }

            return false;
        });
    }

    /** Told once, when it becomes late, and again only after it was well. */
    private function late(): int
    {
        return $this->each($this->lookedAt('late_looked_at', static fn (Builder $its): Builder => $its->whereNull('late_since')->where(static fn (Builder $either): Builder => $either->whereNull('whole_at')->orWhereRaw('whole_at < now() - greatest(60, 3 * every_minutes) * interval \'1 minute\''))), function (ConnectStream $stream): bool {
            $source = ConnectSource::query()->findOrFail($stream->connect_source_id);

            // While nothing may be asked it is no news that nothing comes.
            if (! Rhythm::isLate($stream, Covers::read($stream->covers)->ends()) || $this->its->whyNot($source, $this->its->account($source)) !== null) {
                return false;
            }

            return DB::transaction(function () use ($stream, $source): bool {
                if (ConnectStream::query()->whereKey($stream->id)->whereNull('late_since')->update(['late_since' => now()]) !== 1) {
                    return false;
                }

                $this->ending->say(new SourceNews(SourceNews::LATE, (int) $stream->legal_entity_id, (int) $source->connect_account_id, (int) $source->id, $stream->dataset, null, [
                    'since' => (Covers::read($stream->covers)->ends() ?? $stream->on_since)?->utc()->toIso8601ZuluString(), 'why' => $stream->why,
                ]));

                return true;
            });
        });
    }

    private function lastDays(ConnectStream $stream, ConnectSource $source): ?Span
    {
        $reads = $this->its->reads($this->its->account($source), $stream->dataset);

        if (! Rhythm::goesByTime($reads)) {
            return null;
        }

        $today = CarbonImmutable::now()->setTimezone(Rhythm::zone($reads, $source))->startOfDay();
        $days = $stream->compare_days ?? (int) config('premier.connect.compare_days');
        $from = max($today->subDays($days), Rhythm::wantedFrom($stream, $reads, $source) ?? $today);

        return $from->greaterThan($today) ? null : new Span($from, $today);
    }

    /**
     * Those it looked at longest ago, and each is behind all others now. So one nothing can be done for, whoever's it is,
     * stands before nobody.
     *
     * @param  'holes_looked_at'|'late_looked_at'  $when
     * @param  \Closure(Builder<ConnectStream>): Builder<ConnectStream>  $which
     * @return Collection<int, ConnectStream>
     */
    private function lookedAt(string $when, \Closure $which): Collection
    {
        $these = $this->streams(static fn (Builder $its): Builder => $which($its)->orderByRaw("{$when} nulls first, id"));

        // Chosen over all companies, and noted in each one alone.
        foreach ($these->groupBy('legal_entity_id') as $company => $its) {
            $this->entities->runOnly((int) $company, static fn (): int => ConnectStream::query()->whereKey($its->modelKeys())->toBase()->update([$when => now()]));
        }

        return $these;
    }

    /**
     * @param  \Closure(Builder<ConnectStream>): Builder<ConnectStream>  $which
     * @return Collection<int, ConnectStream>
     */
    private function streams(\Closure $which): Collection
    {
        return $this->all(static fn (): Builder => $which(ConnectStream::query()->where('is_on', true)
            ->whereHas('connectSource', static fn (Builder $source): Builder => $source->where('state', ConnectSource::GIVEN))));
    }

    /**
     * Of every company, for its number and whose it is. What is done with one is done in its company.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  \Closure(): Builder<T>  $which
     * @return Collection<int, T>
     */
    private function all(\Closure $which): Collection
    {
        return $this->entities->runUnscoped(static fn (): Collection => $which()->limit(self::AT_ONCE)->get());
    }

    /**
     * @template T of ConnectRun|ConnectStream
     *
     * @param  Collection<int, T>  $all
     * @param  \Closure(T): bool  $work
     */
    private function each(Collection $all, \Closure $work): int
    {
        $done = 0;

        foreach ($all as $one) {
            try {
                $done += $this->entities->runOnly((int) $one->legal_entity_id, static fn (): bool => $work($one)) ? 1 : 0;
            } catch (RunRefused|Refused) {
                // It may not be read as it stands. That is told where its state is told.
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $done;
    }
}
