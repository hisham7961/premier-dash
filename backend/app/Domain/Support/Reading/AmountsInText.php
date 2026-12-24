<?php

declare(strict_types=1);

namespace App\Domain\Support\Reading;

use App\Domain\Money\CurrencyPrecision;
use Brick\Math\BigDecimal;

/**
 * The amounts of money written in a line: a figure with its currency beside it.
 *
 * What a currency is called in English and Arabic comes from the language data and is not written down
 * here. "Dinar", "درهم" and "$" are the money of several places, so one of them alone is an amount only
 * where the paper's own place or company uses a currency of that name, and is then marked as unsure. A
 * figure with no currency is a figure, and an amount written only in words is left alone.
 */
final class AmountsInText
{
    private const FIGURE = '/(?<![\p{L}\d.,٬٫\/\-])(\d{1,3}(?:[,٬،]\d{3})+(?:[.٫]\d{1,3})?|\d{1,3}(?:\.\d{3}){2,}(?:,\d{1,3})?|\d{1,3}\.\d{3},\d{1,3}|\d{1,3}(?: \d{3})+(?:[.,٫]\d{1,3})?|\d+(?:[.,٫]\d{1,3})?)(?![\d%]|[.,٬٫\/]\d|\s*%)/u';

    private const TIMES = [
        'thousand' => 1_000, 'الف' => 1_000, 'الفا' => 1_000, 'الاف' => 1_000,
        'million' => 1_000_000, 'مليون' => 1_000_000, 'مليونا' => 1_000_000, 'ملايين' => 1_000_000,
        'billion' => 1_000_000_000, 'مليار' => 1_000_000_000, 'مليارا' => 1_000_000_000, 'مليارات' => 1_000_000_000,
    ];

    /** How a unit of money is also written: in short, by its sign, and in the plural its language gives it. */
    private const UNITS = [
        'dinar' => 'dinars?', 'dirham' => 'dirhams?|dhs?\.?', 'riyal' => 'ri(?:y)?als?', 'rial' => 'ri(?:y)?als?',
        'dollar' => 'dollars?|\$', 'pound' => 'pounds?|£', 'yen' => 'yen|¥', 'yuan' => 'yuan|¥',
        'دينار' => 'دينار(?:ا|ان|ين)?|دنانير', 'درهم' => 'درهم(?:ا|ان|ين)?|دراهم', 'ريال' => 'ريال(?:ا|ان|ين|ات)?',
        'جنيه' => 'جنيه(?:ا|ان|ين|ات)?', 'دولار' => 'دولار(?:ا|ان|ين|ات)?', 'ليره' => 'لير(?:ه|تان|تين|ات)',
    ];

    /** How a currency is written in short where people use it, which the language data does not hold. */
    private const IN_SHORT = [
        'KWD' => '(?-i:K\.?D\.?)', 'BHD' => '(?-i:B\.?D\.?)', 'JOD' => '(?-i:J\.?D\.?)', 'OMR' => '(?-i:R\.?O\.?)',
        'SAR' => '(?-i:S\.?R\.?)', 'QAR' => '(?-i:Q\.?R\.?)', 'EGP' => '(?-i:L\.?E\.?)', 'GBP' => '(?:pounds?\s+)?sterling',
    ];

    /** @var array{pattern: string, codes: list<list<string>>, signs: array<string, string>}|null */
    private static ?array $names = null;

    /**
     * @param  string|null  $home  the currency of the place or the company the paper belongs to
     * @return list<array{amount: string, currency: string, at: int, length: int, sure: bool}> in the order
     *                                                                                         written; positions in bytes
     *                                                                                         of the folded text
     */
    public static function in(Folded $line, ?string $home = null): array
    {
        if (self::names()['codes'] === [] || preg_match_all(self::FIGURE, $line->text, $figures, PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        $found = [];
        $last = null;

        foreach ($figures[1] as [$figure, $at]) {
            $money = self::isAPart($line->text, $at, strlen($figure)) ? null : self::moneyAt($line, $figure, $at, $home === null ? null : mb_strtoupper($home));

            if ($money === null) {
                continue;
            }

            // "Article 5 KWD 100": one name between two figures, and nothing says whose it is.
            if ($last !== null && $money['at'] < $found[$last]['at'] + $found[$last]['length']) {
                $found[$last]['sure'] = $money['sure'] = false;
            }

            $found[] = $money;
            $last = count($found) - 1;
        }

        return $found;
    }

    /** Whether a figure that could not be read stands right beside this one, which may then be half of a longer one. */
    private static function isAPart(string $folded, int $at, int $length): bool
    {
        return str_ends_with(rtrim(substr($folded, 0, $at)), Folded::LEFT_OUT)
            || str_starts_with(ltrim(substr($folded, $at + $length)), Folded::LEFT_OUT);
    }

    /** @return array{amount: string, currency: string, at: int, length: int, sure: bool}|null */
    private static function moneyAt(Folded $line, string $figure, int $at, ?string $home): ?array
    {
        ['pattern' => $names, 'codes' => $codes] = self::names();
        $folded = $line->text;
        $times = implode('|', array_keys(self::TIMES));
        $end = $at + strlen($figure);

        // "1.5 million" before anything else is asked, because the currency can stand on either side of both.
        $many = preg_match('/\G\s*(?<times>'.$times.')(?!\p{L})/ui', $folded, $m, 0, $end) === 1 ? $m : null;
        $end += $many === null ? 0 : strlen($many[0]);
        $start = $at;

        if (preg_match('/\G\s*(?:\/-)?\s*(?:'.$names.')(?!\p{L})/u', $folded, $after, 0, $end) === 1) {
            $end += strlen($after[0]);
            $named = $codes[(int) $after['MARK']];
        } elseif (preg_match('/(?<![\p{L}\d])(?:'.$names.')\s*[.:]?\s*$/u', self::upTo($folded, $at), $before) === 1) {
            $start -= strlen($before[0]);
            $named = $codes[(int) $before['MARK']];
        } else {
            return null;
        }

        $named = count($named) === 1 ? $named : self::asWritten($named, $line->cut($start, $end - $start));
        $currency = count($named) === 1 ? $named[0] : (in_array($home, $named, true) ? $home : null);
        [$amount, $sure] = $currency === null ? [null, false] : self::read($figure, $currency);

        if ($currency === null || $amount === null || ! $amount->isPositive()) {
            return null;
        }

        $amount = $amount->multipliedBy($many === null ? 1 : self::TIMES[mb_strtolower($many['times'])]);

        return [
            'amount' => self::plain($amount),
            'currency' => $currency,
            'at' => $start,
            'length' => $end - $start,
            'sure' => $sure && count($named) === 1,
        ];
    }

    /** Ten thousand is one amount, however many noughts it was printed or typed with. */
    public static function plain(BigDecimal $amount): string
    {
        $short = $amount->strippedOfTrailingZeros();

        return (string) $short->toScale(max(0, $short->getScale()));
    }

    /**
     * The figure as a number, and whether it reads only one way.
     *
     * @return array{0: ?BigDecimal, 1: bool}
     */
    private static function read(string $figure, string $currency): array
    {
        $plain = strtr($figure, ['٬' => ',', '،' => ',', '٫' => '.']);
        $parts = preg_split('/[.,]/', $plain) ?: [];
        $last = strlen((string) end($parts));
        $marks = preg_replace('/[^.,]/', '', $plain) ?? '';

        // "12.500" is twelve and a half where money has three decimals, and elsewhere twelve and a half
        // thousand written with a point.
        [$decimals, $sure] = match (true) {
            $marks === '' => [0, true],
            strlen(count_chars($marks, 3)) === 2 => [$last, true],
            strlen($marks) > 1 => [0, true],
            $last !== 3 => [$last, true],
            $marks === ',' => [0, true],
            CurrencyPrecision::for($currency) === 3 => [3, true],
            default => [0, false],
        };

        $digits = preg_replace('/\D/', '', $plain) ?? '';

        // Groups with only a space between them can also be two numbers that stand side by side.
        return [strlen($digits) > 18 ? null : BigDecimal::ofUnscaledValue($digits, $decimals), $sure && ! str_contains($plain, ' ')];
    }

    /**
     * Two signs that differ only in a mark on a letter are told apart by the words as they were printed.
     *
     * @param  list<string>  $named
     * @return list<string>
     */
    private static function asWritten(array $named, string $original): array
    {
        $letters = self::lettersOf($original);
        $exact = array_values(array_filter($named, static function (string $code) use ($letters): bool {
            $sign = self::names()['signs'][$code] ?? '';

            return mb_strlen($sign) > 1 && str_contains($letters, $sign);
        }));

        return $exact === [] ? $named : $exact;
    }

    private static function lettersOf(string $words): string
    {
        return preg_replace('/[^\p{L}]/u', '', $words) ?? '';
    }

    /** What stands before the figure, as far back as the name of a currency reaches. */
    private static function upTo(string $folded, int $at): string
    {
        return mb_substr(substr($folded, 0, $at), -40);
    }

    /**
     * Every name a currency in use goes by, as one pattern that says which of them it met.
     *
     * @return array{pattern: string, codes: list<list<string>>, signs: array<string, string>}
     */
    private static function names(): array
    {
        if (self::$names !== null) {
            return self::$names;
        }

        [$english, $arabic] = [self::language('en'), self::language('ar')];
        $patterns = [];
        $written = [];

        foreach (self::inUse() as $code) {
            $called = [(string) ($english[$code][1] ?? ''), ...array_values($english['plurals'][$code] ?? [])];
            $signs = [(string) ($english[$code][0] ?? ''), (string) ($arabic[$code][0] ?? '')];
            $patterns['(?-i:'.$code.')'][] = $code;
            $patterns[self::IN_SHORT[$code] ?? ''][] = $code;
            $written[$code] = self::lettersOf($signs[1]);

            foreach ($called as $name) {
                $words = explode(' ', mb_strtolower($name));
                $unit = rtrim((string) array_pop($words), 's');
                $patterns[self::phrase([...$words, self::UNITS[$unit] ?? preg_quote($unit, '/').'s?'])][] = $code;
                $patterns[self::UNITS[$unit] ?? ''][] = $code;
            }

            foreach (array_unique($signs) as $sign) {
                $letters = trim(Folded::text($sign), '.');
                // A sign that several currencies share is one of the units, and the code is there already.
                $patterns[$letters === $code || mb_strlen($letters) < 2 && $letters !== '€' ? '' : implode('\s?\.?\s?', array_map(
                    static fn (string $part): string => preg_quote(mb_strtolower($part), '/'), explode('.', $letters),
                ))][] = $code;
            }

            $words = explode(' ', Folded::text((string) ($arabic[$code][1] ?? '')));
            $unit = array_shift($words);
            $patterns[$words === [] ? '' : '(?:ال)?(?:'.(self::UNITS[$unit] ?? preg_quote($unit, '/')).')\s+'
                .implode('\s+', array_map(static fn (string $word): string => '(?:ال)?'.preg_quote($word, '/').'(?:ا|ه)?', $words))][] = $code;
            $patterns[isset(self::UNITS[$unit]) ? '(?:ال)?(?:'.self::UNITS[$unit].')' : ($words === [] ? preg_quote($unit, '/') : '')][] = $code;
        }

        unset($patterns['']);
        // A whole name before the unit it begins or ends with, or "Kuwaiti dinar" would be a dinar.
        uksort($patterns, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        $alternatives = [];
        $codes = [];

        foreach ($patterns as $pattern => $of) {
            $alternatives[] = '(?:'.$pattern.')(*MARK:'.count($codes).')';
            $codes[] = array_values(array_unique($of));
        }

        return self::$names = ['pattern' => '(?i:'.implode('|', $alternatives).')', 'codes' => $codes, 'signs' => $written];
    }

    /** @param  list<string>  $words  each a pattern of its own, but for the country, which is quoted here */
    private static function phrase(array $words): string
    {
        $unit = array_pop($words);
        $before = array_map(static fn (string $word): string => $word === 'us' ? 'u\.?\s?s\.?' : preg_quote(Folded::text($word), '/'), $words);

        return implode('\s+', [...$before, '(?:'.$unit.')']);
    }

    /** @return list<string> the codes some country pays in today */
    public static function inUse(): array
    {
        // A table with thousands of prices asks for each of them, and the list does not change while the program runs.
        static $known = null;

        if ($known !== null) {
            return $known;
        }

        $codes = [];

        foreach (\ResourceBundle::create('supplementalData', 'ICUDATA-curr', false)?->get('CurrencyMap') ?? [] as $periods) {
            foreach ($periods as $period) {
                $about = [];

                foreach ($period as $key => $value) {
                    $about[$key] = $value;
                }

                if (! isset($about['to']) && ($about['tender'] ?? 'true') !== 'false') {
                    $codes[(string) $about['id']] = true;
                }
            }
        }

        ksort($codes);

        return $known = array_keys($codes);
    }

    /** @return array<string, array<int|string, mixed>> code to its sign and its name, and under `plurals` its counted names */
    private static function language(string $locale): array
    {
        $data = \ResourceBundle::create($locale, 'ICUDATA-curr', true);
        $out = ['plurals' => []];

        foreach ($data?->get('Currencies') ?? [] as $code => $said) {
            $out[$code] = [(string) $said->get(0), (string) $said->get(1)];
        }

        foreach ($locale === 'en' ? $data?->get('CurrencyPlurals') ?? [] : [] as $code => $counted) {
            foreach ($counted as $count => $name) {
                $out['plurals'][$code][$count] = (string) $name;
            }
        }

        return $out;
    }
}
