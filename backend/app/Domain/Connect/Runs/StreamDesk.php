<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What is read of a source, how often and from when on: chosen by a person for each dataset, and off until then. */
final readonly class StreamDesk
{
    public function __construct(private LegalEntityContext $entities, private Its $its, private RunDesk $desk, private Ending $ending, private AuditLogger $audit) {}

    /**
     * @param  ?int  $everyMinutes  empty is what is usual with this provider
     * @param  ?CarbonImmutable  $from  the first day that is wanted; empty is as far back as the provider goes
     *
     * @throws RunRefused
     */
    public function choose(ConnectSource $source, string $dataset, bool $isOn, ?int $everyMinutes, ?CarbonImmutable $from, User $by): ConnectStream
    {
        return $this->entities->runOnly((int) $source->legal_entity_id, function () use ($source, $dataset, $isOn, $everyMinutes, $from, $by): ConnectStream {
            $account = $this->its->account($source);

            try {
                $reads = $this->its->reads($account, $dataset);
            } catch (Refused $refused) {
                $stands = ConnectStream::query()->where('connect_source_id', $source->id)->where('dataset', $dataset)->first();

                // What its connector does not tell any more can be turned off. Nothing else can be chosen of it.
                return $isOn || $stands === null ? throw new RunRefused('not_now', ['why' => $refused->detail ?? $refused->why]) : $this->turnOff($stands, $by);
            }

            if ($isOn && $source->state !== ConnectSource::GIVEN) {
                throw new RunRefused('not_now', ['why' => 'source_of_no_company']);
            }

            $every = $everyMinutes ?? $reads->everyUsual;

            if ($every < $reads->everyLeast) {
                throw new RunRefused('too_often', ['minutes' => $reads->everyLeast]);
            }

            if ($every > Rhythm::SELDOM) {
                throw new RunRefused('too_seldom', ['minutes' => Rhythm::SELDOM]);
            }

            $byTime = Rhythm::goesByTime($reads);
            $oldest = Rhythm::oldest($reads, $source);

            if ($from !== null && ! $byTime) {
                throw new RunRefused('not_by_days');
            }

            if ($from !== null && $from->toDateString() < $oldest->toDateString()) {
                throw new RunRefused('before_its_history', ['day' => $oldest->toDateString()]);
            }

            if ($from !== null && $from->toDateString() > now()->setTimezone(Rhythm::zone($reads, $source))->toDateString()) {
                throw new RunRefused('days_to_come');
            }

            [$stream, $begins] = DB::transaction(function () use ($source, $dataset, $isOn, $every, $from, $by, $byTime, $oldest): array {
                ConnectStream::query()->createOrFirst(['connect_source_id' => (int) $source->id, 'dataset' => $dataset], ['legal_entity_id' => (int) $source->legal_entity_id, 'every_minutes' => $every]);
                $stream = ConnectStream::query()->where('connect_source_id', $source->id)->where('dataset', $dataset)->lockForUpdate()->firstOrFail();
                $before = $stream->only(['is_on', 'every_minutes']) + ['from_day' => $stream->from_day?->toDateString()];
                $begins = $isOn && $stream->mark_at === null && $stream->whole_at === null;
                $first = $byTime ? ($from ?? $stream->from_day ?? $oldest) : null;
                $stream->fill([
                    'is_on' => $isOn, 'every_minutes' => $every, 'from_day' => $first?->toDateString(), 'set_by' => (int) $by->id,
                    'on_since' => $isOn ? ($stream->is_on ? $stream->on_since : now()) : null, 'late_since' => $isOn && $stream->is_on ? $stream->late_since : null,
                    // The history is read beside what is new from now on, and holds none of it up.
                    'mark_at' => $begins && $byTime ? now() : $stream->mark_at,
                    'compare_at' => $byTime && $isOn ? ($stream->compare_at ?? now()->addDays((int) config('premier.connect.compare_every_days'))) : $stream->compare_at,
                ]);
                $stream->next_at = $isOn ? Rhythm::next($stream, CarbonImmutable::now()) : null;
                $stream->save();
                $this->audit->logChange('enterprise.runs.stream_chosen', $stream, $before, $by);

                $isOn || $this->endWhatReads($stream);

                return [$stream, $begins];
            });

            if ($begins && $this->its->whyNot($source, $account) === null) {
                $this->desk->ask($stream, ($reads->by['kind'] ?? 'none') === 'none' ? Taking::INCREMENTAL : Taking::FULL, null, $by);
            }

            return $stream->refresh();
        });
    }

    /** As it stands, without a word about how often or from which day: nobody can say that of it now. */
    private function turnOff(ConnectStream $stream, User $by): ConnectStream
    {
        return DB::transaction(function () use ($stream, $by): ConnectStream {
            $stream = ConnectStream::query()->whereKey($stream->id)->lockForUpdate()->firstOrFail();
            $before = $stream->only(['is_on', 'every_minutes']) + ['from_day' => $stream->from_day?->toDateString()];
            $stream->fill(['is_on' => false, 'set_by' => (int) $by->id, 'on_since' => null, 'late_since' => null, 'next_at' => null])->save();
            $this->audit->logChange('enterprise.runs.stream_chosen', $stream, $before, $by);
            $this->endWhatReads($stream);

            return $stream;
        });
    }

    /** What came of a reading that was under way stays, and what it lacks is read once this is on again. */
    private function endWhatReads(ConnectStream $stream): void
    {
        foreach (ConnectRun::query()->where('connect_stream_id', $stream->id)->whereIn('state', ConnectRun::LIVE)->lockForUpdate()->get() as $run) {
            $this->ending->over($run, 'turned_off');
        }
    }
}
