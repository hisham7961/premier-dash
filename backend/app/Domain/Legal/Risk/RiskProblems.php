<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\ProblemSentences;

/**
 * What each refusal the register gives says to the person who was refused.
 */
final class RiskProblems
{
    private const SENTENCES = [
        'missing:title' => ['Give the risk a title.', 'أعطِ المخاطرة عنواناً.'],
        'missing:title_ar' => ['Give the risk a title in Arabic.', 'أعطِ المخاطرة عنواناً بالعربية.'],
        'missing:description' => ['Describe what may be wrong.', 'اذكر ما قد يكون خطأً.'],
        'missing:description_ar' => ['Describe it in Arabic as well.', 'اذكره بالعربية أيضاً.'],
        'unknown:severity' => ['Choose how serious it is.', 'اختر درجة الخطورة.'],
        'unknown:likelihood' => ['Choose how likely it is.', 'اختر درجة الاحتمال.'],
        'unknown:provenance' => ['Say where this comes from.', 'اذكر مصدر هذا.'],
        'missing:detected_on' => ['Give the date it was found.', 'اذكر تاريخ اكتشافه.'],
        'dates_are_ordered' => ['The legal deadline falls before the day the risk was found.', 'المهلة القانونية تسبق يوم اكتشاف المخاطرة.'],

        'a_proposal_is_never_an_imposed_penalty' => ['A model may propose what a rule implies. It cannot record a penalty an authority imposed or the business agreed.', 'للنموذج أن يقترح ما تقتضيه قاعدة، وليس له أن يسجّل غرامة فرضتها جهة أو وافقت عليها الشركة.'],
        'a_proposal_cites_no_determining_document' => ['A model that read a decision has read a document. It has not received one.', 'النموذج الذي قرأ قراراً قرأ مستنداً، ولم يتسلّم قراراً.'],
        'a_proposal_says_what_it_read' => ['A proposal names the rule it applied or the text it read, so that it can be checked.', 'يذكر المقترح القاعدة التي طبّقها أو النص الذي قرأه، ليمكن التحقق منه.'],
        'a_proposal_is_never_promoted' => ['A risk the assistant proposed stays a proposal. Record it yourself to confirm it.', 'المخاطرة التي اقترحها المساعد تبقى مقترحاً. سجّلها بنفسك لتأكيدها.'],

        'a_penalty_says_what_it_rests_on' => ['Say what the penalty rests on: imposed, agreed, estimated or assumed.', 'اذكر ما تستند إليه الغرامة: مفروضة أو متفق عليها أو مقدَّرة أو مفترضة.'],
        'a_penalty_basis_has_an_amount' => ['A basis was chosen and no amount was given.', 'اختير أساس للغرامة ولم يُذكر مبلغ.'],
        'missing:penalty_currency' => ['Choose the currency of the penalty.', 'اختر عملة الغرامة.'],
        'a_reason_replaces_a_figure' => ['Give an amount or the reason there is none, not both.', 'اذكر مبلغاً أو سبب غيابه، لا كليهما.'],
        'a_band_has_two_ends' => ['A range needs its lowest and its highest amount.', 'يحتاج النطاق إلى أدنى مبلغ وأعلى مبلغ.'],
        'a_band_runs_low_to_high' => ['The lowest amount must not be more than the highest.', 'يجب ألا يزيد أدنى مبلغ على أعلاه.'],
        'a_penalty_is_a_point_or_a_band' => ['Give one amount or a range, not both.', 'اذكر مبلغاً واحداً أو نطاقاً، لا كليهما.'],
        'an_imposed_penalty_is_never_a_band' => ['An authority that imposed a penalty imposed one amount, so it cannot be a range.', 'الجهة التي فرضت غرامة فرضت مبلغاً واحداً، فلا تكون نطاقاً.'],
        'a_draft_rule_prices_nothing' => ['The rule this cites has not been approved, so it cannot support an estimate.', 'القاعدة المستشهد بها لم تُعتمد، فلا تصلح سنداً لتقدير.'],
        'an_invented_rule_prices_nothing' => ['The rule this cites was invented to try the software, so it cannot support an estimate.', 'القاعدة المستشهد بها مخترعة لتجربة البرنامج، فلا تصلح سنداً لتقدير.'],

        'unknown:kind' => ['Choose what kind of evidence this is.', 'اختر نوع الدليل.'],
        'missing:reference' => ['Say what was looked at: a file number, an entry, a letter.', 'اذكر ما جرى الاطّلاع عليه: رقم ملف أو قيد أو خطاب.'],
        'missing:provenance' => ['Say where the evidence came from.', 'اذكر مصدر الدليل.'],

        'cannot_promote' => ['A risk moves one step at a time: possible, then confirmed, then decided by an authority.', 'تنتقل المخاطرة خطوة واحدة في كل مرة: محتملة، ثم مؤكَّدة، ثم مقرَّرة من جهة رسمية.'],
        'nothing_evidences_this_risk' => ['Attach the evidence first. Nothing on file supports this risk yet.', 'أرفق الدليل أولاً. فلا شيء مسجَّل يدعم هذه المخاطرة بعد.'],
        'missing:determining_document' => ['Name the document in which the authority decided it.', 'اذكر المستند الذي قررت فيه الجهة ذلك.'],

        'conditions_are_the_rules_own' => ['The conditions come from the approved rule and are checked here. Name the rule and leave them out.', 'الشروط من القاعدة المعتمدة وتُفحص هنا. اذكر القاعدة واترك شروطها.'],
        'a_condition_is_not_known' => ['It cannot be confirmed yet: something the rule turns on is not known. Settle it and check again, or name the document in which an authority decided it.', 'لا يمكن تأكيدها بعد، فأمرٌ تتوقف عليه القاعدة غير معروف. احسمه وأعد الفحص، أو اذكر المستند الذي قررت فيه جهة رسمية ذلك.'],
        'a_condition_does_not_hold' => ['By what is on record, the rule named here does not apply to this company. Correct the record or name another rule. If an authority has decided otherwise, name its document.', 'وفق المسجَّل، لا تنطبق القاعدة المذكورة هنا على هذه الشركة. صحّح السجل أو اذكر قاعدة أخرى. وإن قررت جهة رسمية خلاف ذلك فاذكر مستندها.'],
        'the_rule_cannot_be_checked' => ['The rule named here has not been approved or cannot be read, so nothing is confirmed by it. Name an approved rule, or name the document in which an authority decided it.', 'القاعدة المذكورة هنا لم تُعتمد أو تتعذّر قراءتها، فلا يُؤكَّد بها شيء. اذكر قاعدة معتمدة، أو المستند الذي قررت فيه جهة رسمية ذلك.'],
        'a_confirmed_risk_keeps_its_rule' => ['This has been confirmed, so its rule and what was checked stay as they were.', 'أُكِّدت هذه المخاطرة، فتبقى قاعدتها وما فُحص كما كان.'],
        'a_rule_needs_a_jurisdiction' => ['Say which country this risk falls under. A rule is one place\'s law.', 'اذكر الدولة التي تتبعها هذه المخاطرة، فالقاعدة من قانون مكان بعينه.'],
        'missing:legal_rule_version_id' => ['Choose the rule this breaks.', 'اختر القاعدة المخالَفة.'],
        'not_asked' => ['One of the answers is to something the rule does not ask a person.', 'إحدى الإجابات عن أمر لا تسأل القاعدة أحداً عنه.'],
        'not_an_answer' => ['One of the answers is not in the form the rule asks for.', 'إحدى الإجابات ليست بالصيغة التي تطلبها القاعدة.'],

        'cannot_move' => ['It cannot move there from where it is now.', 'لا يمكن نقلها إلى هذه الحالة من حالتها الحالية.'],
        'missing_document' => ['Before this can close, attach: {of}.', 'قبل الإغلاق أرفق: {of}.'],
        'missing:closure_note' => ['Say why it is being closed.', 'اذكر سبب الإغلاق.'],
        'closing_needs_an_approval' => ['Closing a risk needs a second person to agree. Ask for the approval first.', 'يحتاج إغلاق المخاطرة إلى موافقة شخص ثانٍ. اطلب الموافقة أولاً.'],
        'not_a_closing_state' => ['Choose how it is being closed: resolved, accepted or withdrawn.', 'اختر كيف تُغلق: عولجت أو قُبلت أو سُحبت.'],
        'a_closure_is_already_waiting' => ['A request to close this is already waiting for an answer.', 'يوجد طلب إغلاق ينتظر الرد بالفعل.'],
        'not_the_approval_for_this' => ['That approval is for something else.', 'هذه الموافقة تخص أمراً آخر.'],
        'not_approved' => ['Nobody has agreed to this yet.', 'لم يوافق أحد على هذا بعد.'],
        'expired' => ['The approval has run out. Ask for it again.', 'انتهت مدة الموافقة. اطلبها من جديد.'],
        'already_consumed' => ['This approval has already been used.', 'استُخدمت هذه الموافقة من قبل.'],
        'approver_may_not_any_more' => ['Whoever approved this may not approve it any more. Ask for the approval again.', 'من منح هذه الموافقة لم يعد مخوّلاً بمنحها. اطلب الموافقة من جديد.'],
        'unknown:approval' => ['The approval could not be found.', 'لم يُعثر على الموافقة.'],
        'the_evidence_has_moved' => ['The evidence has changed since this was approved, so the approval no longer covers it. Ask again.', 'تغيّر الدليل منذ الموافقة، فلم تعد تشمله. اطلبها من جديد.'],
        'the_risk_has_moved' => ['The risk itself has changed since this was approved, so the approval no longer covers it. Ask again.', 'تغيّرت المخاطرة نفسها منذ الموافقة، فلم تعد تشملها. اطلبها من جديد.'],

        'missing:reason' => ['Say why it is being corrected.', 'اذكر سبب التصحيح.'],
        'nothing_was_changed' => ['Nothing here differs from what is on record.', 'لا شيء هنا يختلف عن المسجَّل.'],
        'unknown:legal_obligation_id' => ['That duty could not be found among this company\'s duties.', 'لم يُعثر على هذا الالتزام بين التزامات هذه الشركة.'],
        'not_shown_to_you' => ['Part of this is not shown to you, so you cannot correct it.', 'جزء من هذا لا يظهر لك، فلا يمكنك تصحيحه.'],
        'an_imposed_penalty_moves_by_a_decision' => ['An authority set this amount. Record its later decision to change it.', 'حدّدت جهة رسمية هذا المبلغ. سجّل قرارها اللاحق لتغييره.'],
        'an_imposed_penalty_has_its_paper' => ['A penalty an authority imposed is recorded with its decision: the day, the amount and the paper.', 'الغرامة التي فرضتها جهة رسمية تُسجَّل مع قرارها: اليوم والمبلغ والمستند.'],
        'an_estimate_comes_from_its_rule' => ['An estimate from a rule is worked out from that rule and is not typed in.', 'التقدير المستند إلى قاعدة يُحسب من تلك القاعدة ولا يُكتب يدوياً.'],
        'whoever_lowered_it_does_not_close_it' => ['You lowered this confirmed breach from critical, so somebody else has to close it.', 'خفّضتَ هذه المخالفة المؤكَّدة عن الدرجة الحرجة، فيلزم أن يغلقها شخص آخر.'],

        'unknown:legal_document_id' => ['That document is not among this company\'s documents.', 'هذا المستند ليس بين مستندات هذه الشركة.'],
        'the_paper_is_evidence_already' => ['This document is evidence of this risk already.', 'هذا المستند دليل على هذه المخاطرة بالفعل.'],
        'integrity' => ['The file of this document is no longer the one that arrived, so it proves nothing. Upload the original again.', 'ملف هذا المستند لم يعد الملف الذي وصل، فلا يثبت شيئاً. ارفع الأصل من جديد.'],
        'integrity:no_original' => ['No file was ever uploaded for this document, so it proves nothing yet.', 'لم يُرفع ملف لهذا المستند، فلا يثبت شيئاً بعد.'],
        'integrity:bytes_discarded' => ['The file of this document was deleted when its retention ended.', 'حُذف ملف هذا المستند عند انتهاء مدة حفظه.'],
        'quarantined' => ['The file of this document was set aside by the virus scan and cannot be used.', 'عُزل ملف هذا المستند عند فحص الفيروسات، فلا يمكن استخدامه.'],

        'a_fine_stands_on_it' => ['An authority has set a fine on this risk, so it cannot be withdrawn as if it had never been one. Resolve or accept it.', 'فرضت جهة رسمية غرامة على هذه المخاطرة، فلا تُسحب كأنها لم تكن. عالجها أو اقبلها.'],
        'a_closed_risk_takes_no_fine' => ['This risk is closed and has no fine on it. Record a new risk for this decision.', 'هذه المخاطرة مغلقة ولا غرامة عليها. سجّل مخاطرة جديدة لهذا القرار.'],
        'a_change_of_the_fine_is_waiting' => ['A lower amount is already waiting for somebody else to agree. Record this once that is answered or taken back.', 'يوجد مبلغ أقل ينتظر موافقة شخص آخر. سجّل هذا بعد الرد عليه أو سحبه.'],
        'a_fine_is_not_negative' => ['A fine cannot be below zero.', 'لا تكون الغرامة أقل من صفر.'],
        'nothing_is_asked_for_yet' => ['No fine is on record here, so there is none to take away. Give the amount the authority set.', 'لا غرامة مسجَّلة هنا لتُسقط. اذكر المبلغ الذي حددته الجهة.'],
        'more_decimals_than_the_currency_has' => ['This amount has more decimals than its currency has.', 'في هذا المبلغ منازل عشرية أكثر مما في عملته.'],
        'in_the_future:decided_on' => ['The day of the decision has not come yet.', 'لم يحلّ يوم القرار بعد.'],
        'due_before_it_was_decided' => ['It cannot be due before the day it was decided.', 'لا يحين موعد سدادها قبل يوم القرار.'],
        'missing:paper' => ['Name the paper of the decision: a document, a letter on file, or what the paper is called.', 'اذكر مستند القرار: مستنداً محفوظاً أو مراسلة محفوظة أو اسم الورقة.'],
        'unknown:document_id' => ['That document is not among this company\'s documents.', 'هذا المستند ليس بين مستندات هذه الشركة.'],
        'unknown:correspondence_id' => ['That letter is not among this company\'s letters.', 'هذه المراسلة ليست بين مراسلات هذه الشركة.'],
        'unknown:legal_case_id' => ['That case is not tied to this risk.', 'هذه القضية غير مرتبطة بهذه المخاطرة.'],
        'it_paid_none_of_it' => ['This cost is not among what was paid of this fine.', 'هذه التكلفة ليست مما سُدِّد من هذه الغرامة.'],
        'no_fine_stands' => ['No fine is on record for this risk.', 'لا غرامة مسجَّلة على هذه المخاطرة.'],
        'a_fine_on_a_tax_is_paid_there' => ['This fine is on the register of its tax. Record what was paid there.', 'هذه الغرامة في سجل ضريبتها. سجّل ما سُدِّد هناك.'],
        'unknown:legal_cost_id' => ['That payment is not among this company\'s legal costs.', 'هذا السداد ليس بين التكاليف القانونية لهذه الشركة.'],
        'the_payment_is_of_another_fine' => ['That payment already belongs to a fine.', 'هذا السداد يخص غرامة أخرى بالفعل.'],
        'unknown:fine' => ['What this request is about is no longer there.', 'لم يعد ما يخصه هذا الطلب موجوداً.'],
        'already_over' => ['This was already decided or taken back.', 'بُتّ في هذا أو سُحب من قبل.'],
        'may_not_see_what_is_asked_for' => ['Agreeing to a lower fine takes being able to see amounts. Ask somebody who can.', 'لا يوافق على خفض غرامة إلا من يستطيع رؤية المبالغ. اطلب ذلك ممن يستطيع.'],
        'put_it_on_its_tax_first' => ['Say first which tax this fine is on. After that, record the later decision.', 'حدّد أولاً الضريبة التي تخصها هذه الغرامة، ثم سجّل القرار اللاحق.'],
        'it_is_on_its_tax_already' => ['This fine is on the register of its tax already.', 'هذه الغرامة في سجل ضريبتها بالفعل.'],
        'it_was_paid_as_a_cost' => ['Something was paid of this fine as a legal cost. Take that off the legal costs first and record it as paid on the tax.', 'سُدِّد شيء من هذه الغرامة كتكلفة قانونية. احذفه من التكاليف القانونية أولاً وسجّله سداداً على الضريبة.'],
        'the_penalty_is_of_another_amount' => ['The penalty on that tax is not of this amount and currency.', 'الغرامة على تلك الضريبة ليست بهذا المبلغ وهذه العملة.'],
        'a_fine_on_a_tax_keeps_its_currency' => ['This fine is on the register of its tax in one currency, so a later decision about it is recorded in that currency.', 'هذه الغرامة في سجل ضريبتها بعملة واحدة، فيُسجَّل القرار اللاحق بشأنها بالعملة نفسها.'],
        'unknown:legal_tax_liability_event_id' => ['That penalty is not on a tax register you can open, or it belongs to another risk.', 'هذه الغرامة ليست في سجل ضريبة يمكنك فتحه، أو تخص مخاطرة أخرى.'],
        'not_the_tax_registers' => ['Your role does not include recording on the registers of taxes, and this fine is on one.', 'لا يتضمن دورك التسجيل في سجلات الضرائب، وهذه الغرامة في أحدها.'],

        'the_risk_is_closed' => ['This risk is closed.', 'هذه المخاطرة مغلقة.'],
        'title_is_blank' => ['Say what has to be done.', 'اذكر ما يجب عمله.'],
        'blocked_states_no_reason' => ['Say what is holding it up.', 'اذكر ما يعطّله.'],
        'progress_is_not_a_percentage' => ['Progress is a number from 0 to 100.', 'التقدّم رقم من 0 إلى 100.'],
        'not_a_date' => ['That is not a date.', 'هذا ليس تاريخاً.'],

        'a_penalty_needs_a_jurisdiction' => ['Say which country this risk falls under. A penalty is one country\'s law.', 'اذكر الدولة التي تتبعها هذه المخاطرة، فالغرامة من قانون دولة بعينها.'],
        'a_stated_penalty_is_not_estimated' => ['This penalty was imposed or agreed at a stated amount, and an estimate does not replace it.', 'هذه الغرامة مفروضة أو متفق عليها بمبلغ مذكور، ولا يحل تقديرٌ محلها.'],
        'unknown:legal_rule_version_id' => ['That rule could not be found.', 'لم يُعثر على هذه القاعدة.'],
        'not_a_penalty_rule' => ['That rule does not state a penalty.', 'هذه القاعدة لا تنص على غرامة.'],
        'not_an_approved_rule' => ['That rule has not been approved, so nothing can be worked out from it.', 'لم تُعتمد هذه القاعدة، فلا يُحسب منها شيء.'],
        'another_jurisdictions_rule' => ['That rule belongs to another place.', 'هذه القاعدة لمكان آخر.'],
        'not_in_force_on' => ['That rule was not in force on {of}.', 'لم تكن هذه القاعدة سارية في {of}.'],
        'two_versions_claim_the_day' => ['Two versions of that rule both claim this day. Somebody has to settle which applied before it can be used.', 'تتنازع هذا اليوم نسختان من القاعدة، ويلزم حسم أيهما كانت سارية قبل استخدامها.'],
        'this_rule_does_not_apply' => ['What is on record about this company says that rule does not apply to it.', 'المسجَّل عن هذه الشركة يفيد بأن القاعدة لا تنطبق عليها.'],
        'this_rule_cannot_be_priced' => ['This rule states its penalty in a way that cannot be worked out as an amount.', 'تذكر هذه القاعدة غرامتها بصيغة لا تُحسب مبلغاً.'],
        'missing:base_amount' => ['This penalty is a percentage. Give the amount it is charged on.', 'هذه الغرامة نسبة. اذكر المبلغ الذي تُحسب عليه.'],
        'missing:base_currency' => ['Choose the currency of that amount.', 'اختر عملة هذا المبلغ.'],
        'a_base_is_not_negative' => ['The amount it is charged on cannot be below zero.', 'لا يكون المبلغ الذي تُحسب عليه أقل من صفر.'],
        'missing:late_until' => ['This penalty grows with time. Give the date it was due and the date to count to.', 'تزيد هذه الغرامة بمرور الوقت. اذكر تاريخ الاستحقاق والتاريخ الذي يُحسب حتى نهايته.'],
        'missing:times' => ['Say how many times it happened.', 'اذكر كم مرة حدث ذلك.'],
        'nothing_is_late_yet' => ['The date to count to is not after the date it was due, so nothing is late.', 'التاريخ المحسوب إليه ليس بعد تاريخ الاستحقاق، فلا تأخير.'],

        'the_person_has_no_active_account' => ['That person no longer has an active account.', 'لم يعد لهذا الشخص حساب نشط.'],
        'the_person_may_not_read_legal_work' => ['That person cannot open the Legal Center, so they would never see this.', 'لا يستطيع هذا الشخص فتح المركز القانوني، فلن يرى هذا.'],
        'the_person_does_not_reach_this_entity' => ['That person has no access to this company, so they would never see this.', 'لا صلاحية لهذا الشخص على هذه الشركة، فلن يرى هذا.'],
        'the_person_is_from_outside' => ['That person is an outside adviser, and this work stays with your own people.', 'هذا الشخص مستشار خارجي، وهذا العمل يبقى مع أهل المنشأة.'],
        'the_person_does_not_reach_this_company' => ['That person has no access to this company, so they would never see this.', 'لا صلاحية لهذا الشخص على هذه الشركة، فلن يرى هذا.'],
    ];

    /** What a piece of evidence is called inside a sentence. */
    private const EVIDENCE = [
        'document' => ['the document', 'المستند'],
        'transaction' => ['the transaction', 'المعاملة'],
        'filing_receipt' => ['the filing receipt', 'إيصال التقديم'],
        'correspondence' => ['the correspondence', 'المراسلة'],
        'calculation' => ['the calculation', 'الحساب'],
        'external_reference' => ['the external reference', 'المرجع الخارجي'],
    ];

    /** Whether this is a refusal of the register, or one of another whose words are elsewhere. */
    public static function knows(string $code): bool
    {
        return ProblemSentences::has([...ApprovalWords::SENTENCES, ...self::SENTENCES], $code);
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $codes): array
    {
        return ProblemSentences::explain(
            // The gate refuses in its own words where a risk has none for it.
            [...ApprovalWords::SENTENCES, ...self::SENTENCES],
            ['This could not be recorded as it was given.', 'تعذّر تسجيل هذا بالصورة المذكورة.'],
            $codes,
            self::EVIDENCE,
        );
    }
}
