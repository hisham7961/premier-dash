<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Intelligence\Process\Event;
use App\Domain\Intelligence\Process\Template;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * Cases out of rows that exist: one question to the database that gives a line for each step, and the reading of it.
 *
 * A line is `c` (the case), `a` (the step), `at` or, where only a day is known, `d`; `cost` with `currency`, `team`,
 * `is_end`, `shows_again`, `still_going`, and `traits` as an array of texts.
 */
abstract class FromRecords implements MakesCases
{
    /** So many cases that are open since before all that is read are read with the others. Of more their number is told. */
    public const OLDER = 5_000;

    /** So many lines come over at once: a million of them do not stand in memory. */
    private const AT_ONCE = 10_000;

    /** All records a case is made of each, `id` alone, as `f`: SQL that ends within its conditions. */
    abstract protected function its(int $company): string;

    /** The day or the moment a case began, of `f`. */
    abstract protected function began(): string;

    /**
     * Of a case that began before a day: that something of it happened since, and that it is still open. SQL about `f`.
     *
     * @return array{moved: string, open: string}
     */
    abstract protected function olderOnes(int $company, string $from): array;

    /**
     * Which steps somebody could tell of, whether or not one happened yet: true, or SQL that says it.
     *
     * @return array<string, bool|string>
     */
    abstract protected function tells(int $company): array;

    /** A line for each step of the cases `$its` gives. */
    abstract protected function lines(int $company, string $its): string;

    /** Whether it would be on record that a step had failed or was done again. Lines that know it better say it themselves. */
    protected function showsAgain(): bool
    {
        return false;
    }

    /**
     * What is to be said beside the cases, each a number as SQL.
     *
     * @return array<string, string>
     */
    protected function besides(int $company, string $its): array
    {
        return [];
    }

    /**
     * The cases that began in these days, and after them the older ones that moved since or are open however old they are: the
     * slowest are among these.
     */
    protected function window(int $company, string $from, string $until, bool $readsOlder): string
    {
        ['moved' => $moved, 'open' => $open] = $this->olderOnes($company, $from);

        return $this->its($company)." and {$this->began()} >= {$from} and {$this->began()} < {$until} union all ".$this->its($company)." and {$this->began()} < {$from} and (({$moved})".($readsOlder ? " or ({$open})" : '').')';
    }

    public function atMost(LegalEntity $company, string $from, string $until, int $most): int
    {
        return (int) DB::scalar('select count(*) from (select 1 from ('.$this->window((int) $company->id, self::day($from), self::day($until), true).') w limit '.($most + 1).') of_it');
    }

    public function ahead(LegalEntity $company, Template $template, string $from, string $until): Ahead
    {
        [$id, $first, $last] = [(int) $company->id, self::day($from), self::day($until)];
        ['moved' => $moved, 'open' => $open] = $this->olderOnes($id, $first);
        $tells = $this->tells($id);
        $older = $this->its($id)." and {$this->began()} < {$first} and ({$open}) and ({$moved}) is not true";
        $asked = ['older' => '(select count(*) from (select 1 from ('.$older.') w limit '.(self::OLDER + 1).') m)'];

        foreach (array_filter($tells, is_string(...)) as $step => $says) {
            $asked['step_'.$step] = "({$says})";
        }

        foreach ($this->besides($id, $this->window($id, $first, $last, true)) as $word => $number) {
            $asked['besides_'.$word] = "({$number})";
        }

        $told = (array) DB::selectOne('select '.implode(', ', array_map(static fn (string $name, string $says): string => "{$says} as {$name}", array_keys($asked), $asked)));
        $readsOlder = $told['older'] <= self::OLDER;
        $besides = $readsOlder ? [] : ['older_open' => (int) DB::scalar("select count(*) from ({$older}) of_it")];

        foreach ($told as $name => $number) {
            str_starts_with($name, 'besides_') && $number > 0 && $besides[substr($name, 8)] = (int) $number;
        }

        return new Ahead(array_keys(array_filter($tells, static fn (bool|string $one, string $step): bool => $one === true || is_string($one) && $told['step_'.$step] === true, ARRAY_FILTER_USE_BOTH)), $readsOlder, $this->showsAgain(), besides: $besides);
    }

    public function isThere(LegalEntity $company): string
    {
        return 'exists ('.$this->its((int) $company->id).')';
    }

    public function mark(LegalEntity $company): string
    {
        return '';
    }

    /** @return Generator<Event> */
    public function steps(LegalEntity $company, string $from, string $until, string $zone, Ahead $ahead): Generator
    {
        $id = (int) $company->id;
        $sql = 'select told.*, extract(epoch from at)::bigint as moment from ('.$this->lines($id, $this->window($id, self::day($from), self::day($until), $ahead->readsOlder)).') told order by '.$this->inOrder();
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
                        $row->shows_again ?? $ahead->showsAgain, $row->still_going ?? false,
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

    /**
     * The sources of the company that tell of this, also where nothing of it happened yet.
     *
     * @return list<int>
     */
    protected static function sourcesOf(int $company, string $dataset): array
    {
        return array_map(static fn (Reach $one): int => $one->source, app(SaysHowFarItIsRead::class)->of([$company], $dataset));
    }

    /** Whether there is a row of the company that is so. */
    protected static function isAny(int $company, string $table, string $that): string
    {
        return "exists (select 1 from {$table} where legal_entity_id = {$company} and gone_at is null and ({$that}))";
    }

    /** That a step has a moment somewhere, or that nothing went past it yet: only what others went past without a word of it is recorded by nobody. */
    protected static function isTelling(int $company, string $table, string $step, string $past): string
    {
        return self::isAny($company, $table, $step).' or not '.self::isAny($company, $table, $past);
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
