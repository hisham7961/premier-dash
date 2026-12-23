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
        'books_are_on_odoo' => ['This company\'s books are read from Odoo. Open the period of its Odoo company instead.', 'تُقرأ دفاتر هذه الشركة من أودو. افتح فترة شركتها على أودو بدلاً من هذا.'],
        'not_formed_yet' => ['This company has not been formed yet, so it has no period to close.', 'لم تُؤسَّس هذه الشركة بعد، فلا فترة لها تُقفل.'],
        'unresolvable:period' => ['No period could be worked out from that date.', 'تعذّر تحديد فترة من هذا التاريخ.'],
        'unknown:state' => ['That is not a state a period can be in.', 'هذه ليست حالة تكون عليها الفترة.'],
        'cannot_move' => ['The period cannot move there from where it is now.', 'لا يمكن نقل الفترة إلى هذه الحالة من حالتها الحالية.'],
        'reopen_is_its_own_act' => ['Reopening a period is done on its own, with a reason.', 'إعادة فتح الفترة إجراء مستقل يُذكر سببه.'],
        'approval_not_standing' => ['Nobody has approved this period as it is now.', 'لم يعتمد أحد هذه الفترة كما هي الآن.'],
        'period_is_approved' => ['This period is approved and no longer changes. Ask for it to be opened again first.', 'هذه الفترة معتمدة ولم تعد تتغيّر. اطلب إعادة فتحها أولاً.'],
        'no_longer_signed' => ['The figures changed after this period was approved, so it is no longer signed and can be worked on.', 'تغيّرت الأرقام بعد اعتماد هذه الفترة، فلم تعد معتمدة ويمكن العمل عليها.'],
        'already_reopened' => ['The period was opened again on this already.', 'أُعيد فتح الفترة بناءً على هذا من قبل.'],

        // Whose part of it is whose.
        'not_a_preparer' => ['Preparing this period takes a permission you do not have for this company. An owner gives it.', 'إعداد هذه الفترة يحتاج صلاحية ليست لك في هذه الشركة، ويمنحها المالك.'],
        'not_a_reviewer' => ['Reviewing this period takes a permission you do not have for this company, or being named as its reviewer.', 'مراجعة هذه الفترة تحتاج صلاحية ليست لك في هذه الشركة، أو أن تُعيَّن مراجعاً لها.'],
        'not_an_approver' => ['Approving this period takes a permission you do not have for this company. An owner gives it.', 'اعتماد هذه الفترة يحتاج صلاحية ليست لك في هذه الشركة، ويمنحها المالك.'],
        'you_are_to_review_it' => ['You are named as the reviewer of this period, so the work on it is somebody else\'s.', 'أنت المراجع المعيّن لهذه الفترة، فالعمل عليها لشخص غيرك.'],
        'you_reviewed_it' => ['You reviewed this period, so somebody else has to do this.', 'أنت من راجع هذه الفترة، فيقوم بهذا شخص غيرك.'],
        'you_approved_it' => ['You approved this period, so somebody else has to do this.', 'أنت من اعتمد هذه الفترة، فيقوم بهذا شخص غيرك.'],
        'you_signed_first' => ['You gave the first of the two signatures. The second is somebody else\'s.', 'أنت صاحب التوقيع الأول، والتوقيع الثاني لشخص غيرك.'],
        // Said of a colleague somebody is about to ask for something.
        'they_are_to_review_it' => ['That person is named as the reviewer of this period, and whoever answers has worked on it. Ask somebody else.', 'هذا الشخص هو المراجع المعيّن لهذه الفترة، ومن يردّ يكون قد عمل عليها. اطلبها من شخص غيره.'],
        'they_reviewed_it' => ['That person reviewed this period, and whoever answers has worked on it. Ask somebody else.', 'راجع هذا الشخص هذه الفترة، ومن يردّ يكون قد عمل عليها. اطلبها من شخص غيره.'],
        'they_approved_it' => ['That person approved this period, and whoever answers has worked on it. Ask somebody else.', 'اعتمد هذا الشخص هذه الفترة، ومن يردّ يكون قد عمل عليها. اطلبها من شخص غيره.'],
        'the_person_has_no_active_account' => ['That person has no account that is switched on.', 'لا يملك هذا الشخص حساباً مفعّلاً.'],
        'the_person_is_from_outside' => ['That person is an adviser from outside. They are asked for a review and nothing else.', 'هذا الشخص مستشار من خارج العمل، ويُطلب منه الرأي والمراجعة لا غير.'],
        'the_person_may_not_read_legal_work' => ['That person\'s role does not open the legal centre, so they would never see this.', 'لا يفتح دور هذا الشخص المركز القانوني، فلن يرى هذا الطلب.'],
        'the_person_does_not_reach_this_entity' => ['That person cannot open this legal entity, so they would never see this.', 'لا يستطيع هذا الشخص فتح هذا الكيان القانوني، فلن يرى هذا الطلب.'],
        'the_person_does_not_reach_this_company' => ['That person cannot open this company, so they would never see this.', 'لا يستطيع هذا الشخص فتح هذه الشركة، فلن يرى هذا الطلب.'],
        'reviewer_prepared_it' => ['That person worked on this period, so somebody else has to review it.', 'عمل هذا الشخص على هذه الفترة، فيراجعها شخص غيره.'],
        'reviewer_approved_it' => ['That person approved this period, so somebody else has to review it.', 'اعتمد هذا الشخص هذه الفترة، فيراجعها شخص غيره.'],

        // The checklist, and what the accountant still needs.
        'unknown:item_key' => ['That item is not on this period\'s checklist.', 'هذا البند ليس في قائمة هذه الفترة.'],
        'unknown:completion' => ['This item was not marked as done.', 'لم يُسجَّل إنجاز هذا البند.'],
        'held_by_a_check' => ['A check of the books found something about this and nobody has answered for it. It is listed with the figures of the period. Explain it there, or ask for it to be accepted, and then mark the step as done.', 'وجد فحص الدفاتر أمراً يخص هذه الخطوة ولم يفسّره أحد بعد، وهو مذكور مع أرقام الفترة. فسّره هناك أو اطلب قبوله، ثم سجّل إتمام الخطوة.'],
        'missing:subject' => ['Say what is missing.', 'اذكر ما ينقص.'],
        'missing:subject_ar' => ['Say what is missing in Arabic as well.', 'اذكر ما ينقص بالعربية أيضاً.'],
        'missing:affects' => ['Say what it affects.', 'اذكر ما يتأثر به.'],
        'missing:affects_ar' => ['Say what it affects in Arabic as well.', 'اذكر ما يتأثر به بالعربية أيضاً.'],
        'invalid:due_on' => ['That is not a date.', 'هذا ليس تاريخاً.'],
        'asked_of_two' => ['Choose a colleague or write who else has it. One question is asked of one of them.', 'اختر زميلاً أو اكتب الجهة التي لديها المعلومة، فالسؤال الواحد يُوجَّه إلى أحدهما.'],
        'unknown:status' => ['Choose how it was settled.', 'اختر كيف حُسم هذا الأمر.'],
        'not_open' => ['This was already settled.', 'حُسم هذا الأمر من قبل.'],
        'missing:answer' => ['Write down the answer that was given.', 'اكتب الجواب الذي ورد.'],

        // What an adviser from outside asked for, and which closing waits for it.
        'request_not_open' => ['The adviser has an answer to this, or no longer needs it, so no closing waits for it.', 'وصل المستشار الرد على هذا أو لم يعد يحتاج إليه، فلا ينتظره إقفال.'],
        'request_of_another_closing' => ['Another closing waits for this already.', 'ينتظر هذا إقفالٌ آخر.'],
        'named_by_the_adviser' => ['The adviser said themselves that they need this for this closing. Answer it, or ask for the closing to go on without it.', 'المستشار نفسه هو من ذكر أنه يحتاج إلى هذا لهذا الإقفال. ردّ عليه، أو اطلب إتمام الإقفال من دونه.'],

        // Findings, and their explanations.
        'unknown:finding' => ['There is no such finding on this period.', 'لا توجد ملاحظة كهذه في هذه الفترة.'],
        'unknown:explanation' => ['This finding has no explanation to take back.', 'لا يوجد تفسير لهذه الملاحظة ليُسحب.'],
        'missing:explanation' => ['Write the explanation.', 'اكتب التفسير.'],
        'finding_changed' => ['The finding changed after you opened it. Read it again before explaining it.', 'تغيّرت الملاحظة بعد أن فتحتها. اقرأها من جديد قبل تفسيرها.'],

        // The reviewer and the two signatures. What the gate itself refuses is worded beside it.
        'you_entered_its_figures' => ['You entered figures of this period, so somebody else has to do this. Where only two people work on these books, it takes a third.', 'أنت من أدخل أرقاماً في هذه الفترة، فيقوم بهذا شخص غيرك. وإن كان العاملون على هذه الدفاتر شخصين فقط، لزم شخص ثالث.'],
        'reviewer_entered_its_figures' => ['That person entered figures of this period, so they cannot review it. Where only two people work on these books, it takes a third.', 'أدخل هذا الشخص أرقاماً في هذه الفترة، فلا يراجعها. وإن كان العاملون على هذه الدفاتر شخصين فقط، لزم شخص ثالث.'],
        'reviewer_may_not_review' => ['That person was not given the review of a close for these books. An owner gives it.', 'لم يُمنح هذا الشخص مراجعة الإقفال لهذه الدفاتر، والمالك هو من يمنحها.'],
        'reviewer_cannot_read_the_figures' => ['That person\'s role does not include the figures they would have to review.', 'لا يتضمن دور هذا الشخص الأرقام التي سيراجعها.'],
        'unknown:operation' => ['That is not something a period is asked to go through.', 'هذا ليس مما تمر به الفترة.'],
        'blocked' => ['Something still holds the close. It is listed on the period.', 'ما زال هناك ما يعطّل الإقفال، وهو مذكور في صفحة الفترة.'],
        'not_in_review' => ['Ask for a review first.', 'اطلب المراجعة أولاً.'],
        'review_not_standing' => ['Nobody has reviewed these figures as they are now.', 'لم يراجع أحد هذه الأرقام كما هي الآن.'],
        'nothing_waiting' => ['Nothing is waiting for a decision.', 'لا شيء بانتظار قرار.'],
        'state_moved' => ['The figures or the checklist changed after this was asked. Read the period again.', 'تغيّرت الأرقام أو القائمة بعد تقديم هذا الطلب. اقرأ الفترة من جديد.'],
        'needs_a_stated_qualification' => ['State in what capacity you are signing.', 'اذكر الصفة التي توقّع بها.'],
        'second_signature_waiting' => ['One approver has signed these figures. The second signature is still waited for.', 'وقّع أحد المعتمدين هذه الأرقام، وما زال التوقيع الثاني منتظراً.'],
        'first_signature_gone' => ['The first signature was taken back, so there is nothing to sign beside.', 'سُحب التوقيع الأول، فلم يبقَ ما يُوقَّع إلى جانبه.'],
        'asked_already' => ['This was asked already and waits for a decision.', 'سبق طلب هذا، وهو بانتظار قرار.'],
        'no_longer_stands' => ['This no longer counts for the period as it is now, so there is nothing to take back.', 'لم يعد لهذا أثر على الفترة كما هي الآن، فلا شيء يُسحب.'],
        'approval_rests_on_it' => ['The approval of this period rests on this review. The approval has to be taken back first.', 'يستند اعتماد هذه الفترة إلى هذه المراجعة، فيُسحب الاعتماد أولاً.'],

        // What is accepted as missing.
        'hold_gone' => ['This no longer holds the close, or it changed after you read it. Read the period again.', 'لم يعد هذا يعطّل الإقفال، أو تغيّر بعد أن قرأته. اقرأ الفترة من جديد.'],
        'cannot_be_accepted' => ['Nobody can accept this. A period that is not over, or books that were never read, leave nothing to sign.', 'لا يملك أحد قبول هذا، ففترة لم تنتهِ أو دفاتر لم تُقرأ لا تترك ما يُوقَّع عليه.'],
        'cannot_read_what_is_missing' => ['What is missing here is a finding of the ledger checks, and reading it takes permission to see the figures it is about.', 'النقص هنا مما وجدته فحوص دفتر الأستاذ، والاطلاع عليه يحتاج صلاحية رؤية الأرقام التي يتعلق بها.'],
        'accepted_already' => ['This was accepted already.', 'سبق قبول هذا.'],
        'exception_over' => ['Nobody asks for this exception any more.', 'لم يعد هذا الاستثناء مطلوباً.'],
        'missing:because' => ['Say why the period is closed without it.', 'اذكر سبب إقفال الفترة من دونه.'],
        'day_has_passed' => ['The last day of this exception has already passed.', 'انقضى آخر يوم لهذا الاستثناء.'],

        // Packages.
        'unknown:kind' => ['There is no such package.', 'لا توجد حزمة بهذا النوع.'],
        'unknown:version' => ['There is no such version of this period.', 'لا توجد نسخة بهذا الرقم من هذه الفترة.'],
        'figures_not_kept' => ['The figures of that version were not kept, so no package can be made of it.', 'لم تُحفظ أرقام تلك النسخة، فلا يمكن إعداد حزمة منها.'],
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
