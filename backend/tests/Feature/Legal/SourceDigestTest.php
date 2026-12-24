<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Support\Reading\SourceDigest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two hashes §8 asks for, held against the cases that made them two rather than one.
 *
 * "Detect meaningful changes by normalized hashes and semantic diff" is easy to agree with and easy
 * to get wrong in both directions. A hash that is too literal reports a reflowed page as an
 * amendment and a reviewer stops reading the alerts; a hash that is too forgiving misses a changed
 * rate. Every case below is one or the other, and the Arabic ones are the ones most likely to be got
 * wrong, because a gazette republishing a threshold in Arabic-Indic digits has changed the bytes of
 * every figure in the document.
 *
 * No database: these are pure functions and the suite should not pay for a migration to check them.
 */
final class SourceDigestTest extends TestCase
{
    /**
     * Pairs that differ only in typography. §8's "normalized hash" must call these the same text.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function typography(): iterable
    {
        yield 'reflowed whitespace' => ['Article 3. The rate is 9%.', "Article  3.\n\n  The   rate is 9%."];
        yield 'letter case' => ['Article 3. The rate is 9%.', 'ARTICLE 3. THE RATE IS 9%.'];
        yield 'leading and trailing space' => ['Article 3.', "  Article 3.\t"];
        yield 'a non-breaking space' => ['Article 3', "Article\u{00A0}3"];
        yield 'a zero-width joiner' => ['Article 3', "Article\u{200D} 3"];
        yield 'curly quotation marks' => ['the “rate”', 'the "rate"'];
        yield 'a curly apostrophe' => ['the authority’s rate', "the authority's rate"];
        yield 'an en dash in a range' => ['2020–2024', '2020-2024'];
        yield 'an em dash' => ['the rate — nine per cent', 'the rate - nine per cent'];
        yield 'an ellipsis character' => ['and so on…', 'and so on...'];
        yield 'Arabic-Indic digits' => ['الحد ٣٧٥٠٠٠ درهم', 'الحد 375000 درهم'];
        yield 'Persian digits' => ['المادة ۳', 'المادة 3'];
        yield 'an Arabic comma' => ['المادة 3، الفقرة 1', 'المادة 3, الفقرة 1'];
        yield 'an Arabic semicolon' => ['أولاً؛ ثانياً', 'أولاً; ثانياً'];
        yield 'an Arabic question mark' => ['هل ينطبق؟', 'هل ينطبق?'];
        yield 'an Arabic percent sign' => ['٩٪', '9%'];
        yield 'tashkeel' => ['الضَّرِيبَةُ مُسْتَحَقَّة', 'الضريبة مستحقة'];
        yield 'a tatweel' => ['الضريـــبة', 'الضريبة'];
        yield 'hamza on an alef' => ['إن الضريبة', 'ان الضريبة'];
        yield 'a madda alef' => ['آخر موعد', 'اخر موعد'];
        yield 'alef maqsura for a final yeh' => ['على الشركة', 'علي الشركة'];
        yield 'an Arabic presentation form' => ["\u{FEB1}\u{FE91}", 'سب'];
    }

    /**
     * Pairs that differ in what somebody owes. The normalised hash must keep these apart.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function substance(): iterable
    {
        yield 'a changed rate' => ['The rate is 9%.', 'The rate is 5%.'];
        yield 'a changed threshold' => ['الحد 375000 درهم', 'الحد 187500 درهم'];
        yield 'a removed comma between conditions' => ['if A, and B', 'if A and B'];
        yield 'an added negation' => ['الضريبة مستحقة', 'الضريبة غير مستحقة'];
        yield 'an added sentence' => ['Article 3.', 'Article 3. Article 4.'];
        yield 'a changed article number' => ['Article 3.', 'Article 4.'];
        // ة and ه are not interchanged by the letter map, deliberately: they distinguish words.
        yield 'teh marbuta against heh' => ['الشركة', 'الشركه'];
        yield 'a changed date' => ['effective 1 January 2026', 'effective 1 January 2027'];
    }

    #[Test]
    #[DataProvider('typography')]
    public function typography_is_not_an_amendment(string $before, string $after): void
    {
        self::assertFalse(
            SourceDigest::differsMeaningfully($before, $after),
            'a publisher changed how this looks, not what it says',
        );
        self::assertSame(SourceDigest::normalised($before), SourceDigest::normalised($after));
    }

    #[Test]
    #[DataProvider('substance')]
    public function a_changed_obligation_is_an_amendment(string $before, string $after): void
    {
        self::assertTrue(
            SourceDigest::differsMeaningfully($before, $after),
            'this changes what somebody owes and must be reported for review',
        );
        self::assertNotSame(SourceDigest::normalised($before), SourceDigest::normalised($after));
    }

    #[Test]
    public function the_content_digest_notices_everything_the_normalised_one_forgives(): void
    {
        $a = 'Article 3. The rate is 9%.';
        $b = 'Article  3. The rate is 9%.';

        // The auditor's question and the monitor's question, giving different answers about the
        // same pair. That difference is the whole reason there are two columns.
        self::assertSame(SourceDigest::normalised($a), SourceDigest::normalised($b));
        self::assertNotSame(SourceDigest::content($a), SourceDigest::content($b));
    }

    #[Test]
    public function both_digests_are_sixty_four_lowercase_hex(): void
    {
        // The database holds this too, as `legal_source_versions_digests_are_lowercase_hex`. Both,
        // because a digest written in upper case would compare unequal to the same digest in lower
        // case and report a change that did not happen.
        foreach (['', 'Article 3.', 'المادة ٣', "\u{0640}"] as $text) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', SourceDigest::content($text));
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', SourceDigest::normalised($text));
        }
    }

    #[Test]
    public function invalid_utf8_is_hashed_rather_than_silently_altered(): void
    {
        // A truncated multi-byte sequence. Normalisation cannot succeed, and the honest answer is to
        // hash what we were given: an undecodable document is a problem for a person to look at, not
        // something to paper over with a hash of something else.
        $broken = "Article 3 \xC3\x28 end";

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', SourceDigest::normalised($broken));
        self::assertSame(SourceDigest::normalise($broken), $broken);
    }

    #[Test]
    public function the_normalised_text_is_shown_and_not_only_hashed(): void
    {
        // §8 asks for review. A reviewer told "this is an amendment" has to see what was compared,
        // or the hash is an oracle — which is why `normalise()` is public and the route exposes it.
        self::assertSame(
            'المادة 3, الفقرة 1',
            SourceDigest::normalise('المادة ٣، الفَقْرَة ١'),
        );
        self::assertSame('article 3. the rate is 9%.', SourceDigest::normalise("ARTICLE  3.\nThe rate is 9%. "));
    }

    #[Test]
    public function normalisation_is_idempotent(): void
    {
        // Normalising a normalised text must change nothing. Without this a digest could depend on
        // how many times a pipeline had passed the text through, which is the kind of bug that only
        // shows up years later as an amendment nobody made.
        foreach (['المادة ٣، الفَقْرَة ١', "ARTICLE  3.\nThe rate is 9%. ", 'the “rate” 2020–2024'] as $text) {
            $once = SourceDigest::normalise($text);
            self::assertSame($once, SourceDigest::normalise($once));
        }
    }

    #[Test]
    public function an_empty_text_and_a_whitespace_text_are_the_same_nothing(): void
    {
        // Not a curiosity: a fetch that returned a blank page and one that returned a newline are
        // the same failure, and reporting them as different would raise an amendment every time an
        // outage flapped.
        self::assertSame(SourceDigest::normalised(''), SourceDigest::normalised("  \n\t "));
    }
}
