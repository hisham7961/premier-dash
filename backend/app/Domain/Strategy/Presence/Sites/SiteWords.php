<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Sites;

use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Support\Reading\Folded;

/**
 * Words on a page that somebody has to look at. A word that is found is a place to look and no verdict: whether
 * a sentence may be said is a question for the compliance center, and nothing here answers it.
 */
final class SiteWords
{
    /** Over the folded text, in both languages. */
    private const CLAIMS = [
        'health' => '\b(?:cures?|heals?|treats?|treatment for|relieves pain)\b|(?<!\p{L})(?:يعالج|علاج ل|يشفي|يداوي)',
        'proof' => '\b(?:clinically (?:proven|tested)|dermatologist[- ](?:tested|approved)|scientifically proven)\b|(?:مثبت|مختبر) (?:سريريا|علميا)|موصي به من (?:الاطباء|اطباء)',
        'without_harm' => '\b(?:no side effects|100% safe|completely safe)\b|بدون (?:اي )?(?:اثار|اعراض) جانبيه|امن تماما',
        'purity' => '\b(?:100% (?:natural|organic|pure)|certified organic|chemical[- ]free)\b|(?:طبيعي|عضوي|نقي) 100%|100% (?:طبيعي|عضوي|نقي)|خالي من المواد الكيميائيه',
        'better_than_others' => '\b(?:the best in the (?:world|market|region)|no\.? ?1 (?:in|brand)|number one brand)\b|(?:الافضل|رقم 1|رقم واحد) (?:في|علي) (?:العالم|السوق|المنطقه|مستوي)',
        'promise' => '\b(?:guaranteed results|results guaranteed)\b|نتائج مضمونه|نتيجه مضمونه',
    ];

    /** Who we say we are to a brand, as a page may say it. By the role in the profile. */
    private const ROLES = [
        'exclusive_distributor' => '\b(?:exclusive|sole) (?:distributor|agent|dealer)\b|(?:الموزع|الوكيل) (?:الحصري|الوحيد)',
        'agent' => '\b(?:authorized|authorised|official) (?:agent|distributor|dealer)\b|(?:الموزع|الوكيل) (?:المعتمد|الرسمي)',
    ];

    private const BUYING = '\b(?:add to (?:cart|bag|basket)|buy now|checkout|check out)\b|(?:اضف|اضافه) (?:الي|ل)(?:لسله| السله| عربه)|اشتر(?:ي)? الان|اتمام الشراء|اطلب الان';

    private const HINDRANCES = [
        'price_behind_login' => '\b(?:log ?in|sign ?in) (?:to|for) (?:see|view) (?:the )?prices?\b|سجل(?:ي)? (?:الدخول|دخولك) (?:لرويه|لمعرفه|لعرض) (?:السعر|الاسعار)',
        'price_on_request' => '\b(?:price on request|call for price|contact us for (?:the )?price)\b|السعر عند الطلب|اتصل(?:ي)? (?:لمعرفه|لطلب) السعر',
        'account_needed' => '\b(?:create an account|register) (?:to|before you) (?:buy|order|checkout)\b|(?:انشاء|انشي) حساب (?:للشراء|لاتمام الطلب)',
    ];

    /** @return list<array{topic: string, words: string}> each topic once, with the words around it as they stand */
    public static function claims(string $wording): array
    {
        return self::found(self::CLAIMS, $wording);
    }

    /** @return list<array{topic: string, words: string}> */
    public static function roles(string $wording): array
    {
        return self::found(self::ROLES, $wording);
    }

    /** @return list<array{topic: string, words: string}> */
    public static function hindrances(string $wording): array
    {
        return self::found(self::HINDRANCES, $wording);
    }

    public static function offersToBuy(string $wording): bool
    {
        return preg_match('/'.Folded::text(self::BUYING).'/iu', Folded::text($wording)) === 1;
    }

    /** The language most of the letters are of, or null where there are too few to tell. */
    public static function languageOf(string $wording): ?string
    {
        $arabic = preg_match_all('/\p{Arabic}/u', $wording);
        $latin = preg_match_all('/\p{Latin}/u', $wording);

        return $arabic + $latin < 100 ? null : match (true) {
            $arabic > 2 * $latin => 'ar',
            $latin > 2 * $arabic => 'latin',
            default => null,
        };
    }

    /** @param  list<string>  $words */
    public static function saysAnyOf(string $wording, array $words): bool
    {
        $text = OurSide::text($wording);

        return array_any($words, static fn (string $one): bool => OurSide::hasWord($text, OurSide::text($one)));
    }

    /**
     * @param  array<string, string>  $ways
     * @return list<array{topic: string, words: string}>
     */
    private static function found(array $ways, string $wording): array
    {
        $folded = Folded::of($wording);
        $all = [];

        foreach ($ways as $topic => $way) {
            if (preg_match('/.{0,60}(?:'.Folded::text($way).').{0,60}/iu', $folded->text, $said, PREG_OFFSET_CAPTURE) === 1) {
                $all[] = ['topic' => $topic, 'words' => trim($folded->cut((int) $said[0][1], strlen($said[0][0])))];
            }
        }

        return $all;
    }
}
