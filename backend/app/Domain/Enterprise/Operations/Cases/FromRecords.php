<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Intelligence\Process\Event;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * Cases out of rows that exist: one question to the database that gives a line for each step, and the reading of it.
 *
 * A line is `c` (the case), `a` (the step), `at` or, where only a day is known, `d`; `cost` with `currency`, `team`,
 * `is_end`, and `traits` as an array of texts.
 */
abstract class FromRecords implements MakesCases
{
    /** So many lines come over at once: a million of them do not stand in memory. */
    private const AT_ONCE = 10_000;

    /** The records a case is made of each, `id` alone, of these days. */
    abstract protected function its(int $company, string $from, string $until): string;

    /** A line for each step of the cases of these days. */
    abstract protected function lines(int $company, string $from, string $until): string;

    public function atMost(LegalEntity $company, string $from, string $until, int $most): int
    {
        return (int) DB::scalar('select count(*) from ('.$this->its((int) $company->id, self::day($from), self::day($until)).' limit '.($most + 1).') of_it');
    }

    public function isThere(LegalEntity $company): string
    {
        return 'exists ('.$this->its((int) $company->id, "'-infinity'::date", "'infinity'::date").')';
    }

    public function mark(LegalEntity $company): string
    {
        return '';
    }

    public function seen(LegalEntity $company, string $from, string $until): array
    {
        return array_column(DB::select('select distinct a from ('.$this->lines((int) $company->id, self::day($from), self::day($until)).') told where at is not null or d is not null'), 'a');
    }

    /** @return Generator<Event> */
    public function steps(LegalEntity $company, string $from, string $until, string $zone): Generator
    {
        $sql = 'select told.*, extract(epoch from at)::bigint as moment from ('.$this->lines((int) $company->id, self::day($from), self::day($until)).') told order by '.$this->inOrder();
        $name = 'steps_of_cases_'.bin2hex(random_bytes(4));
        $days = [];
        DB::beginTransaction();

        try {
            // Not kept between two questions: whatever is written meanwhile, all lines are of one moment.
            DB::unprepared("declare {$name} no scroll cursor for {$sql}");

            do {
                $rows = DB::select('fetch forward '.self::AT_ONCE." from {$name}");

                foreach ($rows as $row) {
                    $isOfADay = $row->at === null && $row->d !== null;

                    yield new Event(
                        (string) $row->c, (string) $row->a, $isOfADay ? $days[$row->d] ??= CarbonImmutable::parse($row->d, $zone)->getTimestamp() : ($row->moment === null ? null : (int) $row->moment), $isOfADay,
                        $row->team ?? null, ($row->cost ?? null) === null ? null : (string) $row->cost, ($row->currency ?? null) === null ? null : trim($row->currency), $row->is_end ?? null,
                        ($row->traits ?? null) === null || $row->traits === '{}' ? [] : self::listOf($row->traits),
                    );
                }
            } while (count($rows) === self::AT_ONCE);
        } finally {
            // Nothing was written, so there is nothing to keep.
            DB::rollBack();
        }
    }

    /** All of a case together, and within it as it was told where that is known. */
    protected function inOrder(): string
    {
        return 'c, at nulls last';
    }

    /** The books of a company in Odoo as a list for SQL, never empty. */
    protected static function books(int $company): string
    {
        return implode(',', CompanyAuthority::companiesBehind($company) ?: [0]);
    }

    /**
     * What follows from an order, an invoice or a payment by a tie that stands: SQL from `from` on, `t` is the tie and `x`
     * the record at its other end.
     *
     * @param  array{0: string, 1: string, 2: string}  $of  kind, origin and key of where it begins
     */
    protected static function tied(int $company, array $of, string $to, string $table): string
    {
        return "from fabric_ties t join {$table} x on x.connect_source_id = t.to_source_id and x.key = t.to_key and x.legal_entity_id = t.legal_entity_id and x.gone_at is null
            where t.legal_entity_id = {$company} and t.from_kind = '{$of[0]}' and t.from_origin = {$of[1]} and t.from_key = {$of[2]} and t.to_kind = '{$to}' and t.state = 'tied' and t.valid_to is null";
    }

    /**
     * The steps of one row as lines: the moment, or null and the day, and what the step cost with its currency.
     *
     * @param  array<string, array{0: ?string, 1?: ?string, 2?: string, 3?: string}>  $steps
     */
    protected static function values(array $steps): string
    {
        return '(values '.implode(', ', array_map(
            static fn (string $step, array $when): string => "('{$step}'::text, ".($when[0] ?? 'null').'::timestamptz, '.($when[1] ?? 'null').'::date, '.($when[2] ?? 'null').'::numeric, '.($when[3] ?? 'null').'::text)',
            array_keys($steps), $steps,
        )).') as step (a, at, d, cost, currency)';
    }

    /** A trait where the column holds something. */
    protected static function traits(array $of): string
    {
        return 'array_remove(array['.implode(', ', array_map(static fn (string $name, string $column): string => "'{$name}:' || {$column}", array_keys($of), $of)).'], null)::text[]';
    }

    protected static function day(string $day): string
    {
        return "'".CarbonImmutable::parse($day)->toDateString()."'::date";
    }

    /** @return list<string> */
    private static function listOf(string $told): array
    {
        return array_map(static fn (?string $one): string => mb_substr((string) $one, 0, 100), str_getcsv(trim($told, '{}'), ',', '"', '\\'));
    }
}
