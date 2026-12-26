<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

use App\Domain\Analytics\Support\Metric;

/**
 * Every number in the answer, checked against every number the application measured.
 *
 * This is the structural form of one rule: *"never fabricate a number to make the conversation
 * appear helpful."* A system prompt asking a model not to invent figures is a request. This is
 * a check: the figures the tools returned are collected as the answer is built, the numbers in
 * the model's prose are extracted, and anything in the prose that is not in the measurements is
 * named.
 *
 * What it deliberately does **not** do is rewrite the answer. A number the model derived
 * honestly — a difference, a share, a rounding — is unmatched too, and silently deleting it
 * would make the answer wrong in a different way. The unmatched figures are reported, the
 * answer carries a note saying which ones the application did not measure, and the reader
 * decides. Saying "I checked these and not those" is worth more than a confident edit.
 *
 * Matching is by value, not by spelling. `412556.23`, `412,556.230` and `412 556.23` are one
 * number; so are `12%` and `12`. A figure is matched if any measurement equals it once both
 * are normalised, or if it is a plain rounding of one to fewer decimals.
 *
 * An amount is the exception: it is right only with its currency. One written beside a currency is
 * matched by a measurement in that currency, or by one that carries none.
 *
 * A figure can also be right and be given as more than it is. What the application calls an estimate
 * is remembered as one, and a sentence that gives it without saying so is named as well.
 */
final class FigureCheck
{
    /** Below this, a *bare* number is almost certainly a count, a year or an ordinal. */
    private const SMALL = 1000;

    /**
     * Currency codes as they are written beside a figure.
     *
     * A fixed list and not a lookup: this class does no I/O and holds no opinion about which
     * currencies the business uses. What is being recognised is a shape in prose — "950 KWD" —
     * and a code the list does not know simply leaves the number bare, which is how this class
     * read every small number before.
     */
    private const CODES = '(?:KWD|BHD|OMR|JOD|SAR|AED|QAR|USD|EUR|GBP|CHF|CAD|AUD|JPY|CNY|INR'
        .'|PKR|EGP|IQD|LBP|SYP|YER|TRY|MAD|TND|DZD|LYD|SDG|SEK|NOK|DKK|RUB|ZAR|SGD|HKD|MYR'
        .'|THB|IDR|PHP|BDT|LKR|NPR|KRW|BRL|MXN|NGN|KES)';

    /** Currency symbols, and the words a currency is written with. */
    private const MONEY = '(?:\\$|\x{20AC}|\x{00A3}|\x{00A5}|\x{FDFC}'
        .'|\x{062F}\.\x{0643}|\x{0631}\.\x{0633}|\x{062F}\.\x{0625}|\x{0631}\.\x{0642}'
        .'|\x{062F}\x{064A}\x{0646}\x{0627}\x{0631}|\x{062F}\x{0648}\x{0644}\x{0627}\x{0631}'
        .'|\x{0631}\x{064A}\x{0627}\x{0644}|\x{062F}\x{0631}\x{0647}\x{0645}'
        .'|يورو|جنيه|دنانير|دراهم|(?i:dinars?|dollars?|euros?|riyals?|rials?|dirhams?)(?![\p{L}]))';

    /**
     * The currencies a sign or a word may stand for. Several share most of them, and which one was meant
     * is not guessed: an amount passes where it was measured in any.
     */
    private const STANDS_FOR = [
        '\\$|dollars?(?![\p{L}])|دولار' => ['USD', 'CAD', 'AUD', 'SGD', 'HKD', 'MXN'],
        '€|euros?(?![\p{L}])|يورو' => ['EUR'],
        '£|pounds?(?![\p{L}])|جنيه' => ['GBP', 'EGP', 'LBP', 'SYP', 'SDG'],
        '¥' => ['JPY', 'CNY'],
        '﷼|riyals?(?![\p{L}])|rials?(?![\p{L}])|ريال' => ['SAR', 'QAR', 'OMR', 'YER'],
        'dinars?(?![\p{L}])|دينار|دنانير' => ['KWD', 'BHD', 'IQD', 'JOD', 'LYD', 'TND', 'DZD'],
        'dirhams?(?![\p{L}])|درهم|دراهم' => ['AED', 'MAD'],
        'د\.ك' => ['KWD'], 'ر\.س' => ['SAR'], 'د\.إ' => ['AED'], 'ر\.ق' => ['QAR'],
    ];

    /** A percent sign, or the words for one. */
    private const PERCENT = '(?:%|\x{066A}|percent\\b|per cent\\b|pct\\b'
        .'|\x{0628}\x{0627}\x{0644}\x{0645}\x{0626}\x{0629}'
        .'|\x{0628}\x{0627}\x{0644}\x{0645}\x{0627}\x{0626}\x{0629}'
        .'|\x{0641}\x{064A} \x{0627}\x{0644}\x{0645}\x{0626}\x{0629}'
        .'|\x{0641}\x{064A} \x{0627}\x{0644}\x{0645}\x{0627}\x{0626}\x{0629})';

    /** One digit, Latin or Arabic-Indic. `\d` under `/u` is ASCII-only without `(*UCP)`. */
    private const DIGIT = '[\\d\\x{0660}-\\x{0669}]';

    /** What may separate the thousands groups of one number. All of these `normalise()` strips. */
    private const GROUPER = '[,\\x{066C} \\x{00A0}\\x{202F}]';

    /**
     * A number as prose writes it: grouped, spaced, Latin or Arabic-Indic digits.
     *
     * A separator is only part of the number when it actually separates *groups of three*. The
     * looser form — any run of digits, commas and spaces — swallowed the punctuation in
     * "quarter 3, 2025" into a single figure of `32025`, which is neither small nor a year, so
     * both exemptions missed it and an ordinary sentence listing years was reported to the
     * owner as an unmeasured figure. The alternation reads a properly grouped number first and
     * falls back to a plain run of digits, so "2024, 2025 and 2026" is three years and
     * "412,556.230" is still one figure.
     */
    private const PATTERN = '/-?(?:'.self::DIGIT.'{1,3}(?:'.self::GROUPER.self::DIGIT.'{3})+'
        .'|'.self::DIGIT.'+)(?:[.\\x{066B}]'.self::DIGIT.'+)?/u';

    /** What may sit between a figure and its unit: a space, an nbsp, a bidi isolate. */
    private const GAP = '[ \x{00A0}\x{202F}\x{2066}-\x{2069}]{0,2}';

    /**
     * The words that multiply a figure, and by how much.
     *
     * *"Revenue last month was 12 million KWD."* The currency was two characters past the
     * digits and `carriesUnit()` looks at most two characters past them, so the unit was
     * invisible, `12` fell through to the small-whole-number exemption, and the single most
     * consequential sentence a model can write — an executive figure in round millions —
     * reached the owner with no unverified-figures note beside it. The same sentence with the
     * currency written first, or with no currency at all, was exempt for the same reason.
     *
     * So a scale word does two things here. It is allowed to stand between a figure and its
     * unit, and on its own it marks a bare number as a claim about a magnitude rather than a
     * count — "cash on hand is 450 thousand" is not a list position.
     *
     * And it is applied: `12 million` is checked against twelve million, so measuring that
     * figure matches the sentence. Without the multiplication the fix would turn every
     * correctly reported round figure into an unverified one, which is noise rather than doubt.
     */
    private const SCALES = [
        'thousand' => 1000, 'thousands' => 1000, 'k' => 1000,
        'million' => 1000000, 'millions' => 1000000, 'm' => 1000000, 'mn' => 1000000,
        'billion' => 1000000000, 'billions' => 1000000000, 'bn' => 1000000000,
        'trillion' => 1000000000000, 'trillions' => 1000000000000,
        // ألف, الف, آلاف — a thousand and its plural, with and without the hamza.
        "\u{0623}\u{0644}\u{0641}" => 1000,
        "\u{0627}\u{0644}\u{0641}" => 1000,
        "\u{0622}\u{0644}\u{0627}\u{0641}" => 1000,
        // ألفا, الفا, with or without its marks: behind a number of eleven and more.
        "\u{0623}\u{0644}\u{0641}\u{0627}" => 1000, "\u{0627}\u{0644}\u{0641}\u{0627}" => 1000,
        "\u{0623}\u{0644}\u{0641}\u{064B}\u{0627}" => 1000, "\u{0623}\u{0644}\u{0641}\u{0627}\u{064B}" => 1000,
        "\u{0627}\u{0644}\u{0641}\u{064B}\u{0627}" => 1000, "\u{0627}\u{0644}\u{0641}\u{0627}\u{064B}" => 1000,
        // مليونا, مليارا
        "\u{0645}\u{0644}\u{064A}\u{0648}\u{0646}\u{0627}" => 1000000, "\u{0645}\u{0644}\u{064A}\u{0648}\u{0646}\u{064B}\u{0627}" => 1000000, "\u{0645}\u{0644}\u{064A}\u{0648}\u{0646}\u{0627}\u{064B}" => 1000000,
        "\u{0645}\u{0644}\u{064A}\u{0627}\u{0631}\u{0627}" => 1000000000, "\u{0645}\u{0644}\u{064A}\u{0627}\u{0631}\u{064B}\u{0627}" => 1000000000, "\u{0645}\u{0644}\u{064A}\u{0627}\u{0631}\u{0627}\u{064B}" => 1000000000,
        // مليون, ملايين
        "\u{0645}\u{0644}\u{064A}\u{0648}\u{0646}" => 1000000,
        "\u{0645}\u{0644}\u{0627}\u{064A}\u{064A}\u{0646}" => 1000000,
        // مليار, مليارات
        "\u{0645}\u{0644}\u{064A}\u{0627}\u{0631}" => 1000000000,
        "\u{0645}\u{0644}\u{064A}\u{0627}\u{0631}\u{0627}\u{062A}" => 1000000000,
        // تريليون
        "\u{062A}\u{0631}\u{064A}\u{0644}\u{064A}\u{0648}\u{0646}" => 1000000000000,
    ];

    /**
     * Words with which a sentence says that its figure was not measured. Folded as {@see LegalClaims::fold()} does.
     *
     * "About" and "roughly" are not among them: they say that a measured figure was rounded.
     */
    private const SAYS_ESTIMATE = '/(?<![a-z])(?:estimat|not measured|unmeasured|unverified|uncertain|forecast|project(?:ed|ion)|predict|expected)'
        .'|تقدير|مقدر|غير مقاس|لم يقس|غير مؤكد|متوقع|توقع|اسقاط|تنب[وؤ]/u';

    /** Words of a sentence that speaks of how many there were. */
    private const SPEAKS_OF_QUANTITY = '/(?<![a-z])(?:quantit|qty|units?(?![a-z])|pieces?(?![a-z])|invoiced|returned|credited|credit-noted|sold(?![a-z]))|كميه|كميات|وحده|وحدات|قطعه|قطع|مفوتر|مرتجع|بيع|بعنا/u';

    /** What a number is written against when it is a quantity. */
    private const UNIT_OF_QUANTITY = '(?:units?|pcs|pieces?|dozens?|boxes|cartons?|kg|kilograms?|grams?|litres?|liters?|metres?|meters?'
        .'|وحدة|وحدات|قطعة|قطع|حبة|حبات|علبة|علب|كرتون|كيلوغرام|كيلو|لتر|متر)';

    /** @var array<string, array<string, true>> normalised measurements, and the currencies each was in; '' is none */
    private array $measured = [];

    /** @var array<string, true> values of figures that are estimates */
    private array $estimated = [];

    /** @var array<string, true> values that some figure here was measured at */
    private array $exact = [];

    /** Record a figure the application itself produced. */
    public function measured(int|float|string|null $value, ?string $currency = null): void
    {
        foreach (self::written($value) as $key) {
            $this->measured[$key][$currency ?? ''] = true;
        }
    }

    /** Every amount in a sentence the application itself wrote, each in the currency it stands beside. */
    public function measuredIn(string $sentence): void
    {
        $sentence = AmountsInWords::inDigits($sentence);

        foreach (self::placed($sentence) as [$written, $start, $end]) {
            [$currencies] = self::moneyAt($sentence, $written, $start, $end);

            foreach ($currencies === [] ? [null] : $currencies as $currency) {
                $this->measured($written, $currency);
            }
        }
    }

    /**
     * The ways one value may be written and still be that value.
     *
     * @return list<string>
     */
    private static function written(int|float|string|null $value): array
    {
        $key = $value === null ? null : self::normalise((string) $value);

        if ($key === null) {
            return [];
        }

        $forms = [$key];

        // A figure quoted to fewer decimals is the same figure. Recorded up front so the
        // check does not have to guess at read time how a model chose to round.
        foreach ([0, 1, 2, 3] as $places) {
            if (self::keepsItsMagnitude((float) $key, $places)) {
                $forms[] = self::normalise(number_format((float) $key, $places, '.', ''));
            }
        }

        return array_values(array_filter($forms, is_string(...)));
    }

    /**
     * Keep apart the values of figures that were measured and of figures that are estimates.
     *
     * @param  array<array-key, mixed>  $figure
     */
    private function rememberState(array $figure): void
    {
        $value = $figure['value'] ?? null;

        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return;
        }

        foreach (self::written($value) as $key) {
            match ($figure['state'] ?? null) {
                Metric::ESTIMATED => $this->estimated[$key] = true,
                Metric::OK => $this->exact[$key] = true,
                default => null,
            };
        }
    }

    /**
     * Is a figure quoted to this many decimals still *this* figure?
     *
     * The ladder above exists for 412,556.230 written as 412,556, where the rounding throws
     * away digits nobody was reading. It was applied to every measurement without that
     * question being asked, and the arithmetic does not survive small numbers: `0.4` rounded
     * to no decimals is `0`, so one growth percentage of 0.400 in a tool payload registered a
     * measured zero and every zero in that answer — "Revenue for the period is 0.000 KWD",
     * the one figure this product reserves for a measured zero rather than an unsynchronised
     * period — was waved through with no doubt note. And not only zeros: `1.4` registered `1`,
     * vouching for a fee 40% smaller than the one that was measured.
     *
     * So the quoted form has to keep the figure's significant digits. Half a unit in the last
     * place it shows is the most it can be wrong by, and that has to be worth no more than a
     * tenth of the figure — two significant digits surviving, which is what makes a rounding
     * cosmetic rather than a different number. 412,556.230 to no decimals is accurate to a
     * part in 800,000 and passes; 1.400 to no decimals is accurate to a part in three and does
     * not. A measured zero is unaffected: it registers `0` from `normalise()` directly, not
     * from this ladder. And no non-zero measurement can register a rounded `0` any more —
     * rounding to zero needs the figure under half a unit, which is below this floor.
     */
    private static function keepsItsMagnitude(float $value, int $places): bool
    {
        if ($value === 0.0) {
            return true;
        }

        return abs($value) * 10 ** $places >= 10 - 1e-9;
    }

    /**
     * @param  iterable<mixed>  $values
     * @param  string|null  $currency  what the whole of it is in, where a part of it does not say its own
     */
    public function measuredMany(iterable $values, ?string $currency = null): void
    {
        foreach ($values as $value) {
            if (is_array($value)) {
                $this->rememberState($value);
                $this->measuredMany($value, self::currencyOf($value, $currency));
            } elseif (is_int($value) || is_float($value) || is_string($value)) {
                $this->measured($value, $currency);
            }
        }
    }

    /**
     * What currency a part of a result is in.
     *
     * Its own word for it, or that of the group it is a row of. A figure whose unit is something else
     * is in none, whatever stands around it.
     *
     * @param  array<array-key, mixed>  $part
     */
    private static function currencyOf(array $part, ?string $around): ?string
    {
        $said = $part['currency'] ?? (is_array($part['group'] ?? null) ? ($part['group']['currency'] ?? null) : null);

        return match (true) {
            is_string($said) && preg_match('/^[A-Z]{3}$/', $said) === 1 => $said,
            is_string($part['unit'] ?? null) && $part['unit'] !== 'currency' => null,
            default => $around,
        };
    }

    public function isEmpty(): bool
    {
        return $this->measured === [];
    }

    /**
     * Which numbers in this text the application did not measure. An amount given in words is read as its digits.
     *
     * @return list<string> as they were written, in the order they appear, without repeats
     */
    public function unmatched(string $text): array
    {
        $text = AmountsInWords::inDigits($text);
        $unmatched = [];

        foreach (self::placed($text) as [$written, $start, $end]) {
            $key = self::normalise($written);

            if ($key === null) {
                continue;
            }

            [$currencies, $asWritten] = self::moneyAt($text, $written, $start, $end);

            if ($this->wasMeasured($key, $currencies)) {
                continue;
            }

            // "12 million" is a claim about twelve million, so that is what it is checked
            // against. A figure the application really did measure is matched whichever way
            // the model chose to write its magnitude.
            $scale = self::scaleAfter($text, $end);

            if ($scale !== null) {
                $scaled = self::normalise(number_format((float) $key * $scale, 6, '.', ''));

                if ($scaled !== null && $this->wasMeasured($scaled, $currencies)) {
                    continue;
                }
            }

            // A number written beside a currency or a percent sign is a claim about the
            // business, whatever its size. "950 KWD", "0.000 KWD" and a margin of "42%" are
            // figures, and a figure nothing measured is the thing this class exists to name;
            // the exemptions below are for numbers that carry no unit at all.
            //
            // A scale word counts for the same reason even with no currency behind it: a
            // magnitude is not a count, a quarter or a list position, so "450 thousand" does
            // not take the small-whole-number exemption that bare `450` does.
            // Small whole numbers are counts, quarters, list positions and the "top 5" in
            // "the top 5 customers". Naming those as suspicious would bury the real cases.
            if (! self::carriesUnit($text, $start, $end) && $scale === null && (self::isSmall($key) || self::isAYear($written, $key))) {
                continue;
            }

            // The number is right and the currency is not, so the two are named together.
            $unmatched[$this->currenciesOf($text, $key, $end) === [] ? $written : $asWritten] = true;
        }

        // Keyed to drop repeats, and back to strings on the way out: PHP turns a key like
        // "42" into an integer, and a figure the reader is shown is text, not arithmetic.
        return array_map(strval(...), array_keys($unmatched));
    }

    /**
     * Which amounts this text gives in another currency than the one they were measured in.
     *
     * @return list<array{written: string, measured: list<string>}>
     */
    public function inAnotherCurrency(string $text): array
    {
        $text = AmountsInWords::inDigits($text);
        $found = [];

        foreach (self::placed($text) as [$written, $start, $end]) {
            $key = self::normalise($written);
            [$currencies, $asWritten] = self::moneyAt($text, $written, $start, $end);
            $measured = $key === null || $currencies === [] ? [] : $this->currenciesOf($text, $key, $end);

            if ($measured !== [] && ! in_array('', $measured, true) && array_intersect($measured, $currencies) === []) {
                $found[$asWritten] = ['written' => $asWritten, 'measured' => $measured];
            }
        }

        return array_values($found);
    }

    /** @param  list<string>  $currencies  what it is given in, or empty where it is given in none */
    private function wasMeasured(string $key, array $currencies): bool
    {
        $in = $this->measured[$key] ?? [];

        return $in !== [] && ($currencies === [] || isset($in['']) || array_intersect_key($in, array_flip($currencies)) !== []);
    }

    /** @return list<string> the currencies this number was measured in, as it stands or with the word that multiplies it */
    private function currenciesOf(string $text, string $key, int $end): array
    {
        $scale = self::scaleAfter($text, $end);
        $scaled = $scale === null ? $key : (string) self::normalise(number_format((float) $key * $scale, 6, '.', ''));

        return array_map(strval(...), array_keys($this->measured[$scaled] ?? $this->measured[$key] ?? []));
    }

    /**
     * The currencies a number is given in, and the number with the word that says so.
     *
     * What stands behind it decides, and what stands before it only where nothing does: in "KWD 950,
     * USD 800" and in "950 KWD, 800 USD" each amount keeps its own.
     *
     * @return array{0: list<string>, 1: string}
     */
    private static function moneyAt(string $text, string $written, int $start, int $end): array
    {
        $signs = implode('|', array_keys(self::STANDS_FOR));
        $money = '(?<![\p{L}])((?-i:'.self::CODES.')(?![\p{L}])|'.$signs.')';
        $scale = '(?:'.self::scalePattern().'\\b'.self::GAP.')?';
        $after = substr($text, $end);

        if (preg_match('/^'.self::GAP.$scale.self::PERCENT.'/ui', $after) === 1) {
            return [[], $written];
        }

        if (preg_match('/^'.self::GAP.$scale.$money.'/ui', $after, $found) === 1) {
            return [self::codesFor($found[1]), $written.$found[0]];
        }

        return preg_match('/'.$money.self::GAP.'$/ui', substr($text, 0, $start), $found) === 1
            ? [self::codesFor($found[1]), $found[0].$written]
            : [[], $written];
    }

    /** @return list<string> */
    private static function codesFor(string $said): array
    {
        foreach (self::STANDS_FOR as $sign => $codes) {
            if (preg_match('/^(?:'.$sign.')$/ui', $said) === 1) {
                return $codes;
            }
        }

        return [$said];
    }

    /**
     * Which estimates this text gives without saying that they are estimates.
     *
     * Decided a sentence at a time, because that is how one is read and quoted. The lines of a list
     * are covered by the line above it. A number that another figure here was measured at is left
     * alone, since nobody can tell which of the two was meant.
     *
     * @return list<string> as they were written, in the order they appear, without repeats
     */
    public function estimatesGivenAsMeasured(string $text): array
    {
        $text = AmountsInWords::inDigits($text);
        $given = [];
        $announced = false;

        foreach ($this->estimated === [] ? [] : (preg_split('/\R+/u', $text) ?: []) as $line) {
            $inAList = preg_match('/^\s*(?:[-*\x{2022}]|'.self::DIGIT.'{1,2}[.)])\s/u', $line) === 1;

            foreach (LegalClaims::sentences($line) as $sentence) {
                $folded = LegalClaims::fold($sentence);
                $said = preg_match(self::SAYS_ESTIMATE, $folded) === 1;

                if (! $inAList) {
                    $announced = $said;
                }

                if ($said || ($inAList && $announced)) {
                    continue;
                }

                $ofQuantity = preg_match(self::SPEAKS_OF_QUANTITY, $folded) === 1;

                foreach (self::placed($sentence) as [$written, $start, $end]) {
                    if ($this->isAnEstimate($sentence, $written, $end) && self::claims($sentence, $written, $start, $end, $ofQuantity)) {
                        $given[$written] = true;
                    }
                }
            }
        }

        return array_map(strval(...), array_keys($given));
    }

    /** Is this number the value of an estimate here, and of nothing that was measured? */
    private function isAnEstimate(string $text, string $written, int $end): bool
    {
        $key = self::normalise($written);

        if ($key === null) {
            return false;
        }

        $scale = self::scaleAfter($text, $end);
        $scaled = $scale === null ? $key : (string) self::normalise(number_format((float) $key * $scale, 6, '.', ''));

        // A fall is written without its sign: "down 12.5%".
        foreach (array_unique([$key, $scaled, '-'.ltrim($scaled, '-')]) as $value) {
            if (isset($this->estimated[$value]) && ! isset($this->exact[$value])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a number that equals an estimate is that figure, and not a count, a day or a year.
     *
     * A quantity is often a small whole number, so size alone does not settle it as it does above. One
     * counts where a unit stands behind it, or where nothing does and the sentence speaks of a quantity:
     * "120 units" and "the quantity was 120", and neither "120 customers" nor "120 days".
     */
    private static function claims(string $text, string $written, int $start, int $end, bool $ofQuantity): bool
    {
        $key = (string) self::normalise($written);
        $after = substr($text, $end);

        return match (true) {
            self::carriesUnit($text, $start, $end), self::scaleAfter($text, $end) !== null => true,
            preg_match('/^'.self::GAP.self::UNIT_OF_QUANTITY.'(?![\p{L}])/ui', $after) === 1 => true,
            self::isAYear($written, $key) => false,
            self::isSmall($key) => $ofQuantity && preg_match('/^'.self::GAP.'(?:$|[.,;:!?)\x{060C}\x{061B}])/u', $after) === 1,
            default => true,
        };
    }

    private static function isSmall(string $key): bool
    {
        return abs((float) $key) < self::SMALL && (float) $key === floor((float) $key);
    }

    /**
     * A year. Written bare, with no thousands separator and no decimals — a figure of two thousand and
     * twenty-six is written `2,026`, and is still checked.
     */
    private static function isAYear(string $written, string $key): bool
    {
        return preg_match('/^\d{4}$/', str_replace(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $written)) === 1
            && (float) $key >= 1900 && (float) $key <= 2100;
    }

    /**
     * Is this number written beside a currency or a percent sign?
     *
     * Either side counts: a figure is written "950 KWD" in English prose and "KWD 950" in the
     * application's own phrasing, and Arabic puts the currency word on the right of a number
     * that is itself laid out right to left.
     */
    private static function carriesUnit(string $text, int $start, int $end): bool
    {
        $after = substr($text, $end);
        $before = substr($text, 0, $start);

        // An optional scale word may stand between the figure and its unit: in "12 million
        // KWD" the currency is nine characters past the digits, and this used to look two.
        $scale = '(?:'.self::scalePattern().'\\b'.self::GAP.')?';

        return preg_match('/^'.self::GAP.$scale.'(?:'.self::PERCENT.'|'.self::CODES.'\\b|'.self::MONEY.')/u', $after) === 1
            || preg_match('/(?:'.self::CODES.'|'.self::MONEY.')'.self::GAP.$scale.'$/u', $before) === 1;
    }

    /**
     * The multiplier a scale word immediately after this figure names, or null for none.
     *
     * Longest first, so "millions" is not read as "m" with a stray "illions" behind it.
     */
    private static function scaleAfter(string $text, int $end): ?int
    {
        if (preg_match('/^'.self::GAP.'('.self::scalePattern().')\\b/ui', substr($text, $end), $found) !== 1) {
            return null;
        }

        return self::SCALES[mb_strtolower($found[1])] ?? null;
    }

    /** The scale words as one alternation, longest first. */
    private static function scalePattern(): string
    {
        static $pattern = null;

        if ($pattern === null) {
            $words = array_keys(self::SCALES);
            usort($words, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
            $pattern = '(?:'.implode('|', array_map(static fn (string $word): string => preg_quote($word, '/'), $words)).')';
        }

        return $pattern;
    }

    /**
     * Every number in the text, with where it sits, so its neighbours can be read.
     *
     * @return list<array{0: string, 1: int, 2: int}> the number as written, the byte offset it
     *                                                starts at, and the byte offset after it
     */
    private static function placed(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $found, PREG_OFFSET_CAPTURE);

        $placed = [];

        foreach ($found[0] as [$raw, $offset]) {
            // Grouped numbers may be spaced ("412 556.23"), so the pattern allows a space and
            // a match can end in whitespace it does not own. The figure is what trimming leaves.
            $written = trim($raw);

            if (preg_match('/\d/u', $written) !== 1) {
                continue;
            }

            $start = $offset + strlen($raw) - strlen(ltrim($raw));

            $placed[] = [$written, $start, $start + strlen($written)];
        }

        return $placed;
    }

    /**
     * @return list<string>
     */
    public static function numbersIn(string $text): array
    {
        return array_map(static fn (array $one): string => $one[0], self::placed($text));
    }

    /** A number as a comparable string, or null when it is not one. */
    public static function normalise(string $written): ?string
    {
        // Arabic-Indic digits and separators, written as the reader sees them.
        $latin = strtr($written, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '٬' => ',',
        ]);

        $bare = str_replace([',', ' ', "\u{00A0}", "\u{202F}"], '', $latin);

        if (! is_numeric($bare)) {
            return null;
        }

        // Trailing zeros carry no information about the value: 500.000 is 500.
        $value = (float) $bare;

        if (! is_finite($value)) {
            return null;
        }

        $formatted = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return $formatted === '' || $formatted === '-' ? '0' : $formatted;
    }
}
