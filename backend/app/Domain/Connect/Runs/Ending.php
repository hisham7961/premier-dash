<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectRun;
use App\Models\ConnectRunKeys;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;

/**
 * How a reading ends, and what the stream knows afterwards. Only what was read whole counts as read: of one that broke
 * off, the spans it finished before, and never the one it was in.
 */
final readonly class Ending
{
    /** What does not come right by asking again: the question, the right or the manifest has to change first. */
    private const STANDS_FOR = [Refused::NOT_ALLOWED, Refused::BAD_QUESTION, Refused::GONE];

    /** Everything is not read again for a new mark where that was done less than so long ago. */
    private const FRESH_HOURS = 12;

    /** @param  iterable<HearsOfASource>  $hearers */
    public function __construct(private Its $its, private iterable $hearers) {}

    /** Every page came. Within a transaction, and by whoever has the lease. */
    public function whole(ConnectRun $run, Reads $reads, ConnectSource $source, ?string $doubt = null): void
    {
        $stream = ConnectStream::query()->lockForUpdate()->findOrFail($run->connect_stream_id);
        $mark = isset($run->cursor['mark']) ? ['mark' => $run->cursor['mark']] : null;
        $began = $run->began_at ?? CarbonImmutable::now();
        $isNews = $run->lane === ConnectRun::NEWS;
        $wasUnwell = $stream->late_since !== null || in_array($stream->state, [ConnectStream::PARTIAL, ConnectStream::FAILING, ConnectStream::STANDS], true);

        if ($run->mode !== Taking::REPLAY) {
            [$from, $to] = self::span($run, $reads, $source, $began);
            $stream->covers = Covers::read($stream->covers)->with($from, $to)->kept();
            $stream->whole_at = CarbonImmutable::now();

            // What is new begins where the last whole reading of it began. One of the past sets that only where nothing did yet.
            if ($isNews || ($run->mode === Taking::FULL && $stream->mark_at === null)) {
                $stream->mark_at = $stream->mark_at === null || $stream->mark_at->lessThan($began) ? $began : $stream->mark_at;
                $stream->cursor = $mark ?? $stream->cursor;
            }

            // Where a mark says what is new, one that comes with everything takes the place of any before it.
            $isAll = $run->mode === Taking::FULL && ($reads->by['kind'] ?? 'none') === 'cursor';

            if ($isAll && $mark !== null) {
                $stream->cursor = $mark;
            }

            if ($isNews || $isAll || $stream->state === ConnectStream::NEVER) {
                [$stream->state, $stream->why] = [ConnectStream::WELL, null];
            }

            if ($stream->late_since !== null && ! Rhythm::isLate($stream, Covers::read($stream->covers)->ends())) {
                $stream->late_since = null;
            }
        }

        $stream->save();
        $this->end($run, ConnectRun::WHOLE, $doubt);
        $this->tellOfTheShape($run, $stream);

        if ($wasUnwell && $stream->state === ConnectStream::WELL && $stream->late_since === null) {
            $this->tell($run, $stream, SourceNews::RECOVERED, []);
        }
    }

    /** It broke off, or nobody wants the rest of it. Within a transaction. */
    public function over(ConnectRun $run, string $why, ?string $detail = null): void
    {
        $stream = ConnectStream::query()->lockForUpdate()->findOrFail($run->connect_stream_id);
        $source = ConnectSource::query()->findOrFail($run->connect_source_id);
        $came = $run->pages > 0;

        // A source that answers so many days at once was read whole up to the span it broke off in.
        $begins = $this->beganAt($run, $source);
        $reached = isset($run->cursor['from']) ? CarbonImmutable::parse($run->cursor['from'])->subSecond() : null;

        if ($run->mode !== Taking::REPLAY && $begins !== null && $reached !== null && $begins->lessThan($reached)) {
            $stream->covers = Covers::read($stream->covers)->with($begins, $reached)->kept();
        }

        $stands = in_array($why, self::STANDS_FOR, true);

        // It was asked at a place that was kept, and the provider does not know that place any more. The question may be right.
        if (in_array($why, [Refused::GONE, Refused::BAD_QUESTION], true)) {
            if ($run->goes_on_from !== null && ! $came) {
                $stands = false;
            } elseif ($run->mode === Taking::INCREMENTAL && isset($run->cursor_before['mark'])) {
                $stands = $this->forgets($stream, $run);
            }
        }

        $wasStanding = $stream->state === ConnectStream::STANDS;

        if ($why !== 'replaced' && $run->mode !== Taking::REPLAY && ($run->lane === ConnectRun::NEWS || $stream->state === ConnectStream::NEVER || $stands)) {
            $stream->state = $stands ? ConnectStream::STANDS : ($came ? ConnectStream::PARTIAL : ConnectStream::FAILING);
            $stream->why = $why;
        }

        // It is not asked again every few minutes for what did not come right by itself.
        if ($stands) {
            $stream->next_at = CarbonImmutable::now()->addDay();
        }

        $stream->save();
        $this->end($run, $came ? ConnectRun::PARTIAL : ConnectRun::FAILED, $why, $detail);

        if ($stands && ! $wasStanding) {
            $this->tell($run, $stream, SourceNews::STANDS, ['why' => $why]);
        }
    }

    /**
     * A mark the provider does not take is of no use the next time either: everything is read once more, and brings a new
     * one. Where that was done only just now, it is the question that somebody has to look at.
     *
     * @return bool whether it stands until somebody looked
     */
    private function forgets(ConnectStream $stream, ConnectRun $run): bool
    {
        // A whole reading beside this one may have brought another mark already.
        if ($stream->cursor != $run->cursor_before) {
            return false;
        }

        $stream->cursor = null;

        return ConnectRun::query()->where('connect_stream_id', $stream->id)->where('mode', Taking::FULL)->where('state', ConnectRun::WHOLE)->where('ended_at', '>', CarbonImmutable::now()->subHours(self::FRESH_HOURS))->exists();
    }

    /** @param  array<string, scalar|list<string>|null>  $facts */
    public function tell(ConnectRun $run, ConnectStream $stream, string $kind, array $facts): void
    {
        $this->say(new SourceNews($kind, (int) $run->legal_entity_id, (int) $run->connect_account_id, (int) $run->connect_source_id, $stream->dataset, (int) $run->id, $facts));
    }

    public function say(SourceNews $news): void
    {
        foreach ($this->hearers as $one) {
            $one->hear($news);
        }
    }

    /** From when to when a reading that came to its end was about. @return array{0: ?CarbonImmutable, 1: CarbonImmutable} */
    private static function span(ConnectRun $run, Reads $reads, ConnectSource $source, CarbonImmutable $began): array
    {
        $zone = Rhythm::zone($reads, $source);

        if (! Rhythm::goesByTime($reads)) {
            // It hands out all there is, or all since its own mark; the first time that is everything.
            return [$run->mode === Taking::INCREMENTAL && ($reads->by['kind'] ?? 'none') === 'cursor' ? $run->since_at : null, $began];
        }

        if ($run->from_day !== null && $run->to_day !== null) {
            $to = CarbonImmutable::parse($run->to_day->format('Y-m-d'), $zone)->endOfDay();

            return [CarbonImmutable::parse($run->from_day->format('Y-m-d'), $zone), $to->greaterThan($began) ? $began : $to];
        }

        return [$run->since_at ?? $began->setTimezone($zone)->startOfDay()->subDays($reads->daysBack), $began];
    }

    private function beganAt(ConnectRun $run, ConnectSource $source): ?CarbonImmutable
    {
        if ($run->began_at === null) {
            return null;
        }

        try {
            $reads = $this->its->reads($this->its->account($source), $run->stream->dataset);
        } catch (Refused) {
            return null;
        }

        return Rhythm::goesByTime($reads) ? self::span($run, $reads, $source, $run->began_at)[0] : null;
    }

    private function end(ConnectRun $run, string $state, ?string $why, ?string $detail = null): void
    {
        $now = CarbonImmutable::now();
        $run->update(['state' => $state, 'why' => $why, 'detail' => $detail === null ? null : Refusals::code($detail), 'ended_at' => $now, 'lease' => null, 'lease_until' => null]);
        ConnectRunKeys::query()->where('connect_run_id', $run->id)->delete();
    }

    /** Told once: what the reading before met already is known. */
    private function tellOfTheShape(ConnectRun $run, ConnectStream $stream): void
    {
        $before = ConnectRun::query()->where('connect_stream_id', $stream->id)->where('id', '<', $run->id)->where('state', ConnectRun::WHOLE)->where('mode', '<>', Taking::REPLAY)->where('rows_seen', '>', 0)->orderByDesc('id')->first();
        $new = static fn (string $what): array => array_values(array_diff(self::names($run, $what), $before === null ? [] : self::names($before, $what)));
        // A word is news with the first reading too. A field that never came was never there.
        [$words, $missing] = [$new('words'), $before === null ? [] : $new('missing')];

        if ($words !== [] || $missing !== []) {
            $this->tell($run, $stream, SourceNews::SHAPE_CHANGED, ['words' => array_slice($words, 0, 20), 'missing' => array_slice($missing, 0, 20)]);
        }
    }

    /** @return list<string> */
    private static function names(ConnectRun $run, string $what): array
    {
        $its = (array) ($run->told[$what] ?? []);

        return array_values(array_map(strval(...), $what === 'words' ? array_keys($its) : $its));
    }
}
