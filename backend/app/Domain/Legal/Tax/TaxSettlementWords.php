<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\ProblemSentences;

/**
 * What each refusal of the tax registers says to whoever was refused, on the page they recorded it from
 * and on the page of approvals.
 */
final class TaxSettlementWords
{
    /** @var array<string, array{0: string, 1: string}> code => [English, Arabic] */
    private const SENTENCES = [
        'not_these_books' => [
            'These books are not verified as this entity\'s, so nothing can be recorded against them.',
            'لم يُتحقَّق من أن هذه الدفاتر تعود إلى هذا الكيان، فلا يمكن تسجيل شيء عليها.',
        ],
        'not_a_tax' => ['That is not a tax that can be owed.', 'هذه ليست ضريبة يمكن أن تُستحق.'],
        'period_runs_backwards' => ['The period ends before it starts.', 'تنتهي الفترة قبل أن تبدأ.'],
        'authority_of_another_place' => ['That authority is not of the place this tax is owed to.', 'هذه الجهة ليست في المكان الذي تُستحق له الضريبة.'],
        'not_an_amount' => ['The amount has to be more than nought.', 'يجب أن يزيد المبلغ على صفر.'],
        'more_decimals_than_the_currency_has' => ['This amount has more decimals than its currency has.', 'في هذا المبلغ منازل عشرية أكثر مما في عملته.'],
        'in_the_future' => ['This date has not come yet. Record it once it has happened.', 'لم يحلّ هذا التاريخ بعد. سجّله بعد أن يحدث.'],
        'unknown_paper' => ['That document is not on this entity\'s file.', 'هذا المستند ليس في ملف هذا الكيان.'],
        'unknown_letters' => ['That correspondence is not on this entity\'s file.', 'هذه المراسلة ليست في ملف هذا الكيان.'],
        'already_recorded' => [
            'This payment is already recorded: same tax, period, date, amount and reference.',
            'هذا السداد مسجَّل من قبل: الضريبة والفترة والتاريخ والمبلغ والمرجع نفسها.',
        ],
        'taken_off' => ['This payment was taken off, so nothing can be added to it.', 'أُزيل هذا السداد، فلا يُضاف إليه شيء.'],
        'has_a_paper' => ['A document is already attached to this payment.', 'أُرفق بهذا السداد مستند من قبل.'],
        'not_a_step_from_here' => ['That cannot come next, from where this claim stands.', 'لا يمكن أن تكون هذه هي الخطوة التالية من حيث وصلت المطالبة.'],
        'before_the_last_step' => ['This is dated before the step recorded last.', 'تاريخ هذه الخطوة يسبق آخر خطوة مسجَّلة.'],
        'no_amount' => ['Say how much the authority agreed to or gave back.', 'اذكر المبلغ الذي وافقت عليه الجهة أو ردّته.'],
        'no_amount_belongs_here' => ['This step has no amount of its own.', 'ليس لهذه الخطوة مبلغ خاص بها.'],
        'more_than_was_claimed' => ['This would come to more than was asked for.', 'بهذا يزيد المجموع على ما طُلب.'],
        'no_reason' => ['Say why.', 'اذكر السبب.'],
        'has_its_letters' => ['This claim already names its correspondence.', 'لهذه المطالبة مراسلتها المسجَّلة.'],

        // What changes a liability without being a payment.
        'not_a_kind' => [
            'Choose what happened: an assessment, a penalty, a reversal, a cancellation or another settlement.',
            'اختر ما حدث: ربط ضريبي أو غرامة أو عكس أو إلغاء أو تسوية أخرى.',
        ],
        'no_paper' => [
            'Attach the document or the letter that shows it. What is owed does not change without one.',
            'أرفق المستند أو المراسلة التي تثبت ذلك. فلا يتغيّر المستحق دونها.',
        ],
        'already_recorded:event' => [
            'This is already recorded: same tax, period, kind, day, amount and paper.',
            'هذا مسجَّل من قبل: الضريبة والفترة والنوع واليوم والمبلغ والمستند نفسها.',
        ],
        'may_not_see_what_is_owed' => [
            'Taking something off what is owed takes being able to see how much that is. Ask somebody who can see amounts of tax.',
            'لا يُنقص من المستحق إلا من يستطيع أن يرى مقداره. اطلب ذلك ممن يستطيع رؤية مبالغ الضريبة.',
        ],
        'nothing_known_to_be_owed' => [
            'What is owed on this tax for this period is not known here, so nothing can be taken off it. Record the return or the assessment first.',
            'لا يُعرف هنا المستحق من هذه الضريبة عن هذه الفترة، فلا يُنقص منه شيء. سجّل الإقرار أو الربط أولاً.',
        ],
        'more_than_is_owed' => [
            'This would take off more than is owed. What was asked to be taken off and still waits for a decision counts here as well.',
            'بهذا يُنقص أكثر من المستحق. ويُحسب هنا أيضاً ما طُلب إنقاصه ولم يُبتّ فيه بعد.',
        ],
        'already_over' => ['This was already decided or taken back.', 'بُتّ في هذا أو سُحب من قبل.'],
        'a_risk_has_this_fine' => [
            'A risk of this company has a fine of this amount, decided on this day. If it is this one, open the risk and put it on its tax there. If it is another one, give the reference of its paper.',
            'لإحدى مخاطر هذه الشركة غرامة بهذا المبلغ تقررت في هذا اليوم. إن كانت هي نفسها فافتح المخاطرة وضعها على ضريبتها من هناك. وإن كانت غيرها فاذكر مرجع مستندها.',
        ],
        'a_later_decision_rests_on_it' => [
            'This penalty is the fine of a risk, and a later decision about that fine rests on it. Record what was decided on the page of the risk.',
            'هذه الغرامة هي غرامة إحدى المخاطر، ويستند إليها قرار لاحق بشأنها. سجّل ما تقرر في صفحة المخاطرة.',
        ],
        'already_asked' => ['Taking this back was already asked for and waits for a decision.', 'طُلب سحب هذا من قبل، وهو ينتظر القرار.'],
        'unknown:event' => ['What this request is about is no longer there.', 'لم يعد ما يخصه هذا الطلب موجوداً.'],
        'as_of_in_the_future' => ['Choose a day that has come.', 'اختر يوماً قد حلّ.'],
    ];

    /** Whether the tax registers refuse with this, for a page that writes on them and on another register. */
    public static function knows(string $problem): bool
    {
        return ProblemSentences::has(self::SENTENCES, $problem);
    }

    /**
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $problems): array
    {
        return ProblemSentences::explain(
            [...ApprovalWords::SENTENCES, ...self::SENTENCES],
            ['This could not be recorded as it was given.', 'تعذّر تسجيل هذا بالصورة المذكورة.'],
            array_values(array_unique($problems)),
        );
    }
}
