<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Support\Reading\Folded;

/**
 * What a post or a comment is about, told by its words in both languages.
 *
 * It counts words and understands no irony. So what it finds is told with how many were read, and what it
 * cannot tell is counted as that.
 */
final class PublicWords
{
    public const GOOD = 'good';

    public const BAD = 'bad';

    public const NEUTRAL = 'neutral';

    /** It says both, or nothing that can be told. */
    public const UNCLEAR = 'unclear';

    /** What a customer writes about. The words are folded like the text. */
    private const THEMES = [
        'delivery' => 'deliver\w*|shipping|shipment|courier|late|delay\w*|توصيل|شحن|تاخر\w*|تاخير|مندوب|ما وصل\w*|لم يصل\w*',
        'price' => 'price\w*|expensive|overpriced|cheap\w*|cost\w*|سعر\w*|اسعار\w*|غالي\w*|رخيص\w*|مبالغ',
        'quality' => 'quality|broke\w*|defect\w*|damaged|جوده|الجوده|مكسور\w*|خربان\w*|تالف\w*|عيب',
        'service' => 'service|support|repl(?:y|ied)|respon[sd]\w*|staff|rude|خدمه|الخدمه|رد|ردوا|يردون|موظف\w*|تعامل\w*',
        'genuine' => 'fake|counterfeit|original|authentic|genuine|تقليد|مقلد\w*|اصلي\w*|مغشوش\w*',
        'returns' => 'refund\w*|return\w*|exchange|استرجاع|ارجاع|ارجع\w*|استبدال',
        'availability' => 'out of stock|sold out|available|availability|restock|متوفر\w*|متوفره|غير متوفر|نفد\w*|خلص\w*',
        'how_to_use' => 'how (?:to|do|can)|instructions?|suitable|كيف|طريقه|استخدام\w*|يناسب|مناسب\w*',
        'effect' => 'allerg\w*|irritat\w*|rash|burn\w*|side effects?|حساسيه|تهيج|حرق|حروق|اثار جانبيه',
    ];

    private const TONE = [
        self::GOOD => 'great|excellent|love(?:d|ly)?|amazing|perfect|good|best|happy|recommend(?:ed)?|thank(?:s| you)|fast|ممتاز\w*|رائع\w*|جميل\w*|حلو\w*|احب|احببت|انصح|شكرا|سريع\w*|جيد\w*|افضل',
        self::BAD => 'bad|terrible|awful|worst|poor|hate|disappoint\w*|broken|late|never (?:arrived|again)|fake|rude|waste|not (?:good|happy|recommend\w*)|سيء\w*|سيئ\w*|اسوا|رديء\w*|فاشل\w*|خايس\w*|زفت|نصب|احتيال|مقلد\w*|تاخر\w*|لا انصح|ما انصح|ندمت|غالي\w*',
    ];

    /** What a post does. */
    private const TOPICS = [
        'how_to' => 'how to|guide|tips?|steps|tutorial|كيف|طريقه|خطوات|نصائح|شرح',
        'offer' => 'sale|offer|discount|\d+ ?% ?off|deal|عرض|عروض|خصم|تخفيض\w*',
        'launch' => 'new|launch\w*|introducing|coming soon|now available|جديد\w*|اطلاق|قريبا|وصل\w* حديثا',
        'answer' => 'faq|q&a|questions?|answers?|why|اسئله|سؤال|اجابه|لماذا|ليش',
        'behind' => 'behind the scenes|our story|made by|factory|team|كواليس|قصتنا|فريقنا|مصنعنا',
        'customers' => 'review|testimonial|unboxing|customers?|تجربه|تجارب|تقييم|عملاونا|فتح علبه',
    ];

    /** @return list<string> */
    public static function themes(string $text): array
    {
        return self::which(self::THEMES, $text);
    }

    /** @return list<string> */
    public static function topics(string $text): array
    {
        return self::which(self::TOPICS, $text);
    }

    /** @return list<string> */
    public static function allTopics(): array
    {
        return array_keys(self::TOPICS);
    }

    /** @param  string|null  $rating  out of five, which says more than any word */
    public static function tone(string $text, ?string $rating = null): string
    {
        if ($rating !== null) {
            return match (true) {
                bccomp($rating, '4', 3) >= 0 => self::GOOD,
                bccomp($rating, '2', 3) <= 0 => self::BAD,
                default => self::NEUTRAL,
            };
        }

        $said = self::which(self::TONE, $text);

        // "Not good" has a good word in it.
        return match (true) {
            count($said) === 1 => $said[0],
            count($said) === 2 && preg_match('/(?<!\p{L})(?:not|never|لا|ما|غير|ليس) (?:\p{L}+ )?(?:good|great|happy|recommend\w*|جيد\w*|انصح|ممتاز\w*|حلو\w*)/iu', Folded::text($text)) === 1 => self::BAD,
            default => self::UNCLEAR,
        };
    }

    /** `ar`, `latin`, or `other` where it cannot be told. */
    public static function language(string $text): string
    {
        $arabic = preg_match_all('/\p{Arabic}/u', $text);
        $latin = preg_match_all('/\p{Latin}/u', $text);

        return match (true) {
            $arabic > $latin => 'ar',
            $latin > $arabic => 'latin',
            default => 'other',
        };
    }

    /**
     * @param  array<string, string>  $ways
     * @return list<string>
     */
    private static function which(array $ways, string $text): array
    {
        $folded = Folded::text($text);

        return array_keys(array_filter($ways, static fn (string $way): bool => preg_match('/(?<![\p{L}\p{N}])(?:و|ال|وال)?(?:'.Folded::text($way).')(?![\p{L}\p{N}])/iu', $folded) === 1));
    }
}
