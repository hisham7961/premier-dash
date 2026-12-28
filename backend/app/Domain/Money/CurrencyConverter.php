<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Domain\Support\ReadOnce;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\OdooConnection;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Converts amounts between currencies using the rates mirrored from Odoo.
 *
 * Rules, all of them deliberate:
 *
 *  - Odoo stores a rate as "units of currency X per one unit of the company's base
 *    currency". A conversion between two non-base currencies therefore goes through the
 *    base: X -> base -> Y.
 *  - A pair is priced from whichever end the mirror holds it. A company keeps one base, so its
 *    rate rows all face one way; a conversion asked from the other side used to be refused even
 *    though the rate was there. A stored row is always preferred over an inverted one, so no
 *    figure that resolved before changes — see {@see self::lookup()}.
 *  - A company-specific rate is preferred over the company-independent one, because Odoo
 *    allows per-company rate tables and using the wrong one misstates that company's books.
 *  - The rate used is the latest one dated ON OR BEFORE the requested date. Rates are step
 *    functions, not interpolations.
 *  - If no rate exists within the tolerance window, this throws. It NEVER falls back to 1.0.
 *    The caller reports the KPI as unavailable instead of showing a wrong number.
 *  - Identity conversion (X -> X) returns the amount untouched, without touching the
 *    rate table at all.
 *
 * Rates are read one SERIES at a time, not one date at a time. A multi-currency aggregate
 * converts each (currency, day) group at that day's rate, so a year of daily groups used to
 * issue a year of single-row queries: a cold dashboard spent 1,198 of its 1,251 queries
 * looking up one rate each. The whole series for a (currency, base, company) triple is one
 * query, and the date is resolved in memory by binary search — a step function needs the
 * nearest earlier step, which is what a sorted array gives for free. The table holds at most
 * one row per currency per day per company, so a series is small and bounded by calendar
 * time rather than by transaction volume.
 */
final class CurrencyConverter implements ExchangeRates
{
    /** So many are converted at once to read a rate: one of a weak currency would lose what stands behind the sixth decimal. */
    private const int DIGITS_OF_A_RATE = 12;

    /**
     * In-request memo, keyed by currency|base|company|date. Each entry is the rate and the date
     * of the step it came from, or null where the converter refuses. The step's date is carried
     * because "the rate for that date" is the latest rate published ON OR BEFORE it, which can
     * be up to the tolerance window old — see {@see self::rateAgeOn()}.
     *
     * @var array<string, array{0: BigDecimal, 1: string}|null>
     */
    private array $memo = [];

    /**
     * Loaded rate series, keyed by currency|base|company. Each is a list of
     * [date, rate] ordered by date ascending, which is what the binary search needs.
     *
     * @var array<string, list<array{0: string, 1: BigDecimal}>>
     */
    private array $series = [];

    /**
     * Each company's functional currency, remembered for the life of this instance.
     *
     * The shared cache behind it is a Redis round trip, and `convert()` asked for it once per
     * amount. On a figure folded from tens of thousands of per-day subtotals that was the
     * whole cost of the figure: measured at 114 microseconds a conversion against 5 for the
     * decimal arithmetic it was supposedly doing, which made the customer list's default sort
     * take nine seconds on a two-currency, two-company dataset. A company does not change the
     * currency it keeps its books in between two rows of one query.
     *
     * @var array<int, string|null>
     */
    private array $baseCurrencies = [];

    /**
     * Which Odoo account each company's books live in, remembered for the life of this
     * instance for the same reason its currency is.
     *
     * @var array<int, int|null>
     */
    private array $companyConnections = [];

    /** Resolved once: the only connection there is, where there is only one. */
    private ?int $soleConnection = null;

    private bool $soleConnectionResolved = false;

    public function __construct(
        private readonly int $toleranceDays = 31,
    ) {}

    /** One for a whole page, so that a pair's rates are read once and not again by everything that adds. */
    public static function make(): self
    {
        return ReadOnce::of('exchange rates', static fn (): self => new self((int) config('premier.fx_rate_tolerance_days', 31)));
    }

    /**
     * @throws MissingExchangeRateException
     */
    public function convert(
        Money $money,
        string $toCurrency,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?string $baseCurrency = null,
        ?int $connectionId = null,
    ): Money {
        $toCurrency = strtoupper($toCurrency);

        if ($money->currency === $toCurrency) {
            return $money;
        }

        if ($money->isZero()) {
            // Zero is zero in any currency; no rate lookup required.
            return Money::zero($toCurrency);
        }

        $date = CarbonImmutable::parse($onDate)->startOfDay();
        $base = strtoupper($baseCurrency ?? $this->baseCurrencyFor($companyId) ?? $toCurrency);
        $connectionId = $this->connectionFor($companyId, $connectionId);

        // from -> base
        $inBase = $money->currency === $base
            ? $money->amount
            : $money->amount->dividedBy(
                $this->rate($money->currency, $base, $date, $companyId, $connectionId),
                Money::SCALE + 6,
                RoundingMode::HalfUp,
            );

        // base -> to
        $converted = $toCurrency === $base
            ? $inBase
            : $inBase->multipliedBy($this->rate($toCurrency, $base, $date, $companyId, $connectionId));

        return Money::of($converted->toScale(Money::SCALE, RoundingMode::HalfUp), $toCurrency);
    }

    /**
     * What one of a currency is in another, to multiply many amounts by: with eighteen decimals, so that an amount times
     * the rate is what {@see self::convert()} makes of the amount. One converted unit has six and is no rate.
     *
     * @throws MissingExchangeRateException
     */
    public function rateBetween(string $from, string $to, DateTimeInterface $onDate, ?int $companyId = null, ?int $connectionId = null): BigDecimal
    {
        return $this->convert(Money::of('1'.str_repeat('0', self::DIGITS_OF_A_RATE), $from), $to, $onDate, $companyId, null, $connectionId)->amount->withPointMovedLeft(self::DIGITS_OF_A_RATE)->strippedOfTrailingZeros();
    }

    /** A rate to read and never to count with: six decimals, and of a weak currency six digits that say something. */
    public static function rateToRead(BigDecimal|string $rate): string
    {
        $rate = BigDecimal::of($rate);
        $nothing = $rate->isZero() ? 0 : $rate->getScale() - strlen((string) $rate->getUnscaledValue()->abs());

        return (string) $rate->toScale(6 + max(0, $nothing), RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }

    /**
     * Of the companies in Odoo that keep the books of one company, the one whose table of rates holds: the first
     * where all of them stand in one account, and none where two accounts keep two tables for the same days.
     *
     * @param  list<int>  $companyIds
     */
    public function whoseRates(array $companyIds): ?int
    {
        return count(array_unique(array_map(fn (int $one): ?int => $this->connectionFor($one, null), $companyIds))) === 1 ? $companyIds[0] : null;
    }

    /**
     * Whether one table of rates answers: that of the company named, or without one the only table there is. A figure
     * that belongs to somebody is never turned at a rate that may be of another account.
     */
    public function hasOneTableFor(?int $companyId): bool
    {
        return $companyId !== null || $this->connectionFor(null, null) !== null || OdooConnection::query()->doesntExist();
    }

    /**
     * The same as {@see self::convert()}, and refused as well where nobody can say whose rates are meant.
     *
     * @throws MissingExchangeRateException
     */
    public function convertAtOneTable(Money $money, string $toCurrency, DateTimeInterface $onDate, ?int $companyId): Money
    {
        if ($money->currency !== strtoupper($toCurrency) && ! $money->isZero() && ! $this->hasOneTableFor($companyId)) {
            throw new MissingExchangeRateException($money->currency, strtoupper($toCurrency), CarbonImmutable::parse($onDate)->toDateString());
        }

        return $this->convert($money, $toCurrency, $onDate, $companyId);
    }

    /**
     * Convenience for the common case: a raw database value plus its currency.
     *
     * @throws MissingExchangeRateException
     */
    public function convertRaw(
        string $amount,
        string $fromCurrency,
        string $toCurrency,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?int $connectionId = null,
    ): Money {
        return $this->convert(Money::of($amount, $fromCurrency), $toCurrency, $onDate, $companyId, null, $connectionId);
    }

    /**
     * True when a conversion would succeed. Lets a caller check before building a whole
     * aggregate, so a missing rate becomes a clean "unavailable" rather than an exception
     * halfway through a report.
     */
    public function canConvert(
        string $from,
        string $to,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?int $connectionId = null,
    ): bool {
        if (strtoupper($from) === strtoupper($to)) {
            return true;
        }

        try {
            $this->convert(Money::of('1', $from), $to, $onDate, $companyId, null, $connectionId);

            return true;
        } catch (MissingExchangeRateException) {
            return false;
        }
    }

    /**
     * The rate this converter would use, or null where it would refuse.
     *
     * The public form of the private rule below, and the only way anything else is allowed to
     * learn which rate applies on a day. `RateCalendar` builds the database's rate join out of
     * this method, so the figures a SQL aggregate produces and the figures `convert()` produces
     * cannot disagree about WHICH rate governs — there is one answer to that question and one
     * piece of code that gives it. A second implementation in SQL would be a second rate policy
     * with a shared name.
     */
    public function rateOn(
        string $currency,
        string $base,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?int $connectionId = null,
    ): ?BigDecimal {
        return $this->resolve(
            strtoupper($currency),
            strtoupper($base),
            $onDate instanceof CarbonImmutable ? $onDate : CarbonImmutable::parse($onDate),
            $companyId,
            $this->connectionFor($companyId, $connectionId),
        );
    }

    /**
     * How many days old the rate this converter would use is, or null where it would refuse.
     *
     * The window this answers for is the one `convert()` and `rateOn()` already work inside, and
     * nowhere a reader can see says so: the rate "for" a date is the latest rate published ON OR
     * BEFORE it, carried forward for up to `premier.fx_rate_tolerance_days` — 31 days by default
     * — after which the figure is withheld rather than converted. That is the right rule: it is
     * how Odoo resolves a rate too, and refusing instead would put a blank tile where a
     * defensible number belongs. But a figure converted at a rate published four weeks earlier
     * and one converted at the day's own rate were indistinguishable in every channel the owner
     * has, including the payload. Zero means the rate was published on the date asked for.
     *
     * @see self::conversionAgeDays() for the age of a whole conversion, which has two legs.
     */
    public function rateAgeOn(
        string $currency,
        string $base,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?int $connectionId = null,
    ): ?int {
        $date = ($onDate instanceof CarbonImmutable ? $onDate : CarbonImmutable::parse($onDate))->startOfDay();

        $step = $this->resolveStep(
            strtoupper($currency),
            strtoupper($base),
            $date,
            $companyId,
            $this->connectionFor($companyId, $connectionId),
        );

        return match (true) {
            $step === null => null,
            // Nearly every amount meets the rate of its own day, and there is nothing to count then.
            $step[1] === $date->toDateString() => 0,
            // Between two days of the calendar, wherever the clock stands that the day was asked by.
            default => (int) CarbonImmutable::parse($step[1])->startOfDay()->diffInDays(CarbonImmutable::parse($date->toDateString())),
        };
    }

    /**
     * The age of the OLDEST rate a `convert()` of this pair on this date would use.
     *
     * A conversion between two currencies neither of which is the base goes through the base —
     * from -> base -> to — so it uses two published rates, and the figure is only as fresh as
     * the staler of them. This follows exactly the legs `convert()` takes, including its rules
     * for which base and which account answer, so the two cannot disagree about what was used.
     *
     * Null where the conversion would be refused; zero where nothing had to be converted, or
     * where every rate used was published on the date itself.
     */
    public function conversionAgeDays(
        string $from,
        string $to,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?string $baseCurrency = null,
        ?int $connectionId = null,
    ): ?int {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return 0;
        }

        $base = strtoupper($baseCurrency ?? $this->baseCurrencyFor($companyId) ?? $to);
        $ages = [];

        foreach ([$from, $to] as $leg) {
            if ($leg === $base) {
                continue;
            }

            $age = $this->rateAgeOn($leg, $base, $onDate, $companyId, $connectionId);

            if ($age === null) {
                return null;
            }

            $ages[] = $age;
        }

        return $ages === [] ? 0 : max($ages);
    }

    /**
     * The published rates a `convert()` of this pair on this date uses, in the order it uses them.
     *
     * For a figure that has to be worked out again by somebody else. The amount is divided by the
     * rate of its own currency and multiplied by the rate of the other, each against the base; where
     * one of the two is the base there is one step. The same legs, base and account as `convert()`,
     * so a working can never name a rate its figure was not made with.
     *
     * Null where the conversion would be refused, and empty where nothing has to be converted.
     *
     * @return list<array{does: string, currency: string, per: string, rate: string, published_on: string}>|null
     */
    public function legs(
        string $from,
        string $to,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?string $baseCurrency = null,
        ?int $connectionId = null,
    ): ?array {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return [];
        }

        $date = CarbonImmutable::parse($onDate)->startOfDay();
        $base = strtoupper($baseCurrency ?? $this->baseCurrencyFor($companyId) ?? $to);
        $connectionId = $this->connectionFor($companyId, $connectionId);
        $legs = [];

        foreach ([['divides', $from], ['multiplies', $to]] as [$does, $currency]) {
            if ($currency === $base) {
                continue;
            }

            $step = $this->resolveStep($currency, $base, $date, $companyId, $connectionId);

            if ($step === null) {
                return null;
            }

            $legs[] = [
                'does' => $does,
                'currency' => $currency,
                'per' => $base,
                'rate' => (string) $step[0],
                'published_on' => $step[1],
            ];
        }

        return $legs;
    }

    public function whereTheyAreFrom(): ?array
    {
        return null;
    }

    /** The Odoo account whose rates serve what belongs to no book: the only one there is, or none where there are several. */
    public function soleAccount(): ?int
    {
        return $this->connectionFor(null, null);
    }

    /**
     * Which Odoo account's rate table answers this conversion.
     *
     * Two databases publish their own series for the same currency pair, at rates maintained
     * by different people, and a row shared across the companies of one database names no
     * company — so a lookup that filters on currency, company and date alone reads both
     * accounts' rows and takes whichever sorted first. V3 §4 calls that exposure; for money it
     * is also simply the wrong number.
     *
     * Callers almost never have to pass the connection, because a company already determines
     * it: a company belongs to exactly one account. An explicit argument wins where there is
     * one, a company answers it where there is no explicit argument, and where there is
     * neither — a conversion with no company at all, which is how a reporting-currency total
     * with no books behind it is computed — the single installed connection answers it. Only
     * an installation with several connections AND a conversion with no company and no
     * explicit connection falls back to reading every account's shared series, which is the
     * behaviour this method replaced and is reported by `DataQuality` rather than guessed at.
     */
    private function connectionFor(?int $companyId, ?int $connectionId): ?int
    {
        if ($connectionId !== null) {
            return $connectionId;
        }

        if ($companyId !== null) {
            if (! array_key_exists($companyId, $this->companyConnections)) {
                $this->companyConnections[$companyId] = Company::query()
                    ->withoutGlobalScopes()
                    ->whereKey($companyId)
                    ->value('odoo_connection_id');

                $this->companyConnections[$companyId] = $this->companyConnections[$companyId] === null
                    ? null
                    : (int) $this->companyConnections[$companyId];
            }

            if ($this->companyConnections[$companyId] !== null) {
                return $this->companyConnections[$companyId];
            }
        }

        if (! $this->soleConnectionResolved) {
            $this->soleConnectionResolved = true;

            $ids = OdooConnection::query()->orderBy('id')->limit(2)->pluck('id')->all();
            $this->soleConnection = count($ids) === 1 ? (int) $ids[0] : null;
        }

        return $this->soleConnection;
    }

    /**
     * Rate expressing "how many units of $currency per one unit of $base", on or before
     * $date, preferring a company-specific row.
     *
     * @throws MissingExchangeRateException
     */
    private function rate(string $currency, string $base, CarbonImmutable $date, ?int $companyId, ?int $connectionId = null): BigDecimal
    {
        $currency = strtoupper($currency);
        $rate = $this->resolve($currency, $base, $date, $companyId, $connectionId);

        if ($rate === null) {
            throw new MissingExchangeRateException($currency, $base, $date->toDateString(), $companyId);
        }

        return $rate;
    }

    /**
     * Which rate governs, and whether there is one at all.
     *
     * Null is the refusal: no rate on or before the date inside the tolerance window, or one
     * that is zero or negative. The caller decides what a refusal means — `rate()` throws,
     * `rateOn()` reports it, and the calendar records it — but only this method decides it.
     */
    private function resolve(string $currency, string $base, CarbonImmutable $date, ?int $companyId, ?int $connectionId = null): ?BigDecimal
    {
        $step = $this->resolveStep($currency, $base, $date, $companyId, $connectionId);

        return $step === null ? null : $step[0];
    }

    /**
     * The governing rate together with the date of the step it came from.
     *
     * Same decision as {@see self::resolve()}, which is a thin reading of this; the date is
     * what lets a caller say how old the rate it used is, and nothing else reads it.
     *
     * @return array{0: BigDecimal, 1: string}|null
     */
    private function resolveStep(string $currency, string $base, CarbonImmutable $date, ?int $companyId, ?int $connectionId = null): ?array
    {
        if ($currency === $base) {
            // An identity conversion uses no published rate at all, so its step is the day
            // itself: zero days old, which is true and is not a rate.
            return [BigDecimal::one(), $date->toDateString()];
        }

        $key = "{$currency}|{$base}|".($companyId ?? 'any').'|'.($connectionId ?? 'any').'|'.$date->toDateString();

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        $step = $this->lookup($currency, $base, $date, $companyId, $connectionId);

        if ($step === null || $step[0]->isZero() || $step[0]->isNegative()) {
            return $this->memo[$key] = null;
        }

        return $this->memo[$key] = $step;
    }

    /**
     * The rate for a pair, from whichever end the mirror holds it.
     *
     * Four attempts, in this order, and the order is the whole of the rule:
     *
     *   1. the company's own table, this pair as asked
     *   2. the company's own table, the pair the other way round, inverted
     *   3. the shared table, this pair as asked
     *   4. the shared table, the pair the other way round, inverted
     *
     * **Direct before reciprocal at each level, and company before shared.** Odoo gives a company
     * exactly one base currency, so its rate rows are all expressed against that base — which
     * means a company that keeps its books in dirhams has `(KWD, base AED)` rows while a
     * company on dinars has `(AED, base KWD)` rows, and a conversion asked from the other side
     * found nothing. `res.currency.rate.company_id` defaults to the active company, so on most
     * databases both rows exist and the question never arises; on a database whose rate rows
     * carry no company, only the lowest-numbered company's base has rows at all, and every
     * finance figure for every other company goes `unavailable` in any combined reporting
     * currency.
     *
     * The ordering makes this strictly additive: every pair that resolved before resolves to the
     * same digits, because a direct row is still preferred over an inverted one at the same
     * level. Only a pair that used to be refused can now answer. That matters more than it
     * sounds — `1 / 12` is `0.083333333333` at twelve places, so an inverted rate preferred over
     * an exact direct one would move figures by a few parts in 10^12 for no reason at all.
     *
     * Note what this does NOT do: it does not read the stored `inverse_rate` column. That column
     * is written by the sync and would be a second rounding policy for the same question. The
     * inverse is computed here, at the same twelve places and the same half-up rule the rest of
     * this class uses, so there is one answer to "what is the reciprocal of this rate".
     *
     * @return array{0: BigDecimal, 1: string}|null the rate and the date of the step it came from
     */
    private function lookup(string $currency, string $base, CarbonImmutable $date, ?int $companyId, ?int $connectionId = null): ?array
    {
        $on = $date->toDateString();
        $earliest = $date->subDays($this->toleranceDays)->toDateString();

        $scopes = $companyId !== null ? [$companyId, null] : [null];

        foreach ($scopes as $scope) {
            $direct = $this->stepAt($this->series($currency, $base, $scope, $connectionId), $on, $earliest);

            if ($direct !== null) {
                return [$direct[1], $direct[0]];
            }

            $inverse = $this->stepAt($this->series($base, $currency, $scope, $connectionId), $on, $earliest);
            $reciprocal = $this->reciprocalOf($inverse === null ? null : $inverse[1]);

            if ($reciprocal !== null) {
                // The inverted row's own date: reading a rate from the other end does not make
                // it any fresher than the day it was published.
                return [$reciprocal, (string) $inverse[0]];
            }
        }

        return null;
    }

    /**
     * One over a rate, or null where there is no such thing.
     *
     * The refusal rules do not change by being read from the other end: a zero rate has no
     * inverse and a negative one would flip the sign of every figure it touched, so both are
     * refused here exactly as `resolve()` refuses them in the direct direction. Returning
     * `1 / -0.12` would turn a synchronisation defect into a plausible-looking rate.
     */
    private function reciprocalOf(?BigDecimal $rate): ?BigDecimal
    {
        if ($rate === null || $rate->isZero() || $rate->isNegative()) {
            return null;
        }

        return BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp);
    }

    /**
     * The rate in force on $on: the latest step dated on or before it, provided that step is
     * not older than the tolerance window. A rate from two years ago is not a rate for today.
     *
     * @param  list<array{0: string, 1: BigDecimal}>  $series
     * @return array{0: string, 1: BigDecimal}|null the step's own date and its rate
     */
    private function stepAt(array $series, string $on, string $earliest): ?array
    {
        $low = 0;
        $high = count($series) - 1;
        $found = null;

        while ($low <= $high) {
            $mid = intdiv($low + $high, 2);

            if ($series[$mid][0] <= $on) {
                $found = $series[$mid];
                $low = $mid + 1;
            } else {
                $high = $mid - 1;
            }
        }

        return $found !== null && $found[0] >= $earliest ? $found : null;
    }

    /**
     * Every rate stored for one (currency, base, company) triple, oldest first.
     *
     * @return list<array{0: string, 1: BigDecimal}>
     */
    private function series(string $currency, string $base, ?int $companyId, ?int $connectionId = null): array
    {
        $key = "{$currency}|{$base}|".($companyId ?? 'any').'|'.($connectionId ?? 'any');

        if (array_key_exists($key, $this->series)) {
            return $this->series[$key];
        }

        // Plain rows and not models: six years of days are two thousand of them, and giving each a date
        // object took a hundred times as long as reading them.
        $rows = CurrencyRate::query()
            ->where('currency_code', $currency)
            ->where('base_currency_code', $base)
            ->when(
                $companyId === null,
                fn ($q) => $q->whereNull('company_id'),
                fn ($q) => $q->where('company_id', $companyId),
            )
            ->when($connectionId !== null, fn ($q) => $q->where('odoo_connection_id', $connectionId))
            ->orderBy('rate_date')
            ->orderBy('id')
            ->toBase()
            ->get(['rate_date', 'rate']);

        $series = [];

        foreach ($rows as $row) {
            $date = (string) $row->rate_date;

            // One row per date, by the table's own unique key. Taking the last of a date
            // keeps the behaviour the single-row query had if that key is ever relaxed.
            $series[$date] = [$date, BigDecimal::of((string) $row->rate)];
        }

        ksort($series);

        return $this->series[$key] = array_values($series);
    }

    private function baseCurrencyFor(?int $companyId): ?string
    {
        if ($companyId === null) {
            return null;
        }

        if (array_key_exists($companyId, $this->baseCurrencies)) {
            return $this->baseCurrencies[$companyId];
        }

        return $this->baseCurrencies[$companyId] = Cache::remember(
            "company_base_currency:{$companyId}",
            now()->addMinutes(30),
            fn () => Company::query()->whereKey($companyId)->value('currency_code'),
        );
    }
}
