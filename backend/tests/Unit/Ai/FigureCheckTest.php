<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use App\Domain\Ai\Answer\AmountsInWords;
use App\Domain\Ai\Answer\FigureCheck;
use App\Domain\Ai\Answer\SpelledNumbers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The one check that stands between a model's sentence and a figure the owner may act on.
 *
 * Two failures are possible and only one of them is survivable. Naming a number that was in
 * fact measured is noise; letting through a number nothing measured is a fabricated figure
 * presented as fact. The tests below pin both edges, because a check tuned only against the
 * first turns into a check nobody reads, and a check tuned only against the second is the
 * defect it was written to prevent.
 *
 * No database and no gateway: this is a value class over text.
 */
final class FigureCheckTest extends TestCase
{
    // ─── Nothing measured at all ──────────────────────────────────────────────────────────

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function amountsWithTheirCurrency(): array
    {
        return [
            'its own code' => ['Revenue was 48,200 KWD.', []],
            'its own code in front' => ['Revenue was KWD 48,200.000.', []],
            'its own word' => ['بلغت الإيرادات 48,200 دينار.', []],
            'its own sign' => ['بلغت الإيرادات 48,200 د.ك', []],
            'a word several currencies share' => ['Revenue was 48,200 dinars.', []],
            'no currency at all' => ['Revenue was 48,200.', []],
            'scaled' => ['Revenue was 48.2 thousand KWD.', []],
            'another code' => ['Revenue was 48,200 USD.', ['48,200 USD']],
            'another code in front' => ['Revenue was USD 48,200.', ['USD 48,200']],
            'a sign' => ['Revenue was $48,200.', ['$48,200']],
            'another word' => ['بلغت الإيرادات 48,200 درهم.', ['48,200 درهم']],
            'another code after a magnitude' => ['Revenue was 48.2 thousand USD.', ['48.2 thousand USD']],
            'a small one' => ['The fee was 5 USD.', ['5 USD']],
            'measured in both' => ['The rent was 900 AED, which is 75 KWD.', []],
            'each with its own' => ['The rent was AED 75, which is KWD 900.', ['AED 75', 'KWD 900']],
            'a percent of the same value' => ['A share of 5%.', []],
            'a quantity, which is in none' => ['Sold: 310 units.', []],
        ];
    }

    /** @param  list<string>  $doubted */
    #[Test]
    #[DataProvider('amountsWithTheirCurrency')]
    public function an_amount_is_right_only_with_its_currency(string $said, array $doubted): void
    {
        $check = new FigureCheck;
        $check->measuredMany(['totals' => [
            'revenue' => ['value' => '48200.000', 'state' => 'ok', 'currency' => 'KWD', 'unit' => 'currency'],
            'quantity' => ['value' => '310', 'state' => 'ok', 'unit' => 'quantity'],
        ], 'rows' => [
            ['fee' => 5],
            ['currency' => 'AED', 'rent' => '900.00', 'in_ours' => ['value' => '75.000', 'currency' => 'KWD']],
        ]], 'KWD');

        self::assertSame($doubted, $check->unmatched($said));
        self::assertSame($doubted, array_column($check->inAnotherCurrency($said), 'written'));
    }

    #[Test]
    public function what_an_amount_was_measured_in_is_named_where_the_answer_gives_another(): void
    {
        $check = new FigureCheck;
        $check->measuredMany([['value' => '48200', 'currency' => 'KWD'], ['value' => '48200', 'currency' => 'BHD']]);

        self::assertSame([['written' => '48,200 USD', 'measured' => ['KWD', 'BHD']]], $check->inAnotherCurrency('Revenue was 48,200 USD.'));
        self::assertSame([], $check->inAnotherCurrency('Revenue was 51,000 USD.'), 'nothing here was that much in any currency');
    }

    #[Test]
    public function a_figure_is_unmatched_when_nothing_was_measured(): void
    {
        $check = new FigureCheck;

        $this->assertTrue($check->isEmpty());
        $this->assertSame(
            ['412,556.230'],
            $check->unmatched('Revenue for the last thirty days is 412,556.230 KWD.'),
        );
    }

    #[Test]
    public function a_measured_figure_is_matched_however_it_is_written(): void
    {
        $check = new FigureCheck;
        $check->measured('412556.230');

        foreach (['412,556.230', '412 556.23', '412556.23', '412,556.2'] as $written) {
            $this->assertSame([], $check->unmatched('The total is '.$written.' KWD.'), $written);
        }
    }

    // ─── Small numbers: bare, and carrying a unit ─────────────────────────────────────────

    /** Counts, ordinals, periods and years. None of these is a claim about money. */
    #[Test]
    public function a_bare_small_number_is_not_named(): void
    {
        $check = new FigureCheck;

        $this->assertSame([], $check->unmatched('That is in the top 5 customers.'));
        $this->assertSame([], $check->unmatched('Over the last 30 days, 12 orders shipped.'));
        $this->assertSame([], $check->unmatched('The 2025 comparison is not loaded.'));
        $this->assertSame([], $check->unmatched('Quarter 3 closed and 4 branches reported.'));
    }

    /**
     * The hole the size threshold used to leave open.
     *
     * A margin of "42%" and a fee of "950 KWD" are below the threshold and were waved through
     * with every other small number. What marks them is not their size: it is the percent sign
     * and the currency code sitting against them.
     */
    #[Test]
    public function a_small_number_carrying_a_unit_is_named(): void
    {
        $check = new FigureCheck;

        $this->assertSame(['42'], $check->unmatched('The margin was 42%.'));
        $this->assertSame(['7'], $check->unmatched('Growth was 7 percent.'));
        $this->assertSame(['950'], $check->unmatched('The delivery fee was 950 KWD.'));
        $this->assertSame(['950'], $check->unmatched('KWD 950 was collected.'));
        $this->assertSame(['318'], $check->unmatched('Stock is worth 318 USD.'));
    }

    /**
     * A zero is a figure like any other, and the most dangerous one in this product.
     *
     * "Revenue for the period is 0.000 KWD" is either a measured zero or an unsynchronised
     * period reported as if it were empty. If nothing measured it, the answer has to say so.
     */
    #[Test]
    public function an_unmeasured_zero_with_a_currency_is_named_and_a_measured_one_is_not(): void
    {
        $unmeasured = new FigureCheck;
        $this->assertSame(['0.000'], $unmeasured->unmatched('Revenue for the period is 0.000 KWD.'));

        $measured = new FigureCheck;
        $measured->measuredMany(['rows' => [['revenue' => '0.000']]]);
        $this->assertSame([], $measured->unmatched('Revenue for the period is 0.000 KWD.'));
    }

    // ─── What the rounding ladder may and may not vouch for ───────────────────────────────

    /**
     * One sub-half measurement used to verify every zero in the answer.
     *
     * `measured()` records a figure and then the same figure quoted to fewer decimals, so a
     * model that writes 412,556 for a measured 412,556.230 is not reported. The ladder did
     * that without asking whether the rounded form was still the same figure: a growth
     * percentage of 0.400 — a value in [0, 0.5) anywhere inside a tool's rows, totals,
     * comparison or findings, which a ratio or a part-unit quantity routinely is — registered
     * the literal key `0`, and from then on "Revenue for the period is 0.000 KWD" carried no
     * doubt note. A zero is the figure this product reserves for a measured zero rather than
     * an unsynchronised period, so that is the one it could least afford to vouch for.
     */
    #[Test]
    public function a_sub_half_measurement_does_not_verify_a_zero(): void
    {
        $check = new FigureCheck;
        $check->measured('0.4');

        $this->assertSame(
            ['0.000'],
            $check->unmatched('Revenue for the period is 0.000 KWD.'),
            'A measurement of 0.4 is not a measurement of zero.',
        );

        // The same thing through the door it actually arrives by: a tool payload.
        $payload = new FigureCheck;
        $payload->measuredMany(['rows' => [['metrics' => ['growth_pct' => '0.400']]]]);

        $this->assertSame(['0.000'], $payload->unmatched('Revenue for the period is 0.000 KWD.'));
        $this->assertSame(['0'], $payload->unmatched('Revenue is 0 KWD.'));
    }

    /**
     * And the loss of magnitude was never only about zeros.
     *
     * `measured('1.4')` registered `1`, so a fee of "1 KWD" read as measured when what was
     * measured was 1.400 — a figure 40% larger. Rounding to no decimals is a faithful way to
     * quote 412,556.230; it is not a faithful way to quote 1.400, and the difference is
     * whether the quoted form still carries the figure's significant digits.
     */
    #[Test]
    public function a_rounding_that_loses_the_figures_magnitude_vouches_for_nothing(): void
    {
        $check = new FigureCheck;
        $check->measured('1.4');

        $this->assertSame(['1'], $check->unmatched('The fee was 1 KWD.'));
        $this->assertSame([], $check->unmatched('The fee was 1.4 KWD.'));

        $fraction = new FigureCheck;
        $fraction->measured('0.049');

        $this->assertSame(['0.05'], $fraction->unmatched('The share is 0.05%.'));
        $this->assertSame([], $fraction->unmatched('The share is 0.049%.'));
    }

    /**
     * The other edge, and the reason the ladder exists at all.
     *
     * A figure quoted to fewer decimals than it was measured to is the same figure whenever
     * the rounding is cosmetic, and naming those would be noise — which is how this note stops
     * being read.
     */
    #[Test]
    public function a_rounding_that_keeps_the_figure_is_still_matched(): void
    {
        $check = new FigureCheck;
        $check->measured('412556.23');

        $this->assertSame([], $check->unmatched('Revenue was 412,556 KWD.'));
        $this->assertSame([], $check->unmatched('Revenue was 412,556.2 KWD.'));

        $small = new FigureCheck;
        $small->measured('1900.456');

        $this->assertSame([], $small->unmatched('The balance is 1,900 KWD.'));
        $this->assertSame([], $small->unmatched('The balance is 1,900.5 KWD.'));
        $this->assertSame([], $small->unmatched('The balance is 1,900.46 KWD.'));
    }

    /** A measured small figure is matched; the unit only decides whether it is checked. */
    #[Test]
    public function a_measured_small_number_with_a_unit_is_matched(): void
    {
        $check = new FigureCheck;
        $check->measuredMany(['margin_pct' => 42, 'fee' => '950.000']);

        $this->assertSame([], $check->unmatched('The margin was 42% and the fee was 950 KWD.'));
    }

    /** A four-digit year is exempt only while it is bare. */
    #[Test]
    public function a_year_with_a_currency_against_it_is_still_named(): void
    {
        $check = new FigureCheck;

        $this->assertSame([], $check->unmatched('Sales in 2025 held steady.'));
        $this->assertSame(['2025'], $check->unmatched('The adjustment was 2025 KWD.'));
    }

    // ─── Arabic ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_arabic_figure_is_read_as_the_number_it_is(): void
    {
        $check = new FigureCheck;

        $this->assertSame(
            ['٤١٢٬٥٥٦٫٢٣٠'],
            $check->unmatched('بلغت الإيرادات ٤١٢٬٥٥٦٫٢٣٠ د.ك.'),
        );

        $measured = new FigureCheck;
        $measured->measured('412556.230');
        $this->assertSame([], $measured->unmatched('بلغت الإيرادات ٤١٢٬٥٥٦٫٢٣٠ د.ك.'));

        // A bare Arabic count is a count, exactly as a Latin one is.
        $this->assertSame([], $measured->unmatched('أفضل ٥ عملاء خلال ٣٠ يوماً.'));
    }

    #[Test]
    public function an_arabic_percentage_is_named_when_nothing_measured_it(): void
    {
        $check = new FigureCheck;

        $this->assertSame(['١٢'], $check->unmatched('ارتفع الهامش ١٢٪.'));
    }

    // ─── Where a number ends and the punctuation begins ───────────────────────────────────

    /**
     * A comma that separates clauses is not a thousands separator.
     *
     * The pattern used to accept any run of digits, commas and spaces, so "quarter 3, 2025"
     * read as one figure of `32025` — too large for the small-number exemption and not a
     * four-digit year, so neither exemption applied and an ordinary sentence listing years was
     * reported to the owner as a figure nothing measured. That is precisely the noise this
     * class exists not to produce.
     */
    #[Test]
    public function a_comma_that_is_punctuation_is_not_swallowed_into_the_figure(): void
    {
        $check = new FigureCheck;

        $this->assertTrue($check->isEmpty());
        $this->assertSame([], $check->unmatched('Quarter 3, 2025 closed. It covers 2024, 2025 and 2026.'));
        $this->assertSame([], $check->unmatched('It covers 2024, 2025 and 2026.'));
        $this->assertSame([], $check->unmatched('Top 5, quarter 3, 2025, over 30 days.'));

        // The real figure in the same sentence is still named, and named once.
        $this->assertSame(
            ['412,556.230'],
            $check->unmatched('Revenue was 412,556.230 KWD over 30 days, top 5, quarter 3, 2025.'),
        );
    }

    /** And the grouped forms are still one figure each, which is why the comma was allowed. */
    #[Test]
    public function a_properly_grouped_figure_is_still_read_as_one_number(): void
    {
        $this->assertSame(
            ['412,556.230', '412 556.23', '1,234,567'],
            FigureCheck::numbersIn('412,556.230 then 412 556.23 then 1,234,567.'),
        );

        $this->assertSame(['2024', '2025', '2026'], FigureCheck::numbersIn('2024, 2025 and 2026'));

        $measured = new FigureCheck;
        $measured->measured('412556.230');

        $this->assertSame([], $measured->unmatched('The total is 412,556.230 KWD.'));
        $this->assertSame([], $measured->unmatched('The total is 412 556.23 KWD.'));
    }

    // ─── Housekeeping ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function every_name_comes_back_as_text_and_without_repeats(): void
    {
        $check = new FigureCheck;

        $named = $check->unmatched('The fee was 42 KWD, then 42 KWD again, and 1,900.500 KWD in all.');

        $this->assertSame(['42', '1,900.500'], $named);

        foreach ($named as $one) {
            $this->assertIsString($one);
        }
    }

    #[Test]
    public function prose_with_no_numbers_names_nothing(): void
    {
        $check = new FigureCheck;

        $this->assertSame([], $check->unmatched('Revenue is read per period.'));
        $this->assertSame([], FigureCheck::numbersIn('Revenue is read per period.'));
    }
    // ─── Magnitudes written in words ──────────────────────────────────────────────────────

    /**
     * A scale word between a figure and its currency used to hide the currency.
     *
     * `carriesUnit()` looks at most two characters past the digits, so in "12 million KWD" the
     * code was nine characters away and invisible, `12` fell through to the small-whole-number
     * exemption, and the sentence reached the owner with no unverified-figures note beside it.
     * That is the one sentence shape where the note matters most: an executive figure in round
     * millions, written by a model that may have called no tool at all.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function magnitudes(): array
    {
        return [
            'millions with a currency' => ['Revenue last month was 12 million KWD.', '12'],
            'thousands with a currency' => ['They owe 950 thousand KWD.', '950'],
            'billions with a currency' => ['Group turnover reached 3 billion KWD.', '3'],
            'thousands with no currency' => ['Cash on hand is 450 thousand.', '450'],
            'arabic millions' => ["\u{0628}\u{0644}\u{063A}\u{062A} \u{0627}\u{0644}\u{0625}\u{064A}\u{0631}\u{0627}\u{062F}\u{0627}\u{062A} \u{0661}\u{0662} \u{0645}\u{0644}\u{064A}\u{0648}\u{0646} \u{062F}.\u{0643}.", "\u{0661}\u{0662}"],
        ];
    }

    #[Test]
    #[DataProvider('magnitudes')]
    public function a_scaled_money_figure_is_named_whatever_its_digits(string $sentence, string $figure): void
    {
        $check = new FigureCheck;

        $this->assertSame([$figure], $check->unmatched($sentence));
    }

    /**
     * And the other edge: a magnitude the application really did measure is not named.
     *
     * Without this the fix above would be "report every round figure", which is noise rather
     * than doubt — and noise in this note is how the note stops being read. The scale word is
     * applied to the figure, so twelve million measured matches "12 million".
     */
    #[Test]
    public function a_measured_scaled_figure_is_matched(): void
    {
        $check = new FigureCheck;
        $check->measured('12000000');

        $this->assertSame([], $check->unmatched('Revenue last month was 12 million KWD.'));
        $this->assertSame([], $check->unmatched('Revenue last month was 12,000,000.000 KWD.'));

        $arabic = new FigureCheck;
        $arabic->measured('12000000');

        $this->assertSame([], $arabic->unmatched(
            "\u{0628}\u{0644}\u{063A}\u{062A} \u{0627}\u{0644}\u{0625}\u{064A}\u{0631}\u{0627}\u{062F}\u{0627}\u{062A} \u{0661}\u{0662} \u{0645}\u{0644}\u{064A}\u{0648}\u{0646} \u{062F}.\u{0643}.",
        ));
    }

    /** A count is still a count: the scale rule must not swallow the exemptions. */
    #[Test]
    public function a_scale_word_does_not_make_every_small_number_a_figure(): void
    {
        $check = new FigureCheck;

        $this->assertSame([], $check->unmatched('The top 5 customers bought most of it.'));
        $this->assertSame([], $check->unmatched('Revenue in quarter 3, 2025 was flat.'));
        $this->assertSame([], $check->unmatched('There are 7 companies in scope.'));
    }

    /** @return iterable<string, array{0: string, 1: string}> a phrase, and what is read of it */
    public static function amountsInWords(): iterable
    {
        foreach ([
            'Sales were forty thousand dinars.' => 'Sales were 40,000 dinars.', 'one million two hundred thousand and five dinars' => '1,200,005 dinars', 'twelve hundred KWD' => '1,200 KWD',
            'a million dollars and three branches' => '1,000,000 dollars and three branches', 'nine per cent' => '9 per cent', 'forty thousand Kuwaiti dinars' => '40,000 Kuwaiti dinars',
            'بلغت المبيعات أربعون ألف دينار.' => 'بلغت المبيعات 40,000 دينار.', 'بأربعين ألف دينار' => 'ب40,000 دينار', 'واحد وعشرون ألفًا ومئتان وخمسة دنانير' => '21,205 دنانير',
            'مليونا دينار' => '2,000,000 دينار', 'ثلاثمائة دولار' => '300 دولار', 'ثلاث مئة وخمسة عشر ريال' => '315 ريال', 'عشرة في المئة' => '10 في المئة',
            // With what is written onto its front, the article too, and with an end of a sentence between two numbers.
            'سُددت الخمسون ألف دينار' => 'سُددت ال50,000 دينار', 'للأربعين ألف دينار' => 'لل40,000 دينار', 'كالتسعين ألف دينار' => 'كال90,000 دينار', 'الخمسة عشر ألف دينار' => 'ال15,000 دينار',
            'والخمسة والعشرون ألفًا' => 'وال25,000', 'عشرين بالمئة' => '20 بالمئة', 'خمسة الآلاف دينار' => '5,000 دينار', 'يوم الأحد أربعون ألف دينار' => 'يوم الأحد 40,000 دينار',
            'They paid forty thousand dinars to two. Three thousand dinars are left.' => 'They paid 40,000 dinars to two. 3,000 dinars are left.',
        ] as $words => $digits) {
            yield $words => [$words, $digits];
        }

        // More than one meaning, or no amount at all: they stay as they are.
        foreach ([
            'between forty and fifty thousand dinars', 'two and a half million dinars', 'one point five million dinars', 'two thousand, three hundred dinars', '40 thousand dinars', 'three branches', 'a hundred reasons',
            'in two thousand and twenty-six', 'بين أربعين وخمسين ألف دينار', 'مليون ونصف مليون دينار', 'نصف مليون دينار', '40 ألف دينار', 'ثلاثة فروع', 'ألف سبب', 'أربعة وعشرون ساعة',
            'forty–five thousand dinars', "forty\nthousand dinars", "خمسون\nألف دينار", '**خمسون** ألف دينار', 'خمسون بألف دينار', 'مئات آلاف الدنانير', 'آلاف الدنانير',
            'several hundred thousand dinars', 'forty-odd thousand dinars',
        ] as $words) {
            yield $words => [$words, $words];
        }
    }

    #[Test]
    #[DataProvider('amountsInWords')]
    public function an_amount_in_words_is_read_where_it_has_one_meaning(string $words, string $read): void
    {
        $this->assertSame($read, AmountsInWords::inDigits($words));
    }

    /** @return iterable<string, array{0: string, 1: list<string>}> a phrase, and the large amounts in it that nobody read */
    public static function amountsLeftInWords(): iterable
    {
        foreach ([
            'several hundred thousand dinars' => ['several hundred thousand'], 'hundreds of thousands of dinars' => ['hundreds of thousands'], 'forty-odd thousand dinars' => ['thousand'], 'forty–five thousand dinars' => ['thousand'],
            'half a million dinars' => ['half a million'], 'several hundred dinars' => ['several hundred dinars'], 'a thousand orders' => ['1000'], 'ألف طلب' => ['1000'], 'مئات الآلاف من الدنانير' => ['مئات الالاف'], 'عشرات الآلاف' => ['عشرات الالاف'],
            'نصف مليون دينار' => ['نصف مليون'], "خمسون\nألف دينار" => ['خمسون الف'],
            // Read, or no amount at all.
            '450 thousand dinars' => [], '90 ألفًا من الدنانير' => [], '40 ألف دينار' => [], 'الخمسون ألف دينار' => [], 'قرابة المليون دينار' => [], 'forty thousand dinars' => [], 'three branches' => [], '40 بالمئة' => [],
        ] as $words => $left) {
            yield $words => [$words, $left];
        }
    }

    /** @param  list<string>  $left */
    #[Test]
    #[DataProvider('amountsLeftInWords')]
    public function a_large_amount_in_words_is_read_or_named_as_one_that_was_not(string $words, array $left): void
    {
        $this->assertSame($left, SpelledNumbers::large($words));
        $this->assertSame($left !== [], SpelledNumbers::in(AmountsInWords::inDigits($words)) > 0);
    }

    #[Test]
    public function a_number_before_a_thousand_in_the_accusative_is_read_with_it(): void
    {
        $check = new FigureCheck;
        $check->measured('90000', 'KWD');

        foreach (['90 ألفاً من الدنانير', '90 ألفًا من الدنانير', '٩٠ ألفا'] as $words) {
            $this->assertSame([], $check->unmatched($words), $words);
        }

        $this->assertSame(['80'], $check->unmatched('80 ألفاً من الدنانير'));
    }

    #[Test]
    public function an_amount_in_words_is_held_to_what_was_measured_as_one_in_digits_is(): void
    {
        $check = new FigureCheck;
        $check->measuredIn('Net sales, Any: 40,000.000 KWD, as of 2027-07-04');

        foreach (['Sales were forty thousand dinars.', 'بلغت المبيعات أربعون ألف دينار.', 'Sales were 40,000 KWD.', 'Three branches sold most of it.'] as $said) {
            $this->assertSame([], $check->unmatched($said), $said);
        }

        $this->assertSame(['50,000'], $check->unmatched('Sales were fifty thousand dinars.'));
        $this->assertSame(['200'], $check->unmatched('The cost was two hundred dinars.'));
        $this->assertSame([['written' => '40,000 dollars', 'measured' => ['KWD']]], $check->inAnotherCurrency('Sales were forty thousand dollars.'));
    }
}
