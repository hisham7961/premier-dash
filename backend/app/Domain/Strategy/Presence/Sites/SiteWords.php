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

    /** What turns the words around, and what follows them within the same clause. */
    private const NOT = '(?:(?:not|never|no|لا|لن|لم|ليس|غير) (?:\p{L}+ )?)?';

    private const ON = '(?: [^\s.!?؟،,;:؛"«»()\/|-]+){0,4}';

    /** What says that somebody else may be speaking: a customer, or whoever wrote a review. */
    private const A_VOICE = '\b(?:reviews?|reviewed|reviewer|testimonials?|comments?|commented|rated|stars?|verified (?:buyer|purchase)|customers? sa(?:y|id)|i|i\'m|i\'ve|my|me|myself)\b|★'
        .'|(?<!\p{L})(?:و)?(?:تقييم\p{L}*|مراجعه|مراجعات|تعليق\p{L}*|راي|اراء|بقلم|تجربتي|تجربه|تجارب|كتبت|قالت|قال|عميله|زبونه|انا|لي|عندي|ابني|ابنتي|بنتي|ولدي|زوجي|زوجتي|امي|بشرتي|شعري|جربت\p{L}*|استخدمت\p{L}*)(?!\p{L})';

    private const MOST_QUOTED = 3;

    /**
     * Each topic once. Only the words of the claim are repeated, without what stands before them, and none where
     * somebody else may be speaking: who that is and what they tell of themselves is not kept.
     *
     * @return list<array{topic: string, words: string|null, gist: string}> `gist` is another one as soon as another claim stands there
     */
    public static function claims(string $wording): array
    {
        return self::found(self::CLAIMS, $wording, true);
    }

    /** @return list<array{topic: string, words: string|null, gist: string}> */
    public static function roles(string $wording): array
    {
        return self::found(self::ROLES, $wording);
    }

    /** @return list<array{topic: string, words: string|null, gist: string}> */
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
     * @param  bool  $areOfThings  so that a name among the words is one of a person
     * @return list<array{topic: string, words: string|null, gist: string}>
     */
    private static function found(array $ways, string $wording, bool $areOfThings = false): array
    {
        $folded = Folded::of($wording);
        $all = [];

        foreach ($ways as $topic => $way) {
            if ((int) preg_match_all('/'.Folded::text(self::NOT).'(?:'.Folded::text($way).')'.self::ON.'/iu', $folded->text, $said, PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }

            $quoted = [];

            foreach ($said[0] as [$words, $at]) {
                $asWritten = trim($folded->cut((int) $at, strlen($words)));
                $isNamed = $areOfThings && preg_match('/^\p{Ll}.* \p{Lu}\p{Ll}/u', $asWritten) === 1;
                $isNamed || self::somebodySpeaksAt($folded->text, (int) $at, strlen($words)) || $quoted[] = $asWritten;
            }

            $all[] = [
                'topic' => $topic, 'words' => $quoted === [] ? null : implode(' … ', array_slice(array_values(array_unique($quoted)), 0, self::MOST_QUOTED)),
                'gist' => hash('sha256', implode("\n", array_unique(array_map(static fn (array $one): string => OurSide::text($one[0]), $said[0])))),
            ];
        }

        return $all;
    }

    /** A review has its writer before it or after it, so both sides are looked at. */
    private static function somebodySpeaksAt(string $text, int $at, int $length): bool
    {
        $around = mb_strcut($text, max(0, $at - 300), min($at, 300) + $length + 150);

        return preg_match('/'.Folded::text(self::A_VOICE).'/iu', $around) === 1;
    }
}
