<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Currency;
use App\Models\CurrencyRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The conversion corpus: one fixture and one list of cases, shared by every engine that
 * claims to convert money.
 *
 * `CurrencyConverter` is the authoritative engine, and its arithmetic is the definition of a
 * correct figure in this application. Any faster path — an aggregate that converts in SQL, a
 * precomputed conversion fact, a cache — is only allowed to exist if it returns the same
 * digits. "Same digits" is not a thing one can reason about convincingly in a design
 * document, so it is written down here as cases instead, and both engines are run against
 * them.
 *
 * The expected values are hand-calculated, not captured from the engine. Capturing them
 * would make the suite agree with whatever the converter does today, including a defect;
 * the point is to agree with the arithmetic the converter is supposed to perform. The
 * working for each is in the case's `why`.
 *
 * The rates below are a fixture, not business data. They are chosen so that most results
 * are exact, and so that the handful that are not land on a rounding boundary on purpose.
 */
final class ConversionCorpus
{
    /** Tolerance the corpus assumes; `premier.fx_rate_tolerance_days` default. */
    public const TOLERANCE_DAYS = 31;

    /**
     * Rates, as Odoo records them: units of `currency` per one unit of `base`.
     *
     * @return list<array{currency: string, base: string, company: ?string, date: string, rate: string}>
     */
    public static function rates(): array
    {
        return [
            // Company-independent table, base KWD (the first company's currency). Rates are
            // published monthly, which is not decoration: the tolerance window is 31 days, so
            // a rate published once a quarter would leave two months of every quarter with no
            // applicable rate and no convertible figure. The cases below depend on a rate
            // being in force on each date they name.
            ['currency' => 'SAR', 'base' => 'KWD', 'company' => null, 'date' => '2025-01-01', 'rate' => '12.000000000000'],
            ['currency' => 'SAR', 'base' => 'KWD', 'company' => null, 'date' => '2025-02-01', 'rate' => '12.000000000000'],
            ['currency' => 'SAR', 'base' => 'KWD', 'company' => null, 'date' => '2025-03-01', 'rate' => '12.000000000000'],
            ['currency' => 'SAR', 'base' => 'KWD', 'company' => null, 'date' => '2025-04-01', 'rate' => '12.000000000000'],
            ['currency' => 'SAR', 'base' => 'KWD', 'company' => null, 'date' => '2025-05-01', 'rate' => '12.000000000000'],
            // The step the historical cases turn on.
            ['currency' => 'SAR', 'base' => 'KWD', 'company' => null, 'date' => '2025-06-01', 'rate' => '12.500000000000'],
            ['currency' => 'SAR', 'base' => 'KWD', 'company' => null, 'date' => '2025-07-01', 'rate' => '12.500000000000'],

            ['currency' => 'USD', 'base' => 'KWD', 'company' => null, 'date' => '2025-01-01', 'rate' => '3.250000000000'],
            ['currency' => 'USD', 'base' => 'KWD', 'company' => null, 'date' => '2025-03-01', 'rate' => '3.250000000000'],

            ['currency' => 'AED', 'base' => 'KWD', 'company' => null, 'date' => '2025-01-01', 'rate' => '12.000000000000'],
            ['currency' => 'AED', 'base' => 'KWD', 'company' => null, 'date' => '2025-03-01', 'rate' => '12.000000000000'],

            // The euro is published ONCE, and never again. The two tolerance cases measure the
            // last day that rate still governs and the first day it does not.
            ['currency' => 'EUR', 'base' => 'KWD', 'company' => null, 'date' => '2025-01-01', 'rate' => '3.000000000000'],

            // Rates that must never be used, whatever a caller asks for.
            ['currency' => 'JOD', 'base' => 'KWD', 'company' => null, 'date' => '2025-03-01', 'rate' => '0.000000000000'],
            ['currency' => 'BHD', 'base' => 'KWD', 'company' => null, 'date' => '2025-03-01', 'rate' => '-0.120000000000'],

            // The first company keeps its own dollar rate. It differs from the shared one on
            // purpose: a company with its own rate table must not be converted at another
            // company's rate, and the paired cases prove the preference by the figure.
            ['currency' => 'USD', 'base' => 'KWD', 'company' => 'first', 'date' => '2025-01-01', 'rate' => '3.300000000000'],
            ['currency' => 'USD', 'base' => 'KWD', 'company' => 'first', 'date' => '2025-03-01', 'rate' => '3.300000000000'],

            // The second company keeps its books in dirhams, so ITS rate table is expressed
            // against the dirham. These rows must carry its company id: the table's unique key
            // is (currency, company, date) and does not mention the base, because Odoo gives a
            // company exactly one base currency and therefore one base per rate row. Two bases
            // for one currency on one date in one company scope cannot be stored, and must not
            // be, or the two would silently overwrite each other on the next sync.
            ['currency' => 'KWD', 'base' => 'AED', 'company' => 'second', 'date' => '2025-03-01', 'rate' => '0.083333333333'],
            ['currency' => 'SAR', 'base' => 'AED', 'company' => 'second', 'date' => '2025-03-01', 'rate' => '1.020000000000'],
            ['currency' => 'USD', 'base' => 'AED', 'company' => 'second', 'date' => '2025-03-01', 'rate' => '0.272300000000'],

            // A pair the mirror holds from ONE end only: four dirhams per euro, shared, and no
            // euro row against the dirham anywhere. The second company keeps its books in
            // dirhams, so a euro figure on its ledger asks for "euros per dirham" — the pair this
            // row expresses, written the other way round.
            //
            // This is the configuration a database whose `res.currency.rate` rows carry no
            // company is permanently in: only the lowest-numbered company's base has rows, and
            // every other company's base is reachable from nothing. The rate is there; the
            // converter simply would not read it from that side, and every finance figure for
            // that company went `unavailable` in any other reporting currency.
            //
            // 2025-04-01 rather than 2025-03-01 on purpose: the rate table's unique key is
            // (connection, currency, company scope, date) and does not mention the base, so an
            // AED row against KWD and an AED row against EUR cannot share a date in the shared
            // scope. That constraint is Odoo's shape, not an accident, and the corpus has to
            // live inside it.
            ['currency' => 'AED', 'base' => 'EUR', 'company' => null, 'date' => '2025-04-01', 'rate' => '4.000000000000'],
        ];
    }

    /**
     * Plant the fixture. `$companies` maps the corpus's symbolic company names to real ids.
     *
     * @param  array{first: int, second: int}  $companies
     */
    public static function seed(int $connectionId, array $companies): void
    {
        // The corpus names a few currencies the shared test fixture does not, and
        // presentation reads a currency's own precision from this table.
        foreach ([['JOD', 3], ['BHD', 3], ['OMR', 3]] as [$code, $decimals]) {
            Currency::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'symbol' => $code, 'decimal_places' => $decimals, 'is_active' => true],
            );
        }

        foreach (self::rates() as $rate) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $connectionId,
                'currency_code' => $rate['currency'],
                'company_id' => $rate['company'] === null ? null : $companies[$rate['company']],
                'base_currency_code' => $rate['base'],
                'rate_date' => $rate['date'],
                'rate' => $rate['rate'],
                // A zero rate has no inverse. The column is not read by the converter, and a
                // rate of zero is refused before anything divides by it, but the column is
                // NOT NULL so it needs a value.
                'inverse_rate' => BigDecimal::of($rate['rate'])->isZero()
                    ? '0.000000000000'
                    : (string) BigDecimal::one()->dividedBy($rate['rate'], 12, RoundingMode::HalfUp),
                'source' => 'test',
            ]);
        }
    }

    /**
     * One amount, one conversion, one expected figure.
     *
     * `expect` is the exact decimal the engine must hold internally, at Money::SCALE. It is
     * NOT the presented figure: rounding to a currency's own precision happens once, at the
     * edge, and `present` pins that separately where the case is about precision.
     * `expect === null` means the conversion must be refused rather than guessed.
     *
     * @return array<string, array{amount: string, from: string, to: string, date: string, company: ?string, base: ?string, expect: ?string, present: ?string, condition: string, why: string}>
     */
    public static function cases(): array
    {
        $case = static fn (array $c): array => $c + [
            'company' => 'first',
            'base' => null,
            'expect' => null,
            'present' => null,
            // Whether the aggregate can be asked this case at all. False for the one case that
            // overrides the base currency, which only the converter's own API accepts.
            'engine' => true,
        ];

        return [
            'same currency is returned untouched' => $case([
                'amount' => '1234.567', 'from' => 'KWD', 'to' => 'KWD', 'date' => '2025-03-15',
                'expect' => '1234.567000',
                'condition' => 'same-currency conversion',
                'why' => 'Identity short-circuits before any rate lookup, and must not re-round: '
                    .'the amount is returned as Money built it, at scale 6.',
            ]),

            'same currency needs no rate at all' => $case([
                'amount' => '500', 'from' => 'OMR', 'to' => 'OMR', 'date' => '2025-03-15',
                'expect' => '500.000000',
                'condition' => 'same-currency conversion',
                'why' => 'OMR has no rate anywhere in the fixture. Identity must still succeed, '
                    .'which proves the short-circuit happens before the table is consulted.',
            ]),

            'a non-base currency converts into the base' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'KWD', 'date' => '2025-03-15',
                'expect' => '100.000000',
                'condition' => 'cross-currency conversion',
                'why' => 'Odoo stores "SAR per one KWD", so SAR -> KWD divides: 1200 / 12 = 100.',
            ]),

            'the base currency converts out to a non-base one' => $case([
                'amount' => '100', 'from' => 'KWD', 'to' => 'SAR', 'date' => '2025-03-15',
                'expect' => '1200.000000',
                'condition' => 'conversion direction',
                'why' => 'The other direction multiplies: 100 x 12 = 1200. Dividing here would '
                    .'give 8.33, which is the single commonest way to get this backwards.',
            ]),

            'two non-base currencies go through the base' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'USD', 'date' => '2025-03-15',
                'expect' => '330.000000',
                'condition' => 'cross-currency conversion',
                'why' => '1200 SAR / 12 = 100 KWD, then 100 x 3.3 = 330 USD. 3.3 is the FIRST '
                    .'company\'s own dollar rate, not the shared 3.25.',
            ]),

            'a company without its own rate falls back to the shared one' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'USD', 'date' => '2025-03-15',
                'company' => 'second', 'base' => 'KWD',
                'expect' => '325.000000',
                // The only case that overrides the base, which is a thing `convert()` can be
                // asked to do and an aggregate cannot: a fact row's base is its company's own
                // functional currency, read from the company. Nothing in the application passes
                // the override — `SqlConversionEquivalenceTest` asserts that it stays that way —
                // so the database path is not expected to answer this one.
                'engine' => false,
                'condition' => 'company-specific rates',
                'why' => 'Identical amount, date and base as the case above; only the company '
                    .'differs. The second company has no dollar rate of its own, so the shared '
                    .'3.25 applies: 100 x 3.25 = 325. The five-dinar difference between these '
                    .'two cases IS the company-preference rule.',
            ]),

            'a pair is priced from whichever end the mirror holds it' => $case([
                'amount' => '100', 'from' => 'EUR', 'to' => 'AED', 'date' => '2025-04-15',
                'company' => 'second',
                'expect' => '400.000000',
                'condition' => 'reciprocal rate series',
                'why' => 'The second company books in dirhams, so this asks for "euros per '
                    .'dirham". The mirror holds the pair the other way round — 4 dirhams per euro, '
                    .'shared, on 2025-04-01 — and nothing holds it as asked. Inverted that is '
                    .'0.25, and 100 / 0.25 = 400: one hundred euros IS four hundred dirhams. '
                    .'Before the reciprocal arm this was refused with missing_exchange_rate, and '
                    .'so was every ledger figure on that company read in any other currency.',
            ]),

            'the same pair, asked the way the mirror holds it, is unchanged' => $case([
                'amount' => '400', 'from' => 'AED', 'to' => 'EUR', 'date' => '2025-04-15',
                'company' => 'second',
                'expect' => '100.000000',
                'condition' => 'reciprocal rate series',
                'why' => 'The control for the case above, and the direction that already worked: '
                    .'the second company\'s base IS the dirham, so this multiplies by "euros per '
                    .'dirham" — reached by the same inversion. 400 x 0.25 = 100. Asserted so the '
                    .'reciprocal arm cannot be made to pass by inverting in both directions.',
            ]),

            'a direct rate still wins over an inverted one' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'KWD', 'date' => '2025-03-15',
                'company' => 'second', 'base' => 'KWD',
                'engine' => false,
                'expect' => '100.000000',
                'condition' => 'reciprocal rate series',
                'why' => 'The shared table holds SAR against KWD directly at 12, exactly. The '
                    .'second company also holds KWD against AED, whose inversion is '
                    .'12.000000000048 — not 12. If the reciprocal arm were tried before the '
                    .'direct row, or at a level above it, this figure would move in the twelfth '
                    .'place for no reason. 1200 / 12 = 100 exactly, and it has to stay exact.',
            ]),

            'a historical date uses the rate in force then' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'KWD', 'date' => '2025-07-15',
                'expect' => '96.000000',
                'condition' => 'historical document dates',
                'why' => 'The 2025-06-01 step raised the rate to 12.5, so 1200 / 12.5 = 96. '
                    .'Converting this at today\'s rate instead would report 100.',
            ]),

            'the step applies from its own date inclusive' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'KWD', 'date' => '2025-06-01',
                'expect' => '96.000000',
                'condition' => 'rate selection',
                'why' => 'On or before, not strictly before: the 2025-06-01 rate governs '
                    .'2025-06-01 itself.',
            ]),

            'the day before a step still uses the older rate' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'KWD', 'date' => '2025-05-31',
                'expect' => '100.000000',
                'condition' => 'rate selection',
                'why' => 'A rate is a step function, never an interpolation. 2025-05-31 is '
                    .'still 12.0, one day before 12.5.',
            ]),

            'a rate at the edge of the tolerance window is used' => $case([
                'amount' => '300', 'from' => 'EUR', 'to' => 'KWD', 'date' => '2025-02-01',
                'expect' => '100.000000',
                'condition' => 'applicable fallback tolerance',
                'why' => 'The only euro rate is 2025-01-01, exactly 31 days earlier, which is '
                    .'the last day the 31-day window accepts: 300 / 3 = 100.',
            ]),

            'a rate one day past the tolerance window is refused' => $case([
                'amount' => '300', 'from' => 'EUR', 'to' => 'KWD', 'date' => '2025-02-02',
                'expect' => null,
                'condition' => 'applicable fallback tolerance',
                'why' => '32 days. One day past the window and the figure becomes unavailable '
                    .'rather than stale. A rate from last year is not a rate for today.',
            ]),

            'a currency with no rate at all is refused' => $case([
                'amount' => '100', 'from' => 'OMR', 'to' => 'KWD', 'date' => '2025-03-15',
                'expect' => null,
                'condition' => 'missing rates',
                'why' => 'Never parity. Treating a missing rate as 1.0 would report 100 Omani '
                    .'rials as 100 Kuwaiti dinars, an eightfold overstatement, as a fact.',
            ]),

            'a zero rate is refused rather than divided by' => $case([
                'amount' => '100', 'from' => 'JOD', 'to' => 'KWD', 'date' => '2025-03-15',
                'expect' => null,
                'condition' => 'invalid rates',
                'why' => 'A zero rate is a synchronisation defect, not a rate. It must be '
                    .'refused before any division sees it.',
            ]),

            'a negative rate is refused' => $case([
                'amount' => '100', 'from' => 'BHD', 'to' => 'KWD', 'date' => '2025-03-15',
                'expect' => null,
                'condition' => 'invalid rates',
                'why' => 'A negative rate would silently flip the sign of a figure, turning '
                    .'revenue into a loss.',
            ]),

            'zero converts without a rate' => $case([
                'amount' => '0', 'from' => 'OMR', 'to' => 'KWD', 'date' => '2025-03-15',
                'expect' => '0.000000',
                'condition' => 'missing rates',
                'why' => 'Zero is zero in every currency, so it short-circuits even for a '
                    .'currency with no rate. This is the one case where an absent rate is not '
                    .'a refusal, and a faster path that refuses it would wrongly blank out '
                    .'every period with no trade in a currency.',
            ]),

            'a credit note keeps its sign through conversion' => $case([
                'amount' => '-1200', 'from' => 'SAR', 'to' => 'KWD', 'date' => '2025-03-15',
                'expect' => '-100.000000',
                'condition' => 'credit notes and negative values',
                'why' => '-1200 / 12 = -100. A refund converted as a positive would inflate '
                    .'revenue by twice the refund.',
            ]),

            'a negative amount rounds away from zero, as a positive one does' => $case([
                'amount' => '-0.151515', 'from' => 'KWD', 'to' => 'USD', 'date' => '2025-03-15',
                'expect' => '-0.500000',
                'condition' => 'rounding boundaries',
                'why' => '-0.151515 x 3.3 = -0.4999995 exactly: a tie at the sixth decimal. '
                    .'HALF UP means away from zero, so -0.500000, not -0.499999. Half-even '
                    .'would give -0.500000 here too, but half-down and truncation would not.',
            ]),

            'a tie at the sixth decimal rounds up' => $case([
                'amount' => '0.151515', 'from' => 'KWD', 'to' => 'USD', 'date' => '2025-03-15',
                'expect' => '0.500000',
                'condition' => 'rounding boundaries',
                'why' => '0.151515 x 3.3 = 0.4999995 exactly. The tie must resolve upward. '
                    .'This is the case a SQL path is most likely to get wrong, because it is '
                    .'the one that double-rounding changes.',
            ]),

            'a repeating quotient is held to six decimals and presented at three' => $case([
                'amount' => '100', 'from' => 'USD', 'to' => 'KWD', 'date' => '2025-03-15',
                'expect' => '30.303030',
                'present' => '30.303',
                'condition' => 'currency precision and KWD three decimals',
                'why' => '100 / 3.3 = 30.3030303... carried to twelve decimals, held at six, '
                    .'and presented at the three the dinar actually has. The intermediate is '
                    .'never rounded to three: doing that per row and then summing is how a '
                    .'total drifts from the sum of its parts.',
            ]),

            'the same amount reaches the same figure by either base' => $case([
                'amount' => '1200', 'from' => 'AED', 'to' => 'KWD', 'date' => '2025-03-15',
                'company' => 'second',
                'expect' => '100.000000',
                'condition' => 'company currency versus transaction currency',
                'why' => 'For the second company the dirham IS the base, so this multiplies '
                    .'by the dinar rate instead of dividing by the dirham rate: '
                    .'1200 x 0.083333333333 = 99.9999999996, which rounds to 100.000000 at six '
                    .'decimals. The next case runs the same amount through the first company, '
                    .'whose base is the dinar, and must land on the same figure by the other '
                    .'arithmetic.',
            ]),

            'and by the other base' => $case([
                'amount' => '1200', 'from' => 'AED', 'to' => 'KWD', 'date' => '2025-03-15',
                'company' => 'first',
                'expect' => '100.000000',
                'condition' => 'company currency versus transaction currency',
                'why' => '1200 / 12 = 100 exactly, by division this time. Two companies, two '
                    .'bases, two routes, one figure.',
            ]),

            'an order date and an invoice date are different figures' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'KWD', 'date' => '2025-05-20',
                'expect' => '100.000000',
                'condition' => 'order versus invoice currency basis',
                'why' => 'An order placed on 2025-05-20 and invoiced on 2025-06-10 straddles '
                    .'the rate change. At the order date it is 100 dinars; the paired case '
                    .'below gives the invoice date. Which one a report shows is a declared '
                    .'date basis, and the two must not be mixed inside one figure.',
            ]),

            'and the invoice date for the same document' => $case([
                'amount' => '1200', 'from' => 'SAR', 'to' => 'KWD', 'date' => '2025-06-10',
                'expect' => '96.000000',
                'condition' => 'order versus invoice currency basis',
                'why' => 'The same 1200 riyals, invoiced after the step: 1200 / 12.5 = 96. '
                    .'Four dinars of difference on one document, from the date basis alone.',
            ]),
        ];
    }

    /**
     * Cases about what happens when converted amounts are added up: the thing an aggregate
     * does and a single conversion does not.
     *
     * A CELL is one (currency, reporting date, company) group. The authoritative aggregate
     * sums within a cell in the database and converts the subtotal once, so two legs in the
     * same cell are not two conversions. Every case here puts each leg in its own cell,
     * which makes the per-leg and per-cell readings agree, EXCEPT the one case marked
     * `cell => 'one'`, which exists precisely to pin the difference. A suite that cannot
     * aggregate skips that case; a suite that can must assert it.
     *
     * @return array<string, array{legs: list<array{amount: string, from: string, date: string, company: ?string}>, to: string, expect: string, condition: string, why: string, cell?: string}>
     */
    public static function aggregateCases(): array
    {
        return [
            'a period spanning a rate change converts each day at its own rate' => [
                'legs' => [
                    ['amount' => '1200', 'from' => 'SAR', 'date' => '2025-05-31', 'company' => 'first'],
                    ['amount' => '1200', 'from' => 'SAR', 'date' => '2025-06-01', 'company' => 'first'],
                ],
                'to' => 'KWD',
                'expect' => '196.000000',
                'condition' => 'partial periods',
                'why' => '100 + 96. An engine that picked one rate for the whole period would '
                    .'report 192 or 200, and would be wrong on every period containing a rate '
                    .'revision. The four-dinar spread is the whole point of the case.',
            ],

            'a credit note nets against the invoice it credits' => [
                'legs' => [
                    ['amount' => '1200', 'from' => 'SAR', 'date' => '2025-03-15', 'company' => 'first'],
                    ['amount' => '-300', 'from' => 'SAR', 'date' => '2025-03-15', 'company' => 'first'],
                ],
                'to' => 'KWD',
                'expect' => '75.000000',
                'condition' => 'credit notes',
                'why' => '100 - 25 = 75. Both legs convert at the same rate, so the net is the '
                    .'same whether one converts the net or nets the converted. A case where '
                    .'order does not matter, included because the next one is a case where it '
                    .'does.',
            ],

            'a credit note raised after a rate change does not net to zero' => [
                'legs' => [
                    ['amount' => '1200', 'from' => 'SAR', 'date' => '2025-05-31', 'company' => 'first'],
                    ['amount' => '-1200', 'from' => 'SAR', 'date' => '2025-06-01', 'company' => 'first'],
                ],
                'to' => 'KWD',
                'expect' => '4.000000',
                'condition' => 'credit notes and partial periods',
                'why' => '100 - 96 = 4. The riyal amounts cancel exactly; the dinar amounts do '
                    .'not, because the rate moved between them. Converting the net riyal total '
                    .'of zero would report nothing at all and hide a real four-dinar exchange '
                    .'difference.',
            ],

            'two companies on two bases aggregate into one reporting currency' => [
                'legs' => [
                    ['amount' => '1200', 'from' => 'SAR', 'date' => '2025-03-15', 'company' => 'first'],
                    ['amount' => '1200', 'from' => 'AED', 'date' => '2025-03-15', 'company' => 'second'],
                ],
                'to' => 'KWD',
                'expect' => '200.000000',
                'condition' => 'multi-company aggregation',
                'why' => '100 from the first company via the dinar base, 100 from the second '
                    .'via the dirham base. Each leg is converted under its OWN company\'s base '
                    .'and rate table before anything is added; converting the group under one '
                    .'company\'s base would misstate the other company\'s books.',
            ],

            'rounding happens per converted cell, not once on the total' => [
                'legs' => [
                    ['amount' => '0.151515', 'from' => 'KWD', 'date' => '2025-03-15', 'company' => 'first'],
                    ['amount' => '0.151515', 'from' => 'KWD', 'date' => '2025-03-16', 'company' => 'first'],
                ],
                'to' => 'USD',
                'expect' => '1.000000',
                'condition' => 'rounding boundaries',
                'why' => 'Two cells, because the dates differ. Each is 0.4999995 and rounds to '
                    .'0.500000, so the total is 1.000000 and not 0.999999. The rate is the '
                    .'same on both days, so an engine that rounded once on the total would be '
                    .'a unit of the sixth decimal lower.',
            ],

            'amounts inside one cell are added before they are converted' => [
                'legs' => [
                    ['amount' => '0.151515', 'from' => 'KWD', 'date' => '2025-03-15', 'company' => 'first'],
                    ['amount' => '0.151515', 'from' => 'KWD', 'date' => '2025-03-15', 'company' => 'first'],
                ],
                'to' => 'USD',
                'expect' => '0.999999',
                'cell' => 'one',
                'condition' => 'rounding boundaries',
                'why' => 'The mirror of the case above, and the reason this corpus has to name '
                    .'its aggregation unit. Both legs share a currency, a date and a company, '
                    .'so they are ONE cell: the aggregate adds them in the database first '
                    .'(0.303030) and converts the subtotal once (x 3.3 = 0.999999). The '
                    .'per-leg figure would be 1.000000. Neither is more correct in the '
                    .'abstract; what matters is that the fast path reproduces whichever the '
                    .'authoritative path does, and the authoritative path converts per cell. '
                    .'Only an engine that aggregates can be asked this question, so the '
                    .'converter suite skips it and the fold suite asserts it.',
            ],
        ];
    }
}
