<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

/**
 * Keeping a piece of data whole inside a sentence of either language.
 *
 * A notification is one line of Arabic or English with the business's own words dropped
 * into it: an amount, an order number, a customer's name, a lot code, a date. Those runs
 * have a direction of their own, and a reader's layout engine is entitled to move them —
 * so "الطلبات KWD 0.000" was drawn as "الطلبات 0.000 KWD", "الفاتورة INV/2026/0042" put
 * the slash-separated number the wrong way round, and a Latin company name lost its full
 * stop to the far end of the line.
 *
 * The fix is two invisible characters around each such run: U+2068 FIRST STRONG ISOLATE
 * and U+2069 POP DIRECTIONAL ISOLATE. They say "this is one piece, lay it out by its own
 * first strong character, and do not let it reorder what is around it" — the same thing
 * HTML's dir="auto" does, but written into the text, so the web dashboard, the phone and
 * a push notification drawn by the operating system all behave identically.
 */
trait BidiText
{
    /** One run of data, kept whole and laid out by its own direction. */
    protected static function isolated(string|int|null $text): string
    {
        return "\u{2068}".((string) $text)."\u{2069}";
    }
}
