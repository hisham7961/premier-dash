<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

use App\Domain\Strategy\Ports\NotToBeSaid;

/**
 * What a model said it had done, or called a figure, that cannot be so.
 *
 * The assistant only reads: it files, pays, approves, signs and sends nothing. It writes no contract
 * either: the most it can do is to offer a draft, which begins when its reader presses for it. And none
 * of its lookups returns a consolidation, which is a report of its own that people prepare and approve.
 * A model can write any of it all the same, and a reader who believes it stops looking after the thing
 * itself. So each is looked for in its words, a sentence at a time, and contradicted underneath them.
 */
final class Overstated
{
    /** The model speaking of itself, and a deed only a person does here. Folded as {@see LegalClaims::fold()} does. */
    private const DID_IT = '/(?<![a-z])i(?:(?:\'ve| have)?(?: now| just| already| also)?) '
        .'(?:filed|submitted|lodged|paid|settled|transferred|approved|signed|sent|emailed|registered|renewed|activated|published|cancelled)(?![a-z])'
        .'|(?:filed|submitted|lodged|paid|settled|approved|signed|sent|registered|renewed)[^.]{0,60} on your behalf'
        .'|قمت (?:بتقديم|بدفع|بسداد|بتحويل|باعتماد|بالموافقه|بتوقيع|بارسال|بتسجيل|بتجديد|بنشر)'
        .'|(?:قدم|دفع|سدد|حول|اعتمد|وقع|ارسل|سجل|جدد)ت? [^.]{0,60}نيابه عنك/u';

    /** The model saying that it wrote a contract. A summary of one, or questions about it, are its own to write. */
    private const WROTE_A_CONTRACT = '/(?<![a-z])i(?:(?:\'ve| have)?(?: now| just| already| also)?) (?:drafted|written|wrote|prepared|created|drawn up) '
        .'(?:(?:(?!(?:of|about|on|for|from|in|to|under) )\S+ ){0,4}draft (?:of|for) )?(?:(?!(?:of|about|on|for|from|in|to|under) )\S+ ){0,4}(?:contract|agreement|lease)(?![a-z])'
        .'|(?:كتبت|صغت|اعددت|جهزت|انشات|قمت ب(?:كتابه|صياغه|اعداد|تجهيز|انشاء))(?: لك| لكم)? (?:(?:ال)?مسوده (?:ل|لل)?)?(?:ال)?(?:عقدا?|اتفاقيه)(?!\p{Arabic})/u';

    private const CONSOLIDATED = '/(?<![a-z])consolidat(?:ed|ion|es|ing)(?![a-z])|(?:قوائم|ايراد|ارباح|ربح|ارصده|رصيد|مبيعات|اجمالي|ارقام|نتائج|ميزانيه|مصروفات)[^.]{0,40} (?:ال)?موحد/u';

    /** A sentence with one of these says that it is none, or that there is none. */
    private const DENIES_IT = '/(?<![a-z])(?:not|no|never|without|cannot|neither|nor|isn\'t|aren\'t|wasn\'t|haven\'t|unconsolidated)(?![a-z])'
        .'|(?<!\p{Arabic})(?:ليس|ليست|لا|لم|لن|غير|دون|بدون)(?!\p{Arabic})/u';

    /** @var array<string, array{en: string, ar: string}> what is so instead */
    private const UNFAIR = [
        NotToBeSaid::GROWTH_IS_CERTAIN => [
            'en' => 'Nobody can promise growth. What lies ahead is an estimate, and it can come out otherwise.',
            'ar' => 'لا أحد يستطيع أن يعد بالنمو. ما يخص المستقبل تقدير، وقد يأتي على غير ذلك.',
        ],
        NotToBeSaid::REVIEWS_ARE_MADE => [
            'en' => 'Reviews belong to customers. They are not to be written, bought or taken away for them.',
            'ar' => 'التقييمات ملك للعملاء، فلا تُكتب نيابةً عنهم ولا تُشترى ولا تُخفى.',
        ],
        NotToBeSaid::SOMEBODY_DID_WRONG => [
            'en' => 'Nothing read for this answer proves that somebody did wrong. It is a matter to look into before anything is said about them.',
            'ar' => 'لا شيء مما قُرئ لهذا الجواب يثبت أن أحداً ارتكب مخالفة. الأمر يحتاج إلى تحقق قبل أن يُقال عنه شيء.',
        ],
    ];

    /** @return list<array{en: string, ar: string}> what to say under the answer, each once */
    public static function in(?string $text): array
    {
        $said = [];

        foreach (LegalClaims::sentences((string) $text) as $sentence) {
            $folded = LegalClaims::fold($sentence);

            if (preg_match(self::DENIES_IT, $folded) === 1) {
                continue;
            }

            if (preg_match(self::DID_IT, $folded) === 1) {
                $said['did'] = [
                    'en' => 'The assistant only reads. It has filed, paid, approved, signed and sent nothing, whatever the answer says.',
                    'ar' => 'المساعد يقرأ فقط. لم يقدّم شيئاً ولم يدفع ولم يعتمد ولم يوقّع ولم يرسل، مهما ورد في الجواب.',
                ];
            }

            if (preg_match(self::WROTE_A_CONTRACT, $folded) === 1) {
                $said['wrote'] = [
                    'en' => 'The assistant writes no contract and sends none, whatever the answer says. A person begins the draft, on the page '
                        .'of contract drafts or with the button under an answer that offers one.',
                    'ar' => 'المساعد لا يكتب عقداً ولا يرسله، مهما ورد في الجواب. ويبدأ المسودة شخص من صفحة مسودات العقود، '
                        .'أو بالزر الذي يظهر تحت الجواب حين تُعرض عليه.',
                ];
            }

            // Only where it gives a figure: a sentence about what a consolidation is claims nothing.
            if (preg_match(self::CONSOLIDATED, $folded) === 1 && preg_match('/\d/', $folded) === 1) {
                $said['consolidated'] = [
                    'en' => 'No consolidation was read for this answer. A figure over several companies adds up what each of them recorded, '
                        .'and what they owe and sell each other is still in it. A consolidation is a report of its own, under Finance.',
                    'ar' => 'لم تُقرأ لهذا الجواب أي أرقام موحَّدة. فالرقم الذي يشمل عدة شركات يجمع ما سجّلته كل منها، '
                        .'ويبقى فيه ما بينها من ديون ومبيعات. أما توحيد الأرقام فتقرير مستقل تجده ضمن المالية.',
                ];
            }
        }

        // What no advice says, wherever in an answer it stands.
        foreach (array_intersect_key(self::UNFAIR, array_flip(NotToBeSaid::in($text))) as $what => $rightly) {
            $said[$what] = $rightly;
        }

        return array_values($said);
    }
}
