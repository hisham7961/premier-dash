<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\ProblemSentences;

/**
 * What each refusal in the closing workspace says to the person who was refused.
 */
final class ClosingProblems
{
    private const SENTENCES = [
        // Opening a period, and moving it.
        'unknown:company' => ['There is no such company, or its books are not yours to close.', 'لا توجد شركة بهذا المعرّف، أو لا يحق لك إقفال دفاترها.'],
        'unknown:closing_period' => ['There is no such period.', 'لا توجد فترة بهذا المعرّف.'],
        'unknown:scope' => ['Choose a month, a quarter or a year.', 'اختر شهراً أو ربعاً أو سنة.'],
        'missing:fiscal_period_fact' => ['Nobody has recorded when this company\'s financial year begins, so its quarters and years cannot be told apart. Record it on the legal entity first.', 'لم يُسجَّل بدء السنة المالية لهذه الشركة، فلا تُعرف أرباعها وسنواتها. سجّله في الكيان القانوني أولاً.'],
        'unresolvable:period' => ['No period could be worked out from that date.', 'تعذّر تحديد فترة من هذا التاريخ.'],
        'unknown:state' => ['That is not a state a period can be in.', 'هذه ليست حالة تكون عليها الفترة.'],
        'cannot_move' => ['The period cannot move there from where it is now.', 'لا يمكن نقل الفترة إلى هذه الحالة من حالتها الحالية.'],
        'reopen_is_its_own_act' => ['Reopening a period is done on its own, with a reason.', 'إعادة فتح الفترة إجراء مستقل يُذكر سببه.'],
        'approval_not_standing' => ['Nobody has approved this period as it is now.', 'لم يعتمد أحد هذه الفترة كما هي الآن.'],
        'missing:reason' => ['Say why the period is being reopened.', 'اذكر سبب إعادة فتح الفترة.'],
        'period_is_approved' => ['This period is approved and no longer changes. Reopen it first.', 'هذه الفترة معتمدة ولم تعد تتغيّر. أعد فتحها أولاً.'],

        // The checklist, and what the accountant still needs.
        'unknown:item_key' => ['That item is not on this period\'s checklist.', 'هذا البند ليس في قائمة هذه الفترة.'],
        'unknown:completion' => ['This item was not marked as done.', 'لم يُسجَّل إنجاز هذا البند.'],
        'missing:subject' => ['Say what is missing.', 'اذكر ما ينقص.'],
        'missing:subject_ar' => ['Say what is missing in Arabic as well.', 'اذكر ما ينقص بالعربية أيضاً.'],
        'missing:affects' => ['Say what it affects.', 'اذكر ما يتأثر به.'],
        'missing:affects_ar' => ['Say what it affects in Arabic as well.', 'اذكر ما يتأثر به بالعربية أيضاً.'],
        'invalid:due_on' => ['That is not a date.', 'هذا ليس تاريخاً.'],
        'unknown:status' => ['Choose how it was settled.', 'اختر كيف حُسم هذا الأمر.'],
        'not_open' => ['This was already settled.', 'حُسم هذا الأمر من قبل.'],
        'missing:answer' => ['Write down the answer that was given.', 'اكتب الجواب الذي ورد.'],

        // Findings, and their explanations.
        'unknown:finding' => ['There is no such finding on this period.', 'لا توجد ملاحظة كهذه في هذه الفترة.'],
        'unknown:explanation' => ['This finding has no explanation to take back.', 'لا يوجد تفسير لهذه الملاحظة ليُسحب.'],
        'missing:explanation' => ['Write the explanation.', 'اكتب التفسير.'],
        'finding_changed' => ['The finding changed after you opened it. Read it again before explaining it.', 'تغيّرت الملاحظة بعد أن فتحتها. اقرأها من جديد قبل تفسيرها.'],

        // The reviewer and the two signatures. What the gate itself refuses is worded beside it.
        'unknown:reviewer' => ['That person cannot be asked to review these books.', 'لا يمكن تكليف هذا الشخص بمراجعة هذه الدفاتر.'],
        'reviewer_cannot_read_the_figures' => ['That person\'s role does not include the figures they would have to review.', 'لا يتضمن دور هذا الشخص الأرقام التي سيراجعها.'],
        'unknown:operation' => ['That is not something a period is asked to go through.', 'هذا ليس مما تمر به الفترة.'],
        'blocked' => ['Something still holds the close. It is listed on the period.', 'ما زال هناك ما يعطّل الإقفال، وهو مذكور في صفحة الفترة.'],
        'not_in_review' => ['Ask for a review first.', 'اطلب المراجعة أولاً.'],
        'review_not_standing' => ['Nobody has reviewed these figures as they are now.', 'لم يراجع أحد هذه الأرقام كما هي الآن.'],
        'nothing_waiting' => ['Nothing is waiting for a decision.', 'لا شيء بانتظار قرار.'],
        'state_moved' => ['The figures or the checklist changed after this was asked. Read the period again.', 'تغيّرت الأرقام أو القائمة بعد تقديم هذا الطلب. اقرأ الفترة من جديد.'],
        'needs_a_stated_qualification' => ['State in what capacity you are signing.', 'اذكر الصفة التي توقّع بها.'],

        // Packages.
        'unknown:kind' => ['There is no such package.', 'لا توجد حزمة بهذا النوع.'],
        'not_a_year' => ['An annual report is made from a close of a whole year.', 'يُعَدّ التقرير السنوي من إقفال سنة كاملة.'],
    ];

    /**
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $problems): array
    {
        return ProblemSentences::explain(
            self::sentences(),
            ['This could not be done as it was asked.', 'تعذّر تنفيذ هذا بالصورة المطلوبة.'],
            array_values(array_unique($problems)),
        );
    }

    /** Whether somebody wrote the sentence. */
    public static function has(string $problem): bool
    {
        return isset(self::sentences()[$problem]) || isset(self::sentences()[explode(':', $problem, 2)[0]]);
    }

    /** @return array<string, array{0: string, 1: string}> the gate's own and a close's */
    private static function sentences(): array
    {
        return [...ApprovalWords::SENTENCES, ...self::SENTENCES];
    }
}
