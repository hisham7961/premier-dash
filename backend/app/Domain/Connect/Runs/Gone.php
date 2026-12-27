<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Connect\Manifest\Reads;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taken;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Fabric\Intake\Intake;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectRunKeys;
use App\Models\ConnectSource;
use App\Models\FabricRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What is gone at the source: it stood here, the source was asked for everything of these days, came to the end, and did
 * not name it. Only what the question had to bring is concluded about, and nothing is deleted.
 *
 * Where far more is missing than usually goes, it is rather the right that became narrower or the question that is
 * wrong. Then nothing is marked, and it waits until somebody looked.
 */
final readonly class Gone
{
    /** The reading is whole, and what was missing from it is not believed. */
    public const NOT_BELIEVED = 'missing_not_believed';

    /** Rows without a readable number came, so nobody can say which is missing. */
    public const NOT_KNOWN = 'missing_not_known';

    /** So many may be gone at once, whatever part of the whole they are. */
    private const FEW = 25;

    /** One in so many. */
    private const OF = 5;

    /** Of a source with little in it no more than so many, unless they are the smaller half of what stood here. */
    private const VERY_FEW = 3;

    public function __construct(private Intake $intake) {}

    /** Whether the keys of a reading have to be remembered until it is over. */
    public static function isAsked(ConnectRun $run, Reads $reads): bool
    {
        $kind = $reads->by['kind'] ?? 'none';

        return match (true) {
            $run->mode === Taking::REPLAY || $kind === 'cursor' || $reads->keeps => false,
            $kind === 'none' => $reads->isWhole,
            $kind === 'day' => $reads->isWhole || $run->mode === Taking::RECONCILE,
            default => $run->mode === Taking::RECONCILE,
        };
    }

    /**
     * Within the transaction in which the reading becomes whole.
     *
     * @return array{0: Taken, 1: ?string} what is gone, and why nothing was concluded
     */
    public function of(ConnectRun $run, Reads $reads, ConnectSource $source, ConnectAccount $account): array
    {
        $none = new Taken(0);

        if (! self::isAsked($run, $reads)) {
            return [$none, null];
        }

        if (($run->told['no_number'] ?? 0) > 0) {
            return [$none, self::NOT_KNOWN];
        }

        $there = ConnectRunKeys::query()->where('connect_run_id', $run->id)->orderBy('id')->pluck('keys')->flatten()->map(strval(...))->all();
        $days = self::days($run, $reads, $source);
        $began = $run->began_at ?? CarbonImmutable::now();
        $open = self::open($reads, $source, $days);

        try {
            return [DB::transaction(function () use ($run, $source, $account, $reads, $there, $open, $days, $began): Taken {
                $span = ($reads->by['kind'] ?? null) === 'day' ? $days : self::ever();
                $gone = $this->intake->missing($source->asScope($account->provider), $reads->dataset, $span, [...$there, ...$open], new Taking($run->mode, $account->provider, (int) $run->manifest_version, (int) $run->id), $began);

                if (! $run->is_believed && $gone->gone > 0 && $this->isTooMuch($run, $reads, $there, $gone->gone, $began)) {
                    throw new RunRefused(self::NOT_BELIEVED);
                }

                return $gone;
            }), null];
        } catch (RunRefused) {
            // What was marked in there is taken back with it.
            return [$none, self::NOT_BELIEVED];
        }
    }

    /** @param  list<string>  $there */
    private function isTooMuch(ConnectRun $run, Reads $reads, array $there, int $gone, CarbonImmutable $began): bool
    {
        if ($run->rows_seen === 0 || ($gone > self::FEW && $gone * self::OF > $run->rows_seen)) {
            return true;
        }

        // Beside what stood here before and was named again, and not beside what came for the first time.
        return $gone > self::VERY_FEW && $gone > FabricRecord::query()->where('connect_source_id', $run->connect_source_id)->where('dataset', $reads->dataset)
            ->whereIn('key', $there)->where('taken_at', '<', $began)->distinct()->count('key');
    }

    /**
     * What the questions of this reading did not have to bring, so that nothing follows from its not being there.
     *
     * @return list<string>
     */
    private static function open(Reads $reads, ConnectSource $source, Span $days): array
    {
        $all = static fn (): Builder => Read::of($reads->dataset, [(int) $source->legal_entity_id], withTests: true)->where('connect_source_id', $source->id);
        // What changed before the span need not be in it.
        $open = ($reads->by['kind'] ?? null) !== 'changed' ? [] : $all()
            ->where(static fn (Builder $either): Builder => $either->whereColumn('seen_at', 'taken_at')->orWhere('seen_at', '<', $days->from->utc()))->pluck('key')->all();

        foreach ($reads->parts as $part) {
            // Asked by when it was made, one that was made before the span is not in it, whenever it changed.
            if ($part->askedOn() !== null) {
                $open = [...$open, ...$all()->where(Reads::constants($part->map))->where($part->askedOn(), '<', $days->from->utc())->pluck('key')->all()];
            }

            // Told as it stands now, beside the days of the others: what is over is not named any more and was there all the same.
            if ($part->keeps && isset($part->map['key']['under'])) {
                $open = [...$open, ...$all()->where('key', 'like', addcslashes((string) $part->map['key']['under'], '\\%_').':%')->pluck('key')->all()];
            }
        }

        return $open;
    }

    /** The days the question was about, in the days of the source: of several questions, those that all of them asked for. */
    private static function days(ConnectRun $run, Reads $reads, ConnectSource $source): Span
    {
        if (! Rhythm::goesByTime($reads)) {
            return self::ever();
        }

        $zone = Rhythm::zone($reads, $source);
        $began = ($run->began_at ?? CarbonImmutable::now())->setTimezone($zone);
        [$from, $to] = $run->from_day !== null && $run->to_day !== null
            ? [CarbonImmutable::parse($run->from_day->format('Y-m-d'), $zone), CarbonImmutable::parse($run->to_day->format('Y-m-d'), $zone)]
            : [array_reduce(array_filter($reads->parts, Rhythm::goesByTime(...)), static fn (CarbonImmutable $first, Reads $part): CarbonImmutable => $first->max(self::firstDay($run, $part, $zone, $began)), self::firstDay($run, $reads, $zone, $began)), $began->startOfDay()];

        // Asked in days of another clock than the one the source is counted by, the first and the last may be cut.
        if ($zone !== $source->zone && $from->addDays(2)->lessThanOrEqualTo($to)) {
            return new Span($from->addDay(), $to->subDay());
        }

        return new Span($from, $to);
    }

    /** A question by days goes back behind the last reading, to the days the provider still changes. */
    private static function firstDay(ConnectRun $run, Reads $reads, string $zone, CarbonImmutable $began): CarbonImmutable
    {
        $oldest = $began->startOfDay()->subDays($reads->daysBack);
        $since = $run->since_at?->setTimezone($zone)->startOfDay();
        $since = ($reads->by['kind'] ?? null) === 'day' ? $since?->subDays((int) ($reads->by['overlap_days'] ?? 1)) : $since;

        return $since?->max($oldest) ?? $oldest;
    }

    private static function ever(): Span
    {
        return new Span(CarbonImmutable::parse('1900-01-01', 'UTC'), CarbonImmutable::parse('2999-12-31', 'UTC'));
    }
}
