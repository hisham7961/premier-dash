<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Grain;
use Carbon\CarbonImmutable;

/**
 * How far forward a cash flow statement runs, and in what size of bucket.
 *
 * V3 §35 asks for daily, weekly and monthly forecasts over 30, 60 and 90 days, and *"longer
 * horizons where data quality permits"*. That last clause is the one worth building around: a
 * longer horizon is not a bigger number in a request, it is a claim about how far the records
 * reach. A ninety-day statement over a ledger whose last dated obligation falls in three weeks is
 * flat for the remaining ten, and a flat line in a cash chart reads as stability rather than as the
 * absence of data.
 *
 * So the horizon is allowed to be long and the statement reports where the evidence stops. The
 * limit here is a sanity bound on the number of buckets, not a judgement about data.
 */
final class Horizon
{
    /** The three §35 names, which a client should offer as presets. */
    public const PRESETS = [30, 60, 90];

    /** A year. Beyond it the buckets stop being readable before the data stops being there. */
    public const MAX_DAYS = 365;

    public const MIN_DAYS = 1;

    /** Daily over a year is 365 columns; a cash statement is read, not scrolled. */
    private const MAX_BUCKETS = 120;

    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly int $days,
        public readonly string $grain,
    ) {}

    /**
     * @param  CarbonImmutable  $from  the as-of date: the day the opening balance is taken at
     */
    public static function of(CarbonImmutable $from, int $days, string $grain): self
    {
        if (! in_array($grain, self::grains(), true)) {
            throw new \InvalidArgumentException("A cash flow runs by day, week or month, not by '{$grain}'.");
        }

        return new self(
            Grain::bucketStart(Grain::DAY, $from),
            max(self::MIN_DAYS, min($days, self::MAX_DAYS)),
            $grain,
        );
    }

    /** @return list<string> */
    public static function grains(): array
    {
        return [Grain::DAY, Grain::WEEK, Grain::MONTH];
    }

    /**
     * The grain a statement of this length should be read in.
     *
     * A month of cash is a daily question: an owner wants to know which Tuesday the money runs
     * short. A quarter is a weekly one, and a year a monthly one — ninety daily columns is a
     * spreadsheet, not an answer. A client may override this and ask for any grain it likes; what
     * it may not do is ask for more buckets than a statement can show, and this is the grain it is
     * pointed at when it does.
     */
    public static function suggestGrain(int $days): string
    {
        return match (true) {
            $days <= 31 => Grain::DAY,
            $days <= 92 => Grain::WEEK,
            default => Grain::MONTH,
        };
    }

    /** The last day the statement covers. */
    public function to(): CarbonImmutable
    {
        return $this->from->addDays($this->days - 1)->endOfDay();
    }

    /**
     * Whether this horizon asks for more buckets than a statement can usefully show.
     */
    public function tooManyBuckets(): bool
    {
        return count($this->buckets()) > self::MAX_BUCKETS;
    }

    public function bucketLimit(): int
    {
        return self::MAX_BUCKETS;
    }

    /**
     * Every bucket, as the date key the SQL `date_trunc` produces, in order.
     *
     * Built in PHP rather than read off the rows, because a bucket with no movement in it is a
     * bucket in the statement: a week in which nothing is due is a real answer and a week missing
     * from a table is a hole a reader fills in themselves.
     *
     * @return list<string>
     */
    public function buckets(): array
    {
        $buckets = [];
        $cursor = Grain::bucketStart($this->grain, $this->from);
        $end = $this->to();

        while ($cursor <= $end) {
            $buckets[] = $cursor->toDateString();
            $cursor = Grain::bucketEnd($this->grain, $cursor->toDateString())->addMicrosecond();
        }

        return $buckets;
    }

    /**
     * The SQL that puts a date into one of this horizon's buckets.
     *
     * Everything already due on the as-of date lands in the first bucket rather than in a bucket
     * before the statement begins. An invoice that was due last month is money the business is
     * still waiting for, and dropping it because its due date is in the past would understate the
     * forecast by exactly the amount most at risk. It is counted separately as well, so a reader
     * can see how much of the opening bucket is already overdue.
     *
     * The date is a parsed date and never a raw string from a request, so it is safe to inline —
     * and it has to be inlined, because the aggregator interpolates this expression into a GROUP BY
     * query of its own where a placeholder's binding would land in the wrong position.
     */
    public function bucketSql(string $dateExpression): string
    {
        $first = "'".Grain::bucketStart($this->grain, $this->from)->toDateString()."'::date";

        /*
         * Through `Grain::truncSql`, which honours the business week start. `date_trunc('week')`
         * alone floors to Monday while `buckets()` above is built from `Grain::bucketStart` and
         * floors to Saturday, so every row landed on a key no bucket carried and the whole
         * statement read as "nothing is due" past the first bucket. The two have to be one
         * expression, and now are.
         */
        $trunc = Grain::truncSql($this->grain, "({$dateExpression})::timestamp").'::date';

        return "GREATEST({$trunc}, {$first})";
    }

    /** The window a row must fall in to be in the statement at all. */
    public function windowSql(string $dateExpression): string
    {
        return "({$dateExpression})::date <= '".$this->to()->toDateString()."'::date";
    }

    public function asOfLiteral(): string
    {
        return "'".$this->from->toDateString()."'::date";
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'as_of' => $this->from->toDateString(),
            'to' => $this->to()->toDateString(),
            'days' => $this->days,
            'grain' => $this->grain,
            'buckets' => count($this->buckets()),
            'timezone' => BusinessTime::zone(),
        ];
    }
}
