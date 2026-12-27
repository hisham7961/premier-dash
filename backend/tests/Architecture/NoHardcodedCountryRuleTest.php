<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ResourceBundle;
use SplFileInfo;

/**
 * No country's law is written in the code.
 *
 * What a place asks for, at what rate and by which day comes from a rule somebody cited, reviewed
 * and approved, and it changes without a release. A condition on the code of a country, or a rate
 * beside its name, would answer for that country for ever, with no source, no date and nobody who
 * approved it.
 *
 * So no source names a place at all, outside a list that says why each file does and what it does
 * with it. The scan reads what the code says and not its comments. What it cannot see is a rule
 * that arrives under another name, such as a currency standing for the country that issues it.
 */
final class NoHardcodedCountryRuleTest extends TestCase
{
    private const BACKEND = __DIR__.'/../..';

    /** Everything a country's rule could be written in and still run. */
    private const SOURCES = ['app', 'config', 'database/seeders', 'routes'];

    /** A place is written down, by its code or by its name. */
    private const NAMED = 'named';

    /** Something is asked whether it is that place. */
    private const COMPARED = 'compared';

    /** A number stands in the same brackets as a place. */
    private const NUMBERED = 'numbered';

    /** A tax is written down with its rate. */
    private const TAXED = 'taxed';

    /**
     * The files that name a place, what each does with it, and why that is no rule.
     *
     * What a file does is held exactly: one that begins to compare, or to give a place a number, is
     * found although it is on the list, and one that stopped has to leave it.
     *
     * @var array<string, array{0: list<string>, 1: string}>
     */
    private const NAMES_A_PLACE = [
        'app/Domain/Connect/Adapters/Shapes/AppSales.php' => [
            [self::NAMED],
            'Codes of Apple for what was sold in its store, some of which look like a country. No place is asked for.',
        ],
        'app/Domain/Connect/Adapters/Shapes/FedEx.php' => [
            [self::NAMED],
            'Codes of FedEx for what happened to a parcel, given up and turned round among them, some of which look like a country. No place is asked for.',
        ],
        'app/Domain/Connect/Adapters/Shapes/Parcels.php' => [
            [self::NAMED],
            'China keeps one clock although the list of zones holds two of it: which hour a carrier meant who tells it without a zone.',
        ],
        'app/Domain/Connect/Files/Kinds/Kinds.php' => [
            [self::NAMED, self::NUMBERED],
            'The invented line of a table somebody fills in: a country in its column, beside an amount and a number in theirs. Nothing asks for it.',
        ],
        'app/Domain/Connect/Files/Shapes/KnownCodes.php' => [
            [self::NAMED],
            'Leaves out what the list of the language data holds beside countries, the Union among them, so that a file is asked what it means.',
        ],
        'app/Domain/Intelligence/Seasons/Seasons.php' => [
            [self::NAMED, self::NUMBERED],
            'On which day of the calendar a country keeps its national day, beside the month and the number of days. It says when people buy otherwise and asks nothing of anybody.',
        ],
        'app/Domain/Research/Search/KnownLists.php' => [
            [self::NAMED],
            'Whose public search it is. It is offered on a page and is on for nobody until somebody adds it.',
        ],
        'app/Domain/Research/Search/SearchService.php' => [
            [self::NAMED],
            'The places one search service takes as a place. For any other it is asked without one.',
        ],
        'app/Domain/Strategy/Discovery/SiteSeen.php' => [
            [self::NAMED],
            'Endings of addresses that are letters of a country and are sold to everybody, so that nobody is taken to be there.',
        ],
        'app/Domain/Strategy/Discovery/Vocabulary.php' => [
            [self::NAMED],
            'What people call a country beside its name, so that a plan for it is known by any of them and does not leave. No country is treated otherwise than another.',
        ],
        'app/Domain/Sync/Practice/StoryInOdooWords.php' => [
            [self::NAMED],
            'A company of invention lies somewhere, as one in Odoo does. Nothing follows from where.',
        ],
        'app/Domain/Sync/Support/CountryCodes.php' => [
            [self::NAMED],
            'Odoo hands over the name of a country and not its code. This turns the one into the other.',
        ],
        'app/Domain/Ai/Answer/AmountsInWords.php' => [
            [self::NAMED],
            'What stands before a currency in a sentence, as in "Kuwaiti dinars", so that the amount beside it is read. No place is treated otherwise than another.',
        ],
        'app/Domain/Workforce/Academy/Place/PlaceOfPractice.php' => [
            [self::NAMED],
            'Where the company of invention lies in which an employee is tried. Its law is of invention as well and stands beside it as an approved rule.',
        ],
        'app/Domain/Workforce/Plans/Asked.php' => [
            [self::NAMED],
            'Countries offered first where a request names none. Any other can be named, and nothing follows from standing here.',
        ],
        'app/Domain/Workforce/Plans/WordsOfARequest.php' => [
            [self::NAMED],
            'The Arabic name of one country is a common word as well, so it is not read out of a sentence as a place.',
        ],
        'app/Domain/Odoo/Fixtures/DemoDatasetGenerator.php' => [
            [self::NAMED, self::COMPARED, self::NUMBERED, self::TAXED],
            'Invented companies with invented customers and taxes, in the shape Odoo would send them. No figure of a real company passes through it.',
        ],
        'app/Domain/Legal/Filings/LayoutPlace.php' => [
            [self::NAMED],
            'The letters a date is laid out with, `MM` for the month among them, which is a country\'s code as well. No country is meant.',
        ],
        'app/Domain/Legal/Packs/FirstPlaces.php' => [
            [self::NAMED],
            'What the first places are called and where each lies, and nothing of their law.',
        ],
        'app/Domain/Legal/Modules/Records/Places.php' => [
            [self::NAMED],
            'Which countries lie in a region that a contract names. Geography and not law.',
        ],
        'app/Domain/Legal/Modules/Requirements/PrivacyRegime.php' => [
            [self::NAMED],
            'The code a bloc is set up under. Whether its regulation reaches a company is determined by a person, and what it asks for comes from approved rules.',
        ],
        'app/Domain/Legal/Tax/UsClassification.php' => [
            [self::NAMED],
            'The words for a classification a person records. What follows from it is an approved rule\'s to say.',
        ],
        'app/Console/Commands/GenerateOpenApi.php' => [
            [self::NAMED],
            'Takes a country as its example where it describes the registry of places to whoever reads the API.',
        ],
    ];

    /**
     * Letters that are no country where they stand.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const NOT_A_PLACE_HERE = [
        'app/Domain/Ai/Research/RulesInBrief.php' => ['TO', 'the upper end of a part of the profit'],
        'app/Console/Commands/OdooSyncStatus.php' => ['NO', 'the word no'],
        'app/Console/Commands/OdooTestConnection.php' => ['NO', 'the word no'],
        'app/Domain/Ai/Attachments/Readers/PdfReader.php' => ['BT', 'what opens a piece of text inside a PDF'],
        'app/Domain/Support/Pdf/StampedPdf.php' => ['AF', 'the entry of a PDF for the files that go with it'],
        'app/Domain/Intelligence/Told/ToldDimensions.php' => ['AI', 'artificial intelligence, as a kind of cost'],
        'app/Domain/Legal/Products/ProductSafety.php' => ['AE', 'the first letters of the number of an adverse event'],
        'app/Domain/Sync/Mappers/SalesOrderMapper.php' => ['SO-', 'the first letters of the number of a sales order'],
    ];

    /** Arabic for a country and for an ordinary word: Mali is also "financial". */
    private const ALSO_AN_ORDINARY_WORD = ['ML'];

    /** The groups of countries a rule could be written for. */
    private const BLOCS = ['EU', 'EEA', 'GCC'];

    /** What a country is called in short, which the language data does not hold. */
    private const SHORT_NAMES = ['UAE', 'KSA', 'Emirati', 'Kuwaiti', 'Saudi', 'Omani', 'Bahraini', 'Qatari', 'Iraqi', 'Syrian', 'Wyoming', 'New Jersey', 'Dubai', 'Abu Dhabi'];

    #[Test]
    public function no_country_has_a_rule_in_the_code(): void
    {
        $found = [];

        foreach (self::sources() as $file => $source) {
            $signs = self::signsIn($source, self::NOT_A_PLACE_HERE[$file][0] ?? null);

            if ($signs !== []) {
                $found[$file] = $signs;
            }
        }

        $listed = array_map(static fn (array $entry): array => $entry[0], self::NAMES_A_PLACE);
        ksort($listed);

        self::assertSame(
            $listed,
            $found,
            'A place is named, compared with or given a number in the code. What a country asks for belongs to an approved rule. '
            .'A file that names a place for another reason goes on the list with that reason, and one that no longer does leaves it.',
        );
    }

    #[Test]
    public function letters_are_let_through_only_where_they_still_stand(): void
    {
        foreach (self::NOT_A_PLACE_HERE as $file => [$letters, $meaning]) {
            $path = self::BACKEND.'/'.$file;

            self::assertFileExists($path);
            self::assertSame(
                [self::NAMED],
                self::signsIn((string) file_get_contents($path)),
                "{$letters} is let through in {$file} as {$meaning}, and nothing there reads like a place any more.",
            );
        }
    }

    /** @param  list<string>  $signs */
    #[Test]
    #[DataProvider('plantedRules')]
    public function a_rule_somebody_plants_is_found(string $source, array $signs): void
    {
        self::assertSame($signs, self::signsIn('<?php '.$source));
    }

    /**
     * Rules of invented content, written the ways such a thing gets written.
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function plantedRules(): array
    {
        return [
            'a condition on a code' => ['if ($place->code === \'SA\') { return $this->zakat($base); }', [self::NAMED, self::COMPARED]],
            'a condition the other way round' => ['return "KW" != $entity->country_code;', [self::NAMED, self::COMPARED]],
            'a list of codes' => ['if (in_array($code, [\'AE\', \'OM\'], true)) { $this->register(); }', [self::NAMED]],
            'a level of a country' => ['if (str_starts_with($code, \'US-\')) { $this->federal(); }', [self::NAMED]],
            'a case' => ['switch ($code) { case \'IQ\': $this->file(); }', [self::NAMED, self::COMPARED]],
            'rates by country' => ['const RATES = [\'SA\' => \'0.15\', \'AE\' => \'0.05\'];', [self::NAMED, self::NUMBERED]],
            'a rate by country, further in' => ['const RULES = [\'KW\' => [\'filing\' => [\'days\' => 105]]];', [self::NAMED, self::NUMBERED]],
            'a rate by country in a match' => ['$rate = match ($code) { \'QA\' => 10, default => 0 };', [self::NAMED, self::NUMBERED]],
            'a condition in a query' => ['DB::select("select * from t where country_code = \'BH\'");', [self::NAMED]],
            'a country in the name of a constant' => ['const KUWAIT_NATIONAL_LABOUR = 1;', [self::NAMED]],
            'a country in the name of a function' => ['function saudiZakat(): void {}', [self::NAMED]],
            'a sentence that states its law' => ['return \'Bahrain asks for a return every quarter.\';', [self::NAMED]],
            'the same sentence in Arabic' => ['return \'يُطلب إقرار كل ربع سنة في البحرين.\';', [self::NAMED]],
            'a rate no country is named for' => ['private const VAT_RATE = \'0.05\';', [self::TAXED]],
            'a rate under a key' => ['return [\'withholding_percent\' => 5];', [self::TAXED]],
            'a rate in words' => ['return \'Value added tax at 5%\';', [self::TAXED]],
            'a bloc' => ['return $place === \'GCC\';', [self::NAMED, self::COMPARED]],
        ];
    }

    #[Test]
    public function what_is_no_rule_is_left_alone(): void
    {
        foreach ([
            'a clock' => 'return $user->timezone ?: \'Asia/Kuwait\';',
            'a comment' => '// Saudi Arabia asks for a rate of 15%, says somebody in a comment.'."\n".'return null;',
            'a place that is read and not written down' => 'return $place->code === $entity->country_code;',
            'a rate that comes from a rule' => '$vatRate = $rule->outcome[\'rate\'];',
            'a figure of money in Arabic' => 'return \'هذا مبلغ مالي.\';',
            'letters that are no country' => 'return [\'QQ\' => 5];',
            'a currency' => 'return config(\'premier.default_reporting_currency\', \'KWD\');',
        ] as $what => $source) {
            self::assertSame([], self::signsIn('<?php '.$source), "The scan takes {$what} for a country's rule.");
        }
    }

    /**
     * What a source does with places and with rates.
     *
     * @return list<string>
     */
    private static function signsIn(string $source, ?string $notAPlaceHere = null): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn (array|string $token): bool => ! is_array($token) || ! in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true),
        ));

        $signs = [];
        // One entry for every bracket still open: what it holds, and whether its contents belong together.
        $open = [];
        $matchAhead = false;

        foreach ($tokens as $at => $token) {
            $text = is_array($token) ? $token[1] : $token;

            if (is_array($token) && $token[0] === T_MATCH) {
                $matchAhead = true;
            }

            if (in_array($text, ['[', '(', '{', '${', '{$'], true)) {
                $open[] = ['together' => $text === '[' || ($text === '{' && $matchAhead), 'place' => false, 'number' => false];
                $matchAhead = $matchAhead && $text !== '{';

                continue;
            }

            if (in_array($text, [']', ')', '}'], true)) {
                $closed = array_pop($open);

                if ($closed !== null && $closed['together'] && $closed['place'] && $closed['number']) {
                    $signs[self::NUMBERED] = true;
                }

                // What stands in the inner brackets stands in the outer ones too.
                if ($closed !== null && $closed['together'] && $open !== []) {
                    $open[count($open) - 1]['place'] = $open[count($open) - 1]['place'] || $closed['place'];
                    $open[count($open) - 1]['number'] = $open[count($open) - 1]['number'] || $closed['number'];
                }

                continue;
            }

            if (! is_array($token)) {
                continue;
            }

            if (self::isANumber($token) && $open !== []) {
                $open[count($open) - 1]['number'] = true;
            }

            if (self::namesAPlace($token, $notAPlaceHere)) {
                $signs[self::NAMED] = true;

                if ($open !== []) {
                    $open[count($open) - 1]['place'] = true;
                }

                if (self::isAComparison($tokens[$at - 1] ?? null) || self::isAComparison($tokens[$at + 1] ?? null)) {
                    $signs[self::COMPARED] = true;
                }
            }

            if (self::statesATaxRate($token, $tokens[$at + 1] ?? null, $tokens[$at + 2] ?? null)) {
                $signs[self::TAXED] = true;
            }
        }

        return array_values(array_filter(
            [self::NAMED, self::COMPARED, self::NUMBERED, self::TAXED],
            static fn (string $sign): bool => isset($signs[$sign]),
        ));
    }

    /** @param  array{0: int, 1: string, 2: int}  $token */
    private static function namesAPlace(array $token, ?string $notAPlaceHere): bool
    {
        if (in_array($token[0], [T_STRING, T_VARIABLE], true)) {
            // kuwaitRate and KUWAIT_RATE are both "kuwait rate".
            $words = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|_/', ' ', ltrim($token[1], '$'));

            return preg_match(self::namesInEnglish(), $words) === 1;
        }

        if (! in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
            return false;
        }

        // Its own quotes and not those of a query that ends in one.
        $said = $token[0] === T_CONSTANT_ENCAPSED_STRING ? substr($token[1], 1, -1) : $token[1];
        // The literal itself, and whatever a query inside it puts between quotes.
        preg_match_all('/\'([^\']+)\'/', $said, $quoted);

        foreach ([$said, ...$quoted[1]] as $literal) {
            if ($literal !== $notAPlaceHere
                && preg_match('/^([A-Z]{2,3})(?:-[A-Z0-9]{0,5})*$/', $literal, $code) === 1
                && isset(self::codes()[$code[1]])) {
                return true;
            }
        }

        return preg_match(self::namesInEnglish(), $said) === 1 || preg_match(self::namesInArabic(), $said) === 1;
    }

    /** @param  array{0: int, 1: string, 2: int}  $token */
    private static function isANumber(array $token): bool
    {
        return in_array($token[0], [T_LNUMBER, T_DNUMBER], true)
            || ($token[0] === T_CONSTANT_ENCAPSED_STRING && is_numeric(trim($token[1], '\'"')));
    }

    /** @param  array{0: int, 1: string, 2: int}|string|null  $token */
    private static function isAComparison(array|string|null $token): bool
    {
        return is_array($token)
            && in_array($token[0], [T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_IS_EQUAL, T_IS_NOT_EQUAL, T_CASE], true);
    }

    /**
     * A tax with a percentage in a sentence, or a name that says tax and rate and is set to a number.
     *
     * @param  array{0: int, 1: string, 2: int}  $token
     * @param  array{0: int, 1: string, 2: int}|string|null  $next
     * @param  array{0: int, 1: string, 2: int}|string|null  $after
     */
    private static function statesATaxRate(array $token, array|string|null $next, array|string|null $after): bool
    {
        if (! in_array($token[0], [T_STRING, T_VARIABLE, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
            return false;
        }

        $tax = '(?:vat|tax|zakat|withholding|levy|customs|excise|corporate|social)';

        if (preg_match('/(?<![\p{L}])'.$tax.'|ضريب|زكاة/iu', $token[1]) !== 1) {
            return false;
        }

        if (in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)
            && preg_match('/\d(?:[\d.,]*\d)?\s*(?:%|٪|per ?cent|بالمئة|بالمائة)/iu', $token[1]) === 1) {
            return true;
        }

        return preg_match('/'.$tax.'[a-z_]*(?:rate|percent|pct)/i', $token[1]) === 1
            && ($next === '=' || (is_array($next) && $next[0] === T_DOUBLE_ARROW))
            && is_array($after) && self::isANumber($after);
    }

    /** @return array<string, true> The code of every country and of every bloc. */
    private static function codes(): array
    {
        static $codes = null;

        return $codes ??= array_fill_keys([...array_keys(self::countries()), ...self::BLOCS], true);
    }

    private static function namesInEnglish(): string
    {
        static $pattern = null;

        // A clock is named after a city or a country and says nothing about either: Asia/Kuwait.
        return $pattern ??= '/(?<![\p{L}\/])(?:'.self::anyOf([...array_values(self::countries()), ...self::SHORT_NAMES]).')(?![\p{L}\/])/iu';
    }

    private static function namesInArabic(): string
    {
        static $pattern = null;

        if ($pattern === null) {
            $names = [];

            foreach (array_diff(array_keys(self::countries()), self::ALSO_AN_ORDINARY_WORD) as $code) {
                $names[] = (string) Locale::getDisplayRegion('-'.$code, 'ar');
            }

            // Written together with the word before it: and, so, in, like, for.
            $pattern = '/(?<![\p{L}\p{M}])(?:[وفبكل]|لل)?(?:'.self::anyOf($names).')(?![\p{L}\p{M}])/u';
        }

        return $pattern;
    }

    /** @param  list<string>  $names */
    private static function anyOf(array $names): string
    {
        return implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), array_values(array_filter($names))));
    }

    /** @return array<string, string> Code and English name, from the language data PHP ships with. */
    private static function countries(): array
    {
        static $countries = null;

        if ($countries === null) {
            $countries = [];

            foreach (ResourceBundle::create('en', 'ICUDATA-region', true)?->get('Countries') ?? [] as $code => $name) {
                // The same data names groups and placeholders by two letters as well.
                if (preg_match('/^[A-Z]{2}$/', (string) $code) === 1
                    && ! in_array($code, ['AC', 'CP', 'CQ', 'DG', 'EA', 'EU', 'EZ', 'IC', 'QO', 'TA', 'UN', 'XA', 'XB', 'ZZ'], true)) {
                    $countries[(string) $code] = (string) $name;
                }
            }

            self::assertGreaterThan(200, count($countries), 'The language data names too few countries for this scan to mean anything.');
        }

        return $countries;
    }

    /** @return iterable<string, string> */
    private static function sources(): iterable
    {
        $sources = [];

        foreach (self::SOURCES as $directory) {
            $base = self::BACKEND.'/'.$directory;

            self::assertDirectoryExists($base);

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $sources[$directory.substr($file->getPathname(), strlen($base))] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        ksort($sources);

        return $sources;
    }
}
