<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Models\Company;
use App\Models\Currency;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * The rate policy, written out one day at a time so a database join can read it.
 *
 * `CurrencyConverter` answers "which rate governs this day" by loading a currency's whole series,
 * searching it for the latest step on or before the date, preferring the company's own table over
 * the shared one, and refusing when the nearest step is older than the tolerance window. A SQL
 * join can do none of that. It can only match on equality.
 *
 * So this class asks the converter the question for every day, and stores the answers. The join
 * then matches on (company, base, currency, day) and gets exactly what `convert()` would have
 * used — not a reimplementation of the policy in SQL, which would be a second policy, but a
 * transcript of the one policy there is.
 *
 * Three things follow from that, and they are the whole design:
 *
 *  - A day the converter refuses is stored as a row with a NULL rate, not left out. A join cannot
 *    tell an absent row that means "no rate exists" from one that means "nobody built this part
 *    of the calendar yet", and those must produce different behaviour: the first makes a figure
 *    unavailable, the second must send the question back to the PHP fold.
 *
 *  - The calendar records what it was built from. A sync that corrects one rate leaves a calendar
 *    that quietly disagrees with the converter, and a disagreement about money that neither side
 *    reports is the worst failure this code could have. `isFresh()` is checked before the fast
 *    path is used at all.
 *
 *  - It is derived. Nothing reads it as a source of truth, the figures do not depend on it being
 *    present, and dropping the table costs a rebuild.
 *
 * Size is bounded by the calendar, not by trading: active currencies x bases x company scopes x
 * days. The production-volume benchmark's five currencies, two companies and six years come to
 * about 160,000 rows and build in a few seconds.
 */
final class RateCalendar
{
    public const TABLE = 'currency_rate_days';

    public const STATE_TABLE = 'currency_rate_calendar_state';

    /** The zero key stands for a fact row with no company. See `seriesKeys()`. */
    public const NO_COMPANY = 0;

    /** @var array{fresh: bool, from: ?string, to: ?string}|null in-request memo */
    private ?array $state = null;

    public function __construct(private readonly int $toleranceDays = 31) {}

    public static function make(): self
    {
        return new self((int) config('premier.fx_rate_tolerance_days', 31));
    }

    /**
     * Rebuild the whole calendar from the rate table.
     *
     * Wholesale rather than incrementally, because a rate correction changes every later day of
     * its series until the next step, and working out which days those are is the kind of
     * cleverness that produces a calendar nobody can prove right. The table is small and the
     * rebuild is a few seconds.
     *
     * @return array{rows: int, from: ?string, to: ?string}
     */
    public function rebuild(): array
    {
        $span = $this->span();

        if ($span === null) {
            // No rates at all. Record an empty calendar rather than leaving the state row absent,
            // so a reader learns "built, and there is nothing in it" instead of "never built".
            DB::table(self::TABLE)->delete();
            $this->writeState(0, null, null);
            $this->state = null;

            return ['rows' => 0, 'from' => null, 'to' => null];
        }

        [$from, $to] = $span;
        $converter = new CurrencyConverter($this->toleranceDays);
        $written = 0;

        DB::table(self::TABLE)->delete();

        foreach ($this->seriesKeys() as [$connectionKey, $companyKey, $base, $currency]) {
            $rows = [];
            $companyId = $companyKey === self::NO_COMPANY ? null : $companyKey;

            for ($day = $from; $day <= $to; $day = $day->addDay()) {
                $rate = $converter->rateOn($currency, $base, $day, $companyId, $connectionKey);

                $rows[] = [
                    'connection_key' => $connectionKey,
                    'company_key' => $companyKey,
                    'base_currency_code' => $base,
                    'currency_code' => $currency,
                    'rate_date' => $day->toDateString(),
                    'rate' => $rate === null ? null : (string) $rate->toScale(12, RoundingMode::HalfUp),
                ];

                if (count($rows) >= 2000) {
                    DB::table(self::TABLE)->insert($rows);
                    $written += count($rows);
                    $rows = [];
                }
            }

            if ($rows !== []) {
                DB::table(self::TABLE)->insert($rows);
                $written += count($rows);
            }
        }

        // The whole of it is new. Until the database has looked at it by itself, a minute or more later, it takes the table for
        // an empty one and reads all of it for every amount it converts.
        DB::statement('analyze '.self::TABLE);
        $this->writeState($written, $from, $to);
        $this->state = null;

        return ['rows' => $written, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    /**
     * Whether the calendar still describes the rate table it was built from.
     *
     * False means the fast path must not be used: not because the figures would be unavailable,
     * but because they might be subtly wrong, which is worse.
     */
    public function isFresh(): bool
    {
        return $this->state()['fresh'];
    }

    /**
     * Whether a date range is one the calendar can answer.
     *
     * Dates outside the calendar's span need no rows: before its first day and after its last,
     * the converter has no rate on or inside the tolerance window either, so both engines refuse
     * and a missing join row says exactly that. What the fast path cannot survive is a range that
     * overlaps a span the calendar was never built across — hence the freshness check, not a
     * range check, is what gates it.
     */
    public function covers(DateTimeInterface $from, DateTimeInterface $to): bool
    {
        return $this->isFresh();
    }

    /** @return array{fresh: bool, from: ?string, to: ?string} */
    public function state(): array
    {
        if ($this->state !== null) {
            return $this->state;
        }

        $row = DB::table(self::STATE_TABLE)->where('id', 1)->first();

        if ($row === null) {
            return $this->state = ['fresh' => false, 'from' => null, 'to' => null];
        }

        return $this->state = [
            'fresh' => (string) $row->rate_fingerprint === $this->fingerprint()
                && (int) $row->tolerance_days === $this->toleranceDays,
            'from' => $row->covered_from === null ? null : (string) $row->covered_from,
            'to' => $row->covered_to === null ? null : (string) $row->covered_to,
        ];
    }

    /**
     * Every (account, company scope, base, currency) series the calendar has to hold.
     *
     * A company's own rates are expressed against the currency it keeps its books in, so a real
     * company needs one base. A fact row with no company has no books, and `convert()` falls back
     * to treating the REPORTING currency as the base for it — so the zero key needs a series per
     * base, one for each currency a report might be asked to present in.
     *
     * Each of those is per account. Two Odoo databases maintain their own rate tables, and the
     * zero key would otherwise mean "whichever account's shared series was rebuilt last".
     *
     * @return list<array{0: int, 1: int, 2: string, 3: string}>
     */
    private function seriesKeys(): array
    {
        $currencies = Currency::codes();
        $keys = [];

        foreach (Company::query()->withoutGlobalScopes()->get(['id', 'odoo_connection_id', 'currency_code']) as $company) {
            $base = strtoupper((string) $company->currency_code);

            if (strlen($base) !== 3) {
                continue;
            }

            foreach ($currencies as $currency) {
                $keys[] = [(int) $company->odoo_connection_id, (int) $company->id, $base, $currency];
            }
        }

        foreach ($this->connectionIds() as $connectionId) {
            foreach ($currencies as $base) {
                foreach ($currencies as $currency) {
                    $keys[] = [$connectionId, self::NO_COMPANY, $base, $currency];
                }
            }
        }

        return $keys;
    }

    /**
     * The accounts whose rate tables the calendar covers.
     *
     * Read from the rate table rather than from the connection list, because a connection with
     * no rates needs no calendar rows and an account whose connection row was removed may still
     * have rates the mirror has not been asked to forget.
     *
     * @return list<int>
     */
    private function connectionIds(): array
    {
        return DB::table('currency_rates')
            ->distinct()
            ->orderBy('odoo_connection_id')
            ->pluck('odoo_connection_id')
            ->map(intval(...))
            ->values()
            ->all();
    }

    /**
     * The days worth holding.
     *
     * From the first rate to the last, plus the tolerance window, because the converter keeps
     * using a rate for that long after it was published. Outside those bounds it refuses, and an
     * absent row says the same thing without storing it.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function span(): ?array
    {
        $bounds = DB::table('currency_rates')
            ->selectRaw('min(rate_date) as earliest, max(rate_date) as latest')
            ->first();

        if ($bounds === null || $bounds->earliest === null) {
            return null;
        }

        return [
            CarbonImmutable::parse((string) $bounds->earliest)->startOfDay(),
            CarbonImmutable::parse((string) $bounds->latest)->startOfDay()->addDays($this->toleranceDays),
        ];
    }

    private function fingerprint(): string
    {
        $row = DB::table('currency_rates')
            ->selectRaw('count(*) as rows, coalesce(max(id), 0) as top, max(updated_at) as touched')
            ->first();

        return implode(':', [
            (int) ($row->rows ?? 0),
            (int) ($row->top ?? 0),
            (string) ($row->touched ?? 'never'),
        ]);
    }

    private function writeState(int $rows, ?CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        DB::table(self::STATE_TABLE)->updateOrInsert(['id' => 1], [
            'rate_fingerprint' => $this->fingerprint(),
            'tolerance_days' => $this->toleranceDays,
            'covered_from' => ($from ?? CarbonImmutable::parse('1970-01-01'))->toDateString(),
            'covered_to' => ($to ?? CarbonImmutable::parse('1970-01-01'))->toDateString(),
            'rows_built' => $rows,
            'built_at' => CarbonImmutable::now()->toDateTimeString(),
        ]);
    }
}
