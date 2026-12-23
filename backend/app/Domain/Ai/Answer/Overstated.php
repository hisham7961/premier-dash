<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

/**
 * What a model said it had done, or called a figure, that cannot be so.
 *
 * The assistant only reads: it files, pays, approves, signs and sends nothing. And none of its lookups
 * returns a consolidation, which is a report of its own that people prepare and approve. A model can
 * write either all the same, and a reader who believes it stops looking after the thing itself. Both
 * are looked for in its words, a sentence at a time, and contradicted underneath them.
 */
final class Overstated
{
    /** The model speaking of itself, and a deed only a person does here. Folded as {@see LegalClaims::fold()} does. */
    private const DID_IT = '/(?<![a-z])i(?:(?:\'ve| have)?(?: now| just| already| also)?) '
        .'(?:filed|submitted|lodged|paid|settled|transferred|approved|signed|sent|emailed|registered|renewed|activated|published|cancelled)(?![a-z])'
        .'|(?:filed|submitted|lodged|paid|settled|approved|signed|sent|registered|renewed)[^.]{0,60} on your behalf'
        .'|قمت (?:بتقديم|بدفع|بسداد|بتحويل|باعتماد|بالموافقه|بتوقيع|بارسال|بتسجيل|بتجديد|بنشر)'
        .'|(?:قدم|دفع|سدد|حول|اعتمد|وقع|ارسل|سجل|جدد)ت? [^.]{0,60}نيابه عنك/u';

    private const CONSOLIDATED = '/(?<![a-z])consolidat(?:ed|ion|es|ing)(?![a-z])|(?:قوائم|ايراد|ارباح|ربح|ارصده|رصيد|مبيعات|اجمالي|ارقام|نتائج|ميزانيه|مصروفات)[^.]{0,40} (?:ال)?موحد/u';

    /** A sentence with one of these says that it is none, or that there is none. */
    private const DENIES_IT = '/(?<![a-z])(?:not|no|never|without|cannot|neither|nor|isn\'t|aren\'t|wasn\'t|haven\'t|unconsolidated)(?![a-z])'
        .'|(?<!\p{Arabic})(?:ليس|ليست|لا|لم|لن|غير|دون|بدون)(?!\p{Arabic})/u';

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

        return array_values($said);
    }
}
