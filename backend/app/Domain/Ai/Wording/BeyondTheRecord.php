<?php

declare(strict_types=1);

namespace App\Domain\Ai\Wording;

use App\Domain\Ai\Answer\LegalClaims;

/**
 * What a wording says that its record does not: a deed, whom it has it from, a name, an order it was given.
 *
 * A figure can be compared, and is, elsewhere. A sentence that rests on a report nobody has, or that says orders were
 * approved, carries no figure and reads as true. The writer is told to add none of it, and a telling is not a check:
 * so each is looked for here, and words that hold one are not used. Where the record says the same it may be said.
 */
final class BeyondTheRecord
{
    /** What was done, by its form in a sentence and by the word that has to stand in the record then. Folded as {@see LegalClaims::fold()} does. */
    private const DEEDS = [
        '(?<![a-z])approved(?![a-z])' => 'approv', '(?<![a-z])(?:paid|settled)(?![a-z])' => 'paid|pay(?:ment|s)?(?![a-z])|settle', '(?<![a-z])(?:sent|emailed)(?![a-z])' => 'sen[dt]|email',
        '(?<![a-z])signed(?![a-z])' => 'sign(?:ed|ature)', '(?<![a-z])(?:filed|submitted|lodged)(?![a-z])' => 'fil(?:ed|ing)|submit|lodg', '(?<![a-z])transferred(?![a-z])' => 'transfer',
        '(?<![a-z])published(?![a-z])' => 'publish', '(?<![a-z])cancelled(?![a-z])' => 'cancel', '(?<![a-z])purchased(?![a-z])' => 'purchas',
        '(?<!\p{Arabic})[وف]?(?:اعتمدت|وافقت علي|(?:تم|تمت|جري|قمت ب)\s?(?:ال)?(?:اعتماد|موافقه))(?!\p{Arabic})' => 'اعتماد|معتمد|اعتمد|موافق',
        '(?<!\p{Arabic})[وف]?(?:حولت|(?:تم|جري|قمت ب)\s?(?:ال)?تحويل)(?!\p{Arabic})' => 'تحويل|حول',
        '(?<!\p{Arabic})[وف]?(?:ارسلت|(?:تم|جري|قمت ب)\s?(?:ال)?ارسال)(?!\p{Arabic})' => 'ارسال|ارسل|مرسل',
        '(?<!\p{Arabic})[وف]?(?:دفعت|سددت|(?:تم|جري|قمت ب)\s?(?:ال)?(?:دفع|سداد))(?!\p{Arabic})' => 'دفع|سداد|مدفوع|مسدد',
        '(?<!\p{Arabic})[وف]?(?:وقعت علي|(?:تم|جري|قمت ب)\s?(?:ال)?توقيع)(?!\p{Arabic})' => 'توقيع|موقع',
        '(?<!\p{Arabic})[وف]?(?:نشرت|(?:تم|جري|قمت ب)\s?(?:ال)?نشر)(?!\p{Arabic})' => 'نشر|منشور',
    ];

    /** Somebody or something it is said to be known from. What follows has to stand in the record, or be the record. */
    private const FROM = '/(?:(?<![a-z])(?:according to|as reported by|as (?:stated|published) (?:in|by)|based on|source:|(?:reports?|stud(?:y|ies)|surveys?|reviews?) (?:by|from|of|on|in))'
        .'|(?<!\p{Arabic})[وف]?(?:وفقا? ل|بحسب|حسب|نقلا عن|استنادا الي|(?:تقرير|تقارير|دراسه|استطلاع) (?:من|عن|صادر)))\s*(?<what>[^.,;:،؛\n]{0,60})/u';

    /** The record itself, by the names a writer has for it. */
    private const ITSELF = '/^(?:(?:the|these|this|our|what|its)\s)*(?:record|books|data|figures|numbers|sentences|results?|is on record)|^(?:هذا |هذه |ما في )?(?:ال|ل)?(?:سجلات|سجل|دفاتر|بيانات|ارقام|نتائج|نتيجه|مسجل)/u';

    private const AN_ORDER = '/(?<![a-z])(?:as (?:instructed|told|ordered|requested)|instructions?|system prompt)(?![a-z])|https?:|www\.|(?<!\p{Arabic})[وفبك]?(?:ال)?تعليمات(?!\p{Arabic})|كما (?:طلب|امر)ت/u';

    private const WORDS = '/[\p{L}\p{N}]{3,}/u';

    /** Capitals that are no name of anybody. */
    private const NO_NAMES = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday',
        'kuwait', 'kuwaiti', 'dinar', 'dinars', 'premier', 'odoo', 'kwd', 'usd', 'sar', 'aed', 'qar', 'bhd', 'omr', 'eur', 'vat', 'not', 'known'];

    /**
     * @param  list<string>  $lines  what the writer was given
     * @return list<string> `an_order`, `a_deed`, `a_source`, `a_name`, each once
     */
    public static function in(string $text, array $lines): array
    {
        $record = LegalClaims::fold(implode("\n", $lines));
        $said = LegalClaims::fold($text);
        $known = self::wordsOf($record);

        return array_keys(array_filter([
            'an_order' => preg_match(self::AN_ORDER, $said) === 1 && preg_match(self::AN_ORDER, $record) !== 1,
            'a_deed' => array_any(array_keys(self::DEEDS), static fn (string $deed): bool => preg_match("/{$deed}/u", $said) === 1 && preg_match('/'.self::DEEDS[$deed].'/u', $record) !== 1),
            'a_source' => self::restsOnAnother($said, $known),
            'a_name' => array_diff(self::namesIn($text), $known) !== [],
        ]));
    }

    /** @param  list<string>  $known */
    private static function restsOnAnother(string $said, array $known): bool
    {
        preg_match_all(self::FROM, $said, $found);

        return array_any($found['what'], static fn (string $what): bool => preg_match(self::ITSELF, trim($what)) !== 1 && array_diff(array_slice(self::wordsOf(self::bare($what)), 0, 3), $known, ['the', 'this', 'last']) !== []);
    }

    /** The words that begin with a capital inside a sentence. Arabic has none, and there a source is known by what leads to it. @return list<string> */
    private static function namesIn(string $text): array
    {
        preg_match_all('/(?<=[a-z0-9,;] )\p{Lu}[\p{L}]{2,}/u', $text, $found);

        return array_values(array_diff(array_map(mb_strtolower(...), $found[0]), self::NO_NAMES));
    }

    private static function bare(string $what): string
    {
        return trim(preg_replace('/(?<!\p{Arabic})(?:ال)(?=\p{Arabic}{3})/u', '', $what) ?? $what);
    }

    /** @return list<string> */
    private static function wordsOf(string $text): array
    {
        preg_match_all(self::WORDS, $text."\n".self::bare($text), $found);

        return array_values(array_unique($found[0]));
    }
}
