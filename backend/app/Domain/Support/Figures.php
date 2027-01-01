<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Domain\Money\CurrencyPrecision;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * A measured value, written the way it is read.
 *
 * A figure the reader has to interpret is weaker evidence. "463332.392" beside a label that
 * happens to say "this period" is a number whose unit and magnitude have to be inferred;
 * "463,332.392 KWD" is a figure. One class writes them, so an insight card, an answer table
 * and the mobile app do not each carry their own idea of how a Kuwaiti dinar is spelled.
 *
 * Rounding happens once, at the currency's own precision — three decimals for KWD, BHD and
 * OMR, none for JPY — and never at a global two. Where a value arrives already settled by the
 * engine, only the grouping is applied: re-rounding here would be a second opinion about a
 * number somebody else has already decided.
 */
final class Figures
{
    /** Unicode isolates. Invisible, and the only thing that keeps a figure whole in Arabic prose. */
    private const LRI = "\u{2066}";

    private const FSI = "\u{2068}";

    private const PDI = "\u{2069}";

    /** An amount with its currency code, at that currency's precision. */
    public static function money(BigDecimal|string|null $amount, ?string $currency): ?string
    {
        if ($amount === null) {
            return null;
        }

        $value = $amount instanceof BigDecimal ? $amount : BigDecimal::of($amount);
        $scaled = self::group((string) $value->toScale(CurrencyPrecision::for($currency), RoundingMode::HalfUp));

        return $currency === null ? $scaled : $scaled.' '.$currency;
    }

    /** A percentage with its sign, to one decimal place. */
    public static function percent(BigDecimal|string|null $value, int $scale = 1): ?string
    {
        if ($value === null) {
            return null;
        }

        $decimal = $value instanceof BigDecimal ? $value : BigDecimal::of($value);

        return self::group((string) $decimal->toScale($scale, RoundingMode::HalfUp)).'%';
    }

    /**
     * Thousands separated, decimals untouched.
     *
     * `1874083.311` is a figure nobody reads at a glance and several people misread. The
     * fractional part is copied across character for character, and the integer part is
     * grouped as a string rather than through a float, because a float stops being able to
     * tell 9007199254740992 from 9007199254740993.
     */
    public static function group(string $value): string
    {
        if (! preg_match('/^(-?)(\d+)(\.\d+)?$/', $value, $parts)) {
            return $value;
        }

        return $parts[1].preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[2]).($parts[3] ?? '');
    }

    /**
     * A figure, safe to drop into a sentence in either language.
     *
     * Arabic prose runs right to left and a figure runs left to right, and where the two meet
     * the bidirectional algorithm reorders whatever it is given: "463,332.392 KWD" in an
     * Arabic sentence renders as "KWD 463,332.392", with the code at the wrong end. That looks
     * like a typo and reads like a different convention. An isolate tells the algorithm the
     * figure is one indivisible left-to-right thing, so it lands as written in both languages.
     */
    public static function inline(?string $figure): ?string
    {
        return $figure === null ? null : self::LRI.$figure.self::PDI;
    }

    /**
     * A proper noun, safe to drop into a sentence in either language.
     *
     * Unlike a figure, a customer's name has no fixed direction — it is whatever the customer
     * is called — so the first strong character in it decides, and the surrounding sentence
     * keeps its own direction either way.
     */
    public static function name(?string $noun): ?string
    {
        return $noun === null ? null : self::FSI.$noun.self::PDI;
    }

    /**
     * The same words without what keeps them in order on a page.
     *
     * For the cell of a file, where somebody filters by a name or looks one up and a character
     * nobody can see is the reason it is not found.
     */
    public static function plain(string $text): string
    {
        return str_replace([self::LRI, "\u{2067}", self::FSI, self::PDI], '', $text);
    }

    /*
     * There is deliberately no `points()` here. A figure travels in one array for both languages,
     * so a unit written in words would have to pick one of them; "pts" and "نقطة" are not the same
     * string and a card cannot show both. The percentage sign and a currency code are read the
     * same way in either language, which is why those two are written in. The label carries the
     * rest: a figure named "Change in points" needs no suffix to be read correctly.
     */

    /**
     * Every bare figure of an Arabic sentence, fenced off from the words around it.
     *
     * After an Arabic letter the hyphens of a date stop holding it together, and 2026-11-01 is
     * drawn back to front. The web client does the same to what it is sent (`figureText.js`); this
     * is for text that is drawn here, on a printed page. An address, the name of a file and a
     * mark of letters and digits (BNK1) are kept whole for the same reason. What is already fenced is left alone.
     */
    public static function inSentence(string $text): string
    {
        $parts = preg_split('/('.self::LRI.'[^'.self::PDI.']*'.self::PDI.'|'.self::FSI.'[^'.self::PDI.']*'.self::PDI.')/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        foreach ($parts as $index => $part) {
            // The odd ones are what the split kept: already fenced.
            if ($index % 2 === 0) {
                $parts[$index] = (string) preg_replace('/https?:\/\/[^\s،؛]*[^\s،؛.,:]|\b[\w-]+\.(?:csv|xlsx|pdf|json|xml|zip|html)\b|(?<![A-Za-z0-9])(?=[A-Za-z0-9_\/-]*[A-Za-z])(?=[A-Za-z0-9_\/-]*\d)[A-Za-z0-9][A-Za-z0-9_\/-]*[A-Za-z0-9]|[+\-−]?\d(?:[\d.,:\/–-]*\d)?(?:\s?%)?(?:\s[A-Z]{3}\b)?/u', self::LRI.'$0'.self::PDI, $part);
            }
        }

        return implode('', $parts);
    }

    /**
     * A number of periods as Arabic counts them after a preposition: one and two by the noun alone, three to
     * ten in the plural, and from eleven on in the singular.
     */
    public static function periods(int $count): string
    {
        return match (true) {
            $count === 1 => 'فترة واحدة',
            $count === 2 => 'فترتين',
            $count % 100 >= 3 && $count % 100 <= 10 => $count.' فترات',
            default => $count.' فترة',
        };
    }
}
