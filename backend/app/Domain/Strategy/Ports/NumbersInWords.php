<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Whether every number in what a model wrote stands in what it was given. One that does not is made up, or worked out by it.
 *
 * A number is one wherever it stands: beside a letter, as the Arabic "and" does, behind a currency, or written
 * out in words, where all the words of one number are read together. Where it is told as less than nought, what was
 * given has to be less than nought too. Out of a hundred, a part and a multiple are held against what says the same.
 */
final class NumbersInWords
{
    /** Two years with a dash between them are no loss. */
    private const IN_DIGITS = '(?:(?<!\p{N})[-−])?\d(?:[\d,.]*\d)?|[\p{No}\p{Nl}]';

    private const SHORT = ['k' => '1000', 'm' => '1000000', 'mn' => '1000000', 'b' => '1000000000', 'bn' => '1000000000'];

    /** By what a number before them is multiplied. */
    private const SCALES = [
        'hundred' => '100', 'hundreds' => '100', 'thousand' => '1000', 'thousands' => '1000', 'million' => '1000000', 'millions' => '1000000', 'billion' => '1000000000', 'billions' => '1000000000',
        'trillion' => '1000000000000', 'trillions' => '1000000000000', 'dozen' => '12', 'dozens' => '12',
        'مئه' => '100', 'مائه' => '100', 'ميه' => '100', 'مئات' => '100', 'الف' => '1000', 'الاف' => '1000', 'الوف' => '1000', 'مليون' => '1000000', 'ملايين' => '1000000',
        'مليار' => '1000000000', 'مليارات' => '1000000000', 'بليون' => '1000000000', 'بلايين' => '1000000000', 'تريليون' => '1000000000000', 'تريليونات' => '1000000000000',
        ...self::AFTER_A_NUMBER,
    ];

    /** After a number one of them, as in "fifty thousand"; by itself two, as in "two thousand dinars", which is written the same. */
    private const AFTER_A_NUMBER = ['الفا' => '1000', 'مليونا' => '1000000', 'مليارا' => '1000000000', 'بليونا' => '1000000000', 'تريليونا' => '1000000000000'];

    /** Two of a scale, in one word. */
    private const TWO_OF = [
        'الفان' => '1000', 'الفين' => '1000', 'الفي' => '1000', 'مليونان' => '1000000', 'مليونين' => '1000000', 'مليوني' => '1000000', 'ملياران' => '1000000000', 'مليارين' => '1000000000', 'ملياري' => '1000000000',
        'بليونان' => '1000000000', 'بليونين' => '1000000000', 'بليوني' => '1000000000', 'تريليونان' => '1000000000000', 'تريليونين' => '1000000000000', 'تريليوني' => '1000000000000',
    ];

    /** "One" by itself is seldom a number and is read only together with others. */
    private const WORDS = [
        'zero' => '0', 'nought' => '0', 'nil' => '0', 'one' => '1',
        'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9', 'ten' => '10', 'eleven' => '11', 'twelve' => '12', 'thirteen' => '13', 'fourteen' => '14',
        'fifteen' => '15', 'sixteen' => '16', 'seventeen' => '17', 'eighteen' => '18', 'nineteen' => '19', 'twenty' => '20', 'thirty' => '30', 'forty' => '40', 'fifty' => '50', 'sixty' => '60', 'seventy' => '70',
        'eighty' => '80', 'ninety' => '90',
        'صفر' => '0', 'صفرا' => '0', 'واحد' => '1', 'واحده' => '1', 'احد' => '1', 'احدى' => '1',
        'اثنان' => '2', 'اثنين' => '2', 'اثنتان' => '2', 'اثنتين' => '2', 'اثنا' => '2', 'اثني' => '2', 'اثنتا' => '2', 'اثنتي' => '2',
        'ثلاثه' => '3', 'ثلاث' => '3', 'اربعه' => '4', 'اربع' => '4', 'خمسه' => '5', 'خمس' => '5', 'سته' => '6', 'ست' => '6',
        'سبعه' => '7', 'سبع' => '7', 'ثمانيه' => '8', 'ثماني' => '8', 'ثمان' => '8', 'تسعه' => '9', 'تسع' => '9', 'عشره' => '10', 'عشر' => '10', 'عشرون' => '20', 'عشرين' => '20', 'ثلاثون' => '30', 'ثلاثين' => '30',
        'اربعون' => '40', 'اربعين' => '40', 'خمسون' => '50', 'خمسين' => '50', 'ستون' => '60', 'ستين' => '60', 'سبعون' => '70', 'سبعين' => '70', 'ثمانون' => '80', 'ثمانين' => '80', 'تسعون' => '90', 'تسعين' => '90',
        'مئتان' => '200', 'مئتين' => '200', 'مئتا' => '200', 'مئتي' => '200', 'مائتان' => '200', 'مائتين' => '200', 'مائتا' => '200', 'مائتي' => '200',
        'ثلاثمئه' => '300', 'ثلاثمائه' => '300', 'اربعمئه' => '400', 'اربعمائه' => '400', 'خمسمئه' => '500', 'خمسمائه' => '500',
        'ستمئه' => '600', 'ستمائه' => '600', 'سبعمئه' => '700', 'سبعمائه' => '700', 'ثمانمئه' => '800', 'ثمانمائه' => '800', 'تسعمئه' => '900', 'تسعمائه' => '900',
        // Two of what is counted, in one word.
        ...self::PAIRS,
    ];

    private const PAIRS = [
        'يومان' => '2', 'يومين' => '2', 'اسبوعان' => '2', 'اسبوعين' => '2', 'شهران' => '2', 'شهرين' => '2', 'سنتان' => '2', 'سنتين' => '2', 'عامان' => '2', 'عامين' => '2', 'ساعتان' => '2', 'ساعتين' => '2',
        'مرتان' => '2', 'مرتين' => '2', 'twice' => '2', 'ديناران' => '2', 'دينارين' => '2', 'ريالان' => '2', 'ريالين' => '2', 'درهمان' => '2', 'درهمين' => '2', 'دولاران' => '2', 'دولارين' => '2',
        'عميلان' => '2', 'عميلين' => '2', 'طلبان' => '2', 'طلبين' => '2', 'فرعان' => '2', 'فرعين' => '2', 'سوقان' => '2', 'سوقين' => '2',
    ];

    private const PARTS = [
        'half' => '0.5', 'halved' => '0.5', 'halves' => '0.5', 'halving' => '0.5', 'نصف' => '0.5', 'نصفا' => '0.5', 'نصفي' => '0.5',
        'ثلث' => '0.3333', 'ثلثا' => '0.6667', 'ثلثي' => '0.6667', 'ثلثان' => '0.6667', 'ثلثين' => '0.6667', 'ربع' => '0.25', 'ثلاثه ارباع' => '0.75', 'سدس' => '0.1667',
    ];

    /** "Ten times" stands with its number and is that number; many times without one is a multiple nobody told. */
    private const MULTIPLES = [
        'double' => '2', 'twice as' => '2', 'twice the' => '2', 'doubled' => '2', 'doubles' => '2', 'doubling' => '2', 'twofold' => '2', 'triple' => '3', 'tripled' => '3', 'triples' => '3', 'tripling' => '3', 'threefold' => '3', 'fourfold' => '4', 'fivefold' => '5', 'tenfold' => '10',
        'ضعفان' => '2', 'ضعفين' => '2', 'ضعفي' => '2', 'ضعفا' => '2', 'الى الضعف' => '2', 'بمقدار الضعف' => '2', 'بنسبه الضعف' => '2', 'بمعدل الضعف' => '2', 'ضعف ما' => '2', 'ضعف عدد' => '2',
        'تضاعف' => '2', 'تضاعفت' => '2', 'يتضاعف' => '2', 'تتضاعف' => '2', 'سيتضاعف' => '2', 'ستتضاعف' => '2', 'يضاعف' => '2', 'سيضاعف' => '2', 'ستضاعف' => '2', 'مضاعفه' => '2',
        'اضعاف' => '0', 'اضعافا' => '0',
    ];

    /** The parts of a whole that English writes in two words. An ordinal, or a quarter of a year, is none. */
    private const IN_TWO_WORDS = '(?<many>a|one|two|three|four)[\s-]+(?:(?<of>thirds|fifths|tenths)|(?<of>third|fifth|tenth)(?=\s+(?:of|more|less|fewer|higher|lower|larger|smaller|off)\b|\s*(?:[.,;:!?)]|$))|(?<of>quarters?)(?=\s+(?:of(?!\s+(?:the\s+|a\s+)?year)|more|less|fewer)\b))';

    private const WHOLE = ['third' => 3, 'thirds' => 3, 'quarter' => 4, 'quarters' => 4, 'fifth' => 5, 'fifths' => 5, 'tenth' => 10, 'tenths' => 10];

    /** What makes half or a quarter a span of time. */
    private const OF_THE_YEAR = '(?!\s+(?:ال)?(?:اول|ثاني|ثالث|رابع|اخير|حالي|قادم|ماضي|مقبل|سابق|سنوي|سنويه|سنويا|سنه|عام)(?!\p{L}))';

    /** What Arabic writes together with the word that follows. */
    private const JOINED = '(?<and>[وف]?)(?<before>[بلك]?(?:ال|لل)?)';

    /** @internal */
    public const NUMBER = 'number';

    /** @internal */
    public const PART = 'part';

    /** @internal */
    public const MULTIPLE = 'multiple';

    /** How far a number told shorter may stand from the one that was given, out of a hundred of that. */
    private const SHORTER_BY = 5;

    /**
     * @param  mixed  $given  everything that was laid before it
     * @return list<string> numbers nobody gave it
     */
    public static function strange(string $text, mixed $given): array
    {
        $names = $known = [];
        self::gather(json_decode(json_encode($given, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING), $names, $known);

        // A name it was given may be said again as it is.
        foreach (array_keys($names) as $name) {
            $text = (string) preg_replace('/(?<![\p{L}\p{N}])'.preg_quote((string) $name, '/').'(?![\p{L}\p{N}])/u', ' ', $text);
        }

        return array_values(array_unique(array_column(array_filter(self::in($text), static fn (array $one): bool => ! array_any($known, static fn (array $it): bool => self::says($it, $one))), 'as')));
    }

    /**
     * @param  array<array-key, true>  $names  what is called so: a key with a digit in it is no number
     * @param  list<array<string, mixed>>  $known
     */
    private static function gather(mixed $given, array &$names, array &$known): void
    {
        if (is_array($given)) {
            foreach ($given as $key => $one) {
                // The place of a row in a list was not said to anybody.
                array_is_list($given) || self::gather((string) $key, $names, $known);
                self::gather($one, $names, $known);
            }

            return;
        }

        $text = is_bool($given) ? '' : (string) $given;

        if (preg_match('/^(?=\D*\d)[\p{L}_][\p{L}\p{N}_.:-]*$/u', $text) === 1) {
            $names[$text] = true;

            return;
        }

        foreach (self::in($text) as $one) {
            array_push($known, $one, ...$one['beside']);
        }
    }

    /**
     * Whether what was given says what is told.
     *
     * @param  array<string, mixed>  $given
     * @param  array<string, mixed>  $told
     */
    private static function says(array $given, array $told): bool
    {
        $hundredfold = $told['value']->multipliedBy(100);

        return match ($told['kind']) {
            self::NUMBER => $given['kind'] === self::PART ? ! $told['is_share'] && $given['value']->isEqualTo($told['value'])
                : $given['kind'] === self::NUMBER && (! $told['is_less'] || $given['is_less']) && (! $told['is_share'] || $given['is_share']) && self::isNear($given['value'], $told),
            // A third is 33 or 33.3 out of a hundred.
            self::PART => $given['kind'] !== self::MULTIPLE && ($given['is_share'] ? $given['value']->minus($hundredfold)->abs()->isLessThan(1) : $given['value']->isEqualTo($told['value'])),
            // Twice as much is a hundred out of a hundred more.
            default => $given['kind'] === self::MULTIPLE ? $given['value']->isEqualTo($told['value'])
                : $given['is_share'] && $told['value']->isPositive() && ($given['value']->isEqualTo($hundredfold) || $given['value']->isEqualTo($hundredfold->minus(100))),
        };
    }

    /**
     * Told shorter than it was given: rounded to as many places as were written, as long as little is lost by it.
     *
     * @param  array<string, mixed>  $told
     */
    private static function isNear(BigDecimal $given, array $told): bool
    {
        return $given->isEqualTo($told['value']) || ($given->dividedBy($told['step'], 0, RoundingMode::HalfUp)->multipliedBy($told['step'])->isEqualTo($told['value'])
            && $given->minus($told['value'])->abs()->multipliedBy(100)->isLessThanOrEqualTo($given->multipliedBy(self::SHORTER_BY)));
    }

    /**
     * Every number of a text, with all that belongs to one read together.
     *
     * `step` is the last place it was written to, and `beside` what its pieces say apart, where they might as well be numbers of their own.
     *
     * @return list<array{as: string, kind: string, value: BigDecimal, step: BigDecimal, is_less: bool, is_share: bool, beside: list<array<string, mixed>>}>
     */
    private static function in(string $text): array
    {
        $text = self::plain($text);
        $words = array_keys(self::SCALES + self::TWO_OF + self::WORDS + self::MULTIPLES);
        $parts = array_keys(self::PARTS);
        $any = static fn (array $of): string => implode('|', array_map(static fn (string|int $one): string => str_replace(' ', '\s+', (string) $one), self::longestFirst($of)));
        preg_match_all(
            '/(?J)(?<digits>'.self::IN_DIGITS.')(?:(?<short>'.implode('|', array_keys(self::SHORT)).')(?![\p{L}\p{N}]))?|(?<![\p{L}-])'.self::IN_TWO_WORDS.'(?!\p{L})'
            .'|(?<!\p{L})'.self::JOINED.'(?:(?<word>'.$any($words).')(?!\p{L})|(?<part>'.$any($parts).')(?!\p{L})'.self::OF_THE_YEAR.')/u',
            $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL,
        );
        [$told, $open] = [[], null];

        foreach ($found as $one) {
            $piece = self::piece($one, $text);

            if ($piece === null) {
                continue;
            }

            if ($open === null || ! $open->takes($piece, trim(substr($text, $open->end, $piece['at'] - $open->end)))) {
                $open === null || $told[] = $open;
                $open = new NumberRead($piece);
            }
        }

        $open === null || $told[] = $open;

        return self::told($told, $text);
    }

    /**
     * @param  list<NumberRead>  $all
     * @return list<array<string, mixed>>
     */
    private static function told(array $all, string $text): array
    {
        $told = [];

        foreach ($all as $at => $one) {
            $isShare = static fn (NumberRead $of): bool => preg_match('/\G\s*%/u', $text, $its, 0, $of->end) === 1;
            $next = $all[$at + 1] ?? null;

            // By itself it is a word like any other.
            if ($one->isOnlyOne() && ! $isShare($one)) {
                continue;
            }

            $told[] = [
                'as' => substr($text, $one->at, $one->end - $one->at), 'kind' => $one->kind, 'value' => $one->value(), 'step' => $one->step(), 'is_less' => $one->isLess,
                // "10 to 12%": the sign stands behind the last of them.
                'is_share' => $isShare($one) || ($next !== null && $isShare($next) && preg_match('/^\s*(?:[-–—]|to|and|or|الى|و|او)\s*$/u', substr($text, $one->end, $next->at - $one->end)) === 1),
                'beside' => [],
            ];

            foreach ($one->apart as [$value, $step]) {
                $told[array_key_last($told)]['beside'][] = ['as' => '', 'kind' => self::NUMBER, 'value' => $value, 'step' => $step, 'is_less' => false, 'is_share' => false];
            }
        }

        return $told;
    }

    /**
     * @param  array<array-key, array{0: string|null, 1: int}>  $one
     * @return array<string, mixed>|null null where the word stands for something else here
     */
    private static function piece(array $one, string $text): ?array
    {
        $of = static fn (string $group): ?string => ($one[$group][0] ?? null) === null ? null : (string) preg_replace('/\s+/u', ' ', $one[$group][0]);
        [$as, $at] = $one[0];
        $its = ['at' => $at, 'end' => $at + strlen($as), 'and' => ($of('and') ?? '') === 'و', 'bare' => $of('and') !== 'ف' && in_array($of('before') ?? '', ['', 'ال'], true), 'arabic' => preg_match('/\p{Arabic}/u', $as) === 1, 'is_less' => false, 'kind' => self::NUMBER];
        $word = $of('word');

        // "One" and "and one" are written the same, and only before ten is it the second.
        if ($word === 'احد' && preg_match('/\G\s+عشر/u', $text, $ten, 0, $its['end']) !== 1) {
            $its['and'] = false;
        }

        if (($digits = $of('digits')) !== null) {
            return [...$its, 'is' => 'digits', 'value' => self::digits($digits), 'scale' => self::SHORT[$of('short') ?? ''] ?? null, 'is_less' => preg_match('/^[-−]/u', $digits) === 1];
        }

        if (($of('many')) !== null) {
            $many = self::WORDS[$of('many')] ?? '1';

            return [...$its, 'is' => 'part', 'kind' => self::PART, 'value' => (string) BigDecimal::of($many)->dividedBy(self::WHOLE[$of('of')], 4, RoundingMode::HalfUp)->strippedOfTrailingZeros()];
        }

        if (($part = $of('part')) !== null) {
            $before = substr($text, 0, $at);
            // "The quarter", "every quarter" and "the first half" are spans of time.
            $isTime = ($part === 'ربع' && (preg_match('/كل\s+$/u', $before) === 1 || in_array($of('before'), ['ال', 'لل', 'كال'], true)))
                || ($part === 'half' && (preg_match('/\b(?:first|second|last|this|next)\s+$/u', $before) === 1 || preg_match('/\G[\s-]*year/u', $text, $year, 0, $its['end']) === 1));

            return $isTime ? null : [...$its, 'is' => 'part', 'kind' => self::PART, 'value' => self::PARTS[$part]];
        }

        return match (true) {
            isset(self::MULTIPLES[$word]) => preg_match('/\G[\s-]*check/u', $text, $check, 0, $its['end']) === 1 ? null : [...$its, 'is' => 'multiple', 'kind' => self::MULTIPLE, 'value' => self::MULTIPLES[$word]],
            isset(self::SCALES[$word]) => [...$its, 'is' => 'scale', 'value' => self::SCALES[$word], 'alone' => isset(self::AFTER_A_NUMBER[$word]) ? 2 : 1],
            isset(self::TWO_OF[$word]) => [...$its, 'is' => 'two_of', 'value' => self::TWO_OF[$word], 'alone' => 2],
            // To begin "from nought" is no figure.
            self::WORDS[$word] === '0' && preg_match('/\p{Arabic}/u', $word) === 1 && preg_match('/من\s+$/u', substr($text, 0, $at)) === 1 && $of('before') === 'ال' => null,
            default => [...$its, 'is' => 'word', 'value' => self::WORDS[$word]],
        };
    }

    /** One way of writing it, whatever marks, digits and forms of a letter it came with. */
    private static function plain(string $text): string
    {
        // With its mark it is one of them and not two, and double and not weak.
        $text = (string) preg_replace(['/\p{Cf}/u', '/(ألف|الف|مليون|مليار|بليون|تريليون)(?:\x{064B}ا|ا\x{064B})/u', '/ضِعْ?ف(?!\p{L})/u'], ['', '$1', 'ضعفي'], $text);
        // To weaken is not to multiply, though it loses its mark below.
        $text = strtr(mb_strtolower(str_replace('إضعاف', 'توهين', $text)), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',', '٪' => '%',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه',
        ]);
        $text = (string) preg_replace('/[\x{0640}\x{064B}-\x{0652}\x{0670}]/u', '', $text);
        $text = (string) preg_replace('/(?<!\p{L})(?:بال|(?:في|من)\s+ال)(?:مئه|مائه|ميه)(?!\p{L})|(?<!\p{L})(?:percent|per\s+cent|pct)(?!\p{L})/u', '%', $text);

        // The parts of a day are numbers of their own.
        return (string) preg_replace('/(\d{4})-(\d{2})-(\d{2})/', '$1 $2 $3', $text);
    }

    /**
     * @param  list<array-key>  $words
     * @return list<string>
     */
    private static function longestFirst(array $words): array
    {
        usort($words, static fn (string $one, string $other): int => strlen($other) <=> strlen($one));

        return $words;
    }

    /** Without sign and separators. A sign that is a number by itself, like that of a half, is only equal to itself. */
    private static function digits(string $number): string
    {
        $digits = str_replace([',', '−', '-'], '', $number);

        if (preg_match('/^[\d.]+$/', $digits) !== 1) {
            return mb_ord($digits).'.0000001';
        }

        return substr_count($digits, '.') > 1 ? str_replace('.', '', $digits) : $digits;
    }
}
