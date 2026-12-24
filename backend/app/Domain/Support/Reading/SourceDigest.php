<?php

declare(strict_types=1);

namespace App\Domain\Support\Reading;

use Normalizer;

/**
 * Two hashes of one legal text, answering two different questions.
 *
 * §8 asks for a "checksum" on every source version, and separately asks that meaningful changes be
 * detected "by normalized hashes and semantic diff". Those are not the same hash and conflating them
 * breaks in both directions.
 *
 * - {@see self::content()} hashes exactly the bytes that were stored. It answers the auditor's
 *   question — "is this still the text we accepted?" — and it must change if so much as a space
 *   changes, because a space is part of what was accepted.
 *
 * - {@see self::normalised()} hashes the text with the things that are typography rather than law
 *   flattened out. It answers the monitor's question — "has the law changed?" — and it must NOT
 *   change when an authority reflows a page, switches digit sets, adds vowel marks to an Arabic
 *   passage or replaces straight quotes with curly ones. Every one of those alters the bytes and
 *   none of them alters the obligation, and a monitor that reported each as an amendment would
 *   raise a review task a week until somebody stopped reading them.
 *
 * ## What normalisation deliberately does NOT do
 *
 * It does not strip punctuation, and it does not reorder or collapse anything that could join two
 * clauses. A comma between conditions is law. It does not touch teh marbuta (ة) or alef maqsura in
 * final position beyond the one mapping below, because those can distinguish words. It does not
 * translate, transliterate or stem. The rule it follows is narrow on purpose: flatten only what a
 * publisher can change without changing what anybody owes.
 *
 * This is a syntactic hash, not §8's "semantic diff". Two texts that mean the same thing in
 * different words hash differently here, and should — deciding they are equivalent is a reading, and
 * a reading needs a person. The semantic half arrives in M2 beside the change monitor, and it will
 * report a difference for review rather than decide one away.
 *
 * ## Determinism
 *
 * The digest is stored and compared across machines and across years, so every step here has to give
 * the same answer everywhere. NFKC comes from ext-intl, which this application declares in
 * composer.json and which the production image and CI both install; the remaining steps are explicit
 * character maps rather than locale-dependent calls. `mb_strtolower` is used without a locale for the
 * same reason — a Turkish locale's dotless i would make two installations disagree about the same
 * English sentence.
 */
final class SourceDigest
{
    /**
     * Typographic variants that a publisher may change freely, mapped to one spelling.
     *
     * Arabic-Indic and extended Arabic-Indic digits to ASCII, because a gazette that reprints a
     * threshold as ٣٧٥٠٠٠ has not changed the threshold. Arabic punctuation to its ASCII twin, for
     * the same reason. Curly quotes and the various dashes, because a word processor chooses those,
     * not a legislator.
     *
     * @var array<string, string>
     */
    private const TYPOGRAPHY = [
        // Arabic-Indic digits.
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        // Extended Arabic-Indic (Persian/Urdu) digits.
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        // Arabic punctuation.
        '،' => ',', '؛' => ';', '؟' => '?', '٪' => '%', '۔' => '.',
        // Quotation marks and apostrophes.
        '“' => '"', '”' => '"', '„' => '"', '«' => '"', '»' => '"',
        '‘' => "'", '’' => "'", '‚' => "'",
        // Dashes. A legislator writes a range; the typesetter picks the stroke.
        '–' => '-', '—' => '-', '−' => '-', '‒' => '-',
        // Ellipsis.
        '…' => '...',
    ];

    /**
     * Arabic letter forms that differ only in how they were typed.
     *
     * The hamza-bearing alefs and the bare alef are routinely interchanged by publishers and by OCR,
     * and alef maqsura for final yeh likewise. Collapsing them prevents a re-keyed document reading
     * as an amendment. Teh marbuta is deliberately absent: ة and ه distinguish words.
     *
     * @var array<string, string>
     */
    private const ARABIC_LETTERS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ى' => 'ي',
        'ؤ' => 'و',
        'ئ' => 'ي',
    ];

    /**
     * The hash of exactly what is stored. Nothing is flattened; a space matters.
     */
    public static function content(string $text): string
    {
        return hash('sha256', $text);
    }

    /**
     * The hash of what the text says, with typography flattened. §8's change detector.
     */
    public static function normalised(string $text): string
    {
        return hash('sha256', self::normalise($text));
    }

    /**
     * Whether two texts differ in anything but typography.
     *
     * The question a change monitor asks. A true answer here is a candidate amendment and becomes a
     * review task; it is never on its own a finding that the law changed.
     */
    public static function differsMeaningfully(string $before, string $after): bool
    {
        return self::normalise($before) !== self::normalise($after);
    }

    /**
     * The normalised form, exposed so a reviewer can see what was compared rather than trust a hash.
     *
     * The order of the steps matters and is not arbitrary: NFKC first, so that presentation forms
     * and ligatures become the letters the maps below are written in; the diacritic and tatweel
     * strip next, so letter mapping sees bare letters; then the maps; then case; then whitespace
     * last, because several earlier steps can leave a double space behind.
     */
    public static function normalise(string $text): string
    {
        // 1. Compatibility composition. Arabic presentation forms, ligatures, full-width Latin and
        //    the various non-breaking spaces all collapse to their canonical spellings.
        $out = Normalizer::normalize($text, Normalizer::FORM_KC);

        if ($out === false) {
            // Not valid UTF-8. Hash what we were given rather than silently hashing something else:
            // an undecodable document is a problem for a person, not something to paper over.
            return $text;
        }

        // 2. Invisible characters. Zero-width joiners, bidi marks and the byte-order mark carry no
        //    meaning in a statute and are inserted by editors and copy-paste alike.
        $out = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u', '', $out) ?? $out;

        // 3. Arabic diacritics (tashkeel) and the tatweel used to justify a line. A publisher adding
        //    vowel marks has not amended anything, and a kashida is a typesetting stroke.
        $out = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06DC}\x{06DF}-\x{06E8}\x{06EA}-\x{06ED}\x{0640}]/u', '', $out) ?? $out;

        // 4. The two maps.
        $out = strtr($out, self::TYPOGRAPHY);
        $out = strtr($out, self::ARABIC_LETTERS);

        // 5. Case, for the Latin half. No locale: a Turkish install must not disagree with an
        //    English one about the same sentence.
        $out = mb_strtolower($out, 'UTF-8');

        // 6. Whitespace last. Every run of space, tab, newline or Unicode separator becomes one
        //    space, and the ends are trimmed. A reflowed page is not an amendment.
        $out = preg_replace('/[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{205F}\x{3000}]+/u', ' ', $out) ?? $out;

        return trim($out);
    }
}
