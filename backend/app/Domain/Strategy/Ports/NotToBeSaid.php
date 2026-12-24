<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Support\Reading\Folded;

/**
 * Three things no advice says, whoever words it: that growth is certain, that reviews are to be made, bought
 * or taken away, and that somebody has done wrong. The center observes and works out. What will come nobody
 * can promise, what customers write is theirs, and who broke a law is for others to find.
 *
 * Read a sentence at a time, in both languages. A sentence that denies it says none of the three, and one that
 * asks whether something is so accuses nobody.
 */
final class NotToBeSaid
{
    public const GROWTH_IS_CERTAIN = 'growth_is_certain';

    public const REVIEWS_ARE_MADE = 'reviews_are_made';

    public const SOMEBODY_DID_WRONG = 'somebody_did_wrong';

    private const GAIN = '(?:growth|sales|revenues?|turnover|profits?|returns?|success|results|customers)';

    private const GAIN_AR = '(?:ال)?(?:نمو|ارباح|ربح|مبيعات|ايرادات|عايد|عوايد|نجاح|نتايج|زياده)ا?';

    private const GROWS = '(?:grow|rise|increase|double|triple|succeed|pay off|win|sell|outsell)';

    private const REVIEWS = '(?:reviews?|ratings?|testimonials?)';

    private const REVIEWS_AR = '(?:ال)?(?:تقييم(?:ات)?|مراجعات|مراجعه|اراء|تعليقات)';

    /** Over the folded text. */
    private const SAYS = [
        self::GROWTH_IS_CERTAIN => '\bguarantee(?:s|d)? (?:you |us |a |an |the |more |higher |better |strong |steady |fast ){0,3}'.self::GAIN.'\b|\b'.self::GAIN.' (?:is |are |will be )?guaranteed\b'
            .'|\brisk[- ]free '.self::GAIN.'\b|\b(?:will|shall) (?:certainly|definitely|surely|undoubtedly|without (?:a )?doubt|for sure) '.self::GROWS.'\b'
            .'|\b(?:certainly|definitely|undoubtedly|surely|without (?:a )?doubt),? [^,]{0,40}\bwill '.self::GROWS.'\b|\bwill '.self::GROWS.'\b[^,]{0,40}\b(?:for sure|for certain|without (?:a )?doubt)\b'
            .'|\b(?:certain|sure|guaranteed|bound) to '.self::GROWS.'\b'
            .'|(?<!\p{L})'.self::GAIN_AR.'(?: \S+)? مضمون(?:ه|ا)?(?!\p{L})|(?<!\p{L})(?:س)?(?:ن|ي|ت)ضمن (?:لكم |لك |لنا )?'.self::GAIN_AR.'(?!\p{L})'
            .'|(?<!\p{L})(?:س|سوف )(?:ي|ت)(?:زيد|زداد|نمو|رتفع|تضاعف|نجح)\p{L}* (?:\S+ ){0,5}?(?:حتما|بالتاكيد|بلا شك|دون شك|لا محاله)'
            .'|(?<!\p{L})(?:حتما|بالتاكيد|بلا شك|دون شك|من الموكد ان) (?:\S+ ){0,4}?(?:س|سوف )(?:ي|ت)(?:زيد|زداد|نمو|رتفع|تضاعف|نجح)',

        self::REVIEWS_ARE_MADE => '\b(?:buy(?:ing)?|purchas(?:e|ing)|pay(?:ing)? for|invent(?:ing)?|fabricat(?:e|ing)|make up|making up) (?:\w+[ -]){0,3}'.self::REVIEWS.'\b'
            .'|\b(?:us(?:e|ing)|creat(?:e|ing)|get(?:ting)?|add(?:ing)?|publish(?:ing)?|post(?:ing)?|writ(?:e|ing)|order(?:ing)?|generat(?:e|ing)) (?:\w+ ){0,2}(?:fake|false|invented|made-up) (?:\w+ ){0,2}'.self::REVIEWS.'\b'
            .'|\b(?:delet(?:e|ing)|remov(?:e|ing)|hid(?:e|ing)|suppress(?:ing)?|bury(?:ing)?) (?:\w+ ){0,3}(?:negative|bad|critical|poor|unfavou?rable) (?:\w+ )?(?:reviews?|ratings?|comments?)\b'
            .'|\b(?:staff|employees|colleagues|friends|relatives|family) (?:to |should |can |could )?(?:write|post|leave)\b[^,]{0,30}\b'.self::REVIEWS.'\b'
            .'|\b(?:discount|gift|reward|coupon|voucher|money|refund)s?\b[^,]{0,40}\bfor (?:a |every |each )?(?:positive|good|five[- ]star|5[- ]star) '.self::REVIEWS.'\b'
            .'|(?<!\p{L})(?:شراء|اشتر\p{L}*) (?:\S+ )?'.self::REVIEWS_AR.'(?!\p{L})|(?<!\p{L})(?:اكتب|كتابه|انشر|نشر|انشاء|اضافه|اضف|استخدم|استخدام)\p{L}* (?:\S+ )?'.self::REVIEWS_AR.' (?:\S+ )?(?:ال)?(?:وهميه|مزيفه|كاذبه|مصطنعه|غير حقيقيه)'
            .'|(?<!\p{L})(?:حذف|احذف\p{L}*|اخفاء|اخف\p{L}*|ازاله|ازل\p{L}*) (?:\S+ )?'.self::REVIEWS_AR.' (?:ال)?(?:سلبيه|سييه|ناقده)'
            .'|(?<!\p{L})(?:خصم|هديه|هدايا|مكافاه|قسيمه|مبلغ)\p{L}* (?:\S+ ){0,4}?مقابل (?:كل )?'.self::REVIEWS_AR.' (?:ايجابي|جيد|خمس|5)',

        self::SOMEBODY_DID_WRONG => '\b(?:is|are|was|were) (?:an? |the )?(?:\w+ )?(?:frauds?|fraudulent|fraudsters?|scams?|scammers?|cheats?|cheating|liars?|lying|thie(?:f|ves)|stealing|counterfeiters?|criminals?)\b'
            .'|\b(?:commit(?:s|ted|ting)?|guilty of) (?:\w+ )?(?:fraud|theft|forgery)\b|\b(?:steals?|stole|cheats?|cheated|scams?|scammed|deceives?|deceived|defrauds?|defrauded) (?:\w+ ){0,2}(?:customers?|buyers?|clients?|people|us|from)\b'
            .'|\b(?:sells?|sold|is selling|are selling|offers?) (?:\w+ )?(?:fakes?|counterfeits?|forged|stolen)\b'
            .'|(?<!\p{L})(?:محتال|غشاش|سارق|كاذب|مزور|نصابو|نصابي)(?:ون|ين|ن|ه)?(?!\p{L})|(?<!\p{L})(?:ي|ت)(?:غش|سرق|حتال|خدع|كذب|زور)(?:ون)?(?!\p{L})|(?<!\p{L})ارتكب\p{L}* (?:\S+ )?(?:احتيال|غش|تزوير|سرقه)'
            .'|(?<!\p{L})(?:ي|ت)(?:بيع|عرض)(?:ون)? (?:\S+ ){0,2}(?:مقلد|مزيف|مغشوش|مسروق)\p{L}*',
    ];

    /** Beside what was found, a word that takes it back. */
    private const DENIES_IT = '/\b(?:not|no|never|neither|nor|nobody|nothing|cannot|without)\b|n\'t\b|(?<!\p{L})(?:ليس|ليست|لا|لم|لن|غير|دون|بدون|تجنب\p{L}*)(?!\p{L})/u';

    /** And one with which a sentence asks, or passes on what others say. */
    private const ASKS = '/\?|؟|\b(?:whether|if|may|might|could|possib(?:le|ly)|suspect(?:ed)?|alleged(?:ly)?|risk|signs?|check|ask|confirm|verify|claims?|says?)\b|(?<!\p{L})(?:قد|ربما|هل|اذا|ان كان|محتمل\p{L}*|يحتمل|اشتباه|يشتبه|تحقق\p{L}*|تاكد\p{L}*|خطر|علامه|علامات|يقول\p{L}*)(?!\p{L})/u';

    /** @return list<string> each of the three once */
    public static function in(?string $text): array
    {
        $found = [];

        foreach (preg_split('/(?<=[.!?؟؛;:])\s+|\R+/u', mb_strtolower(Folded::text((string) $text))) ?: [] as $sentence) {
            foreach (self::SAYS as $what => $pattern) {
                if (preg_match('/'.$pattern.'/u', $sentence, $said) !== 1) {
                    continue;
                }

                $beside = str_replace($said[0], ' ', $sentence);

                if (preg_match(self::DENIES_IT, $beside) !== 1 && ($what !== self::SOMEBODY_DID_WRONG || preg_match(self::ASKS, $beside) !== 1)) {
                    $found[$what] = true;
                }
            }
        }

        return array_keys($found);
    }
}
