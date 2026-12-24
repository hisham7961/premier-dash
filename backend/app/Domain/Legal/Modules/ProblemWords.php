<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\Modules\Records\RecordKind;

/**
 * Why something was refused, in the words a person reads.
 *
 * The services answer with stable keys. Both clients would otherwise each translate every key into
 * two languages, and the first one somebody forgot would reach a screen as `required:fields.ends_on`.
 */
final class ProblemWords
{
    /** What an input is called, where no register's own field names it. */
    private const FIELDS = [
        'label' => ['Title', 'العنوان'],
        'title' => ['Title', 'العنوان'],
        'jurisdiction_id' => ['Country', 'الدولة'],
        'authority_id' => ['Authority', 'الجهة المختصة'],
        'parent_record_id' => ['What it belongs to', 'ما يتبع له'],
        'owner_user_id' => ['Owner', 'المسؤول'],
        'assigned_to' => ['Who will do it', 'المكلَّف به'],
        'columns' => ['Columns', 'الأعمدة'],
        'documents' => ['Documents', 'المستندات'],
        'retain_until' => ['Keep the personal data until', 'الاحتفاظ بالبيانات الشخصية حتى'],
        'legal_document_id' => ['Document', 'المستند'],
        'legal_document' => ['Document', 'المستند'],
        'document_ids' => ['Document', 'المستند'],
        'evidence' => ['Evidence', 'الدليل'],
        'citation' => ['Passage it was read from', 'الفقرة التي قُرئ منها'],
        'confidence' => ['Confidence', 'درجة الثقة'],
        'provenance' => ['Where it came from', 'مصدره'],
        'kind' => ['Register', 'السجل'],
        'legal_entity' => ['Legal entity', 'الكيان القانوني'],
        'entities' => ['Legal entities', 'الكيانات القانونية'],
        'module_key' => ['Area', 'المجال'],
        'source_class' => ['What asks for it', 'مصدر المتطلب'],
        'counterparty' => ['Other party', 'الطرف الآخر'],
        'agreement_document_id' => ['Contract document', 'مستند العقد'],
        'clause' => ['Clause', 'البند التعاقدي'],
        'platform' => ['Platform', 'المنصة'],
        'document_reference' => ['Platform document', 'مستند المنصة'],
        'document_title' => ['Document title', 'عنوان المستند'],
        'document_version' => ['Document version or date', 'نسخة المستند أو تاريخه'],
        'document_dated_on' => ['Document date', 'تاريخ المستند'],
        'document_retrieved_on' => ['Date it was read', 'تاريخ الاطلاع عليه'],
        'approved_by_name' => ['Approved by', 'اعتمدها'],
        'approved_on' => ['Approved on', 'تاريخ الاعتماد'],
        'policy_record_id' => ['Policy', 'السياسة'],
        'issuer' => ['Issued by', 'الجهة المُصدِرة'],
        'legal_rule_version_id' => ['Approved rule', 'القاعدة المعتمدة'],
        'applicability' => ['Whether it applies', 'هل ينطبق'],
        'applicability_reason' => ['Why it does not apply', 'سبب عدم الانطباق'],
        'status_reason' => ['Reason', 'السبب'],
        'compliance_record_id' => ['What it is about', 'ما يتعلق به'],
        'compliance_requirement_id' => ['Requirement', 'المتطلب'],
        'legal_obligation_id' => ['Obligation', 'الالتزام'],
        'compliance_control' => ['Control', 'الضابط'],
        'outcome' => ['Result', 'النتيجة'],
        'note' => ['Note', 'الملاحظة'],
        'assessed_on' => ['Assessed on', 'تاريخ التقييم'],
        'due_on' => ['Due date', 'موعد الاستحقاق'],
        'purpose' => ['Purpose', 'الغرض'],
        'recipient' => ['Recipient', 'المستلِم'],
        'body' => ['Text', 'النص'],
        'language' => ['Language', 'اللغة'],
        'given_at' => ['When it was given', 'وقت التسليم'],
        'given_by_name' => ['Given by', 'سلَّمه'],
        'given_how' => ['How it was given', 'طريقة التسليم'],
        'proof_document_id' => ['Proof', 'ما يثبت التسليم'],
        'withdrawn_because' => ['Reason', 'السبب'],
        'recurrence' => ['How often', 'التكرار'],
        'starts_on' => ['First day', 'أول يوم'],
        'steps' => ['Steps', 'الخطوات'],
        'stopped_because' => ['Reason', 'السبب'],
        'status' => ['Status', 'الحالة'],
        'file' => ['File', 'الملف'],
        'list_key' => ['List name', 'اسم القائمة'],
        'control_key' => ['Short name', 'الاسم المختصر'],
        'test_frequency' => ['How often it is tested', 'تكرار اختباره'],
        'examined' => ['What was looked at', 'ما جرى الاطلاع عليه'],
        'remediation_document_id' => ['Proof it was put right', 'ما يثبت المعالجة'],
        'remediation_plan' => ['How it will be put right', 'خطة المعالجة'],
        'target_date' => ['Target date', 'التاريخ المستهدف'],
        'legal_risk_id' => ['Risk', 'المخاطرة'],
        'period_start' => ['Period from', 'الفترة من'],
        'period_end' => ['Period to', 'الفترة إلى'],
        'result' => ['Result', 'النتيجة'],
        'reason' => ['Reason', 'السبب'],
        'severity' => ['How serious it is', 'درجة الخطورة'],
        'likelihood' => ['How likely it is to do harm', 'مدى احتمال وقوع الضرر'],
        'category' => ['Kind of cost', 'نوع التكلفة'],
        'state' => ['Spent or owed', 'مدفوع أم مستحق'],
        'amount' => ['Amount', 'المبلغ'],
        'currency' => ['Currency', 'العملة'],
        'on_date' => ['Date', 'التاريخ'],
        'legal_case_id' => ['Case', 'القضية'],
        'legal_entity_registration_id' => ['Registration', 'التسجيل'],
        'subject_kind' => ['Who is compared', 'مَن تجري مقارنته'],
        'adjudication' => ['Decision', 'القرار'],
    ];

    /** Keys that carry a field after the colon. `%s` is that field's name. */
    private const ABOUT_A_FIELD = [
        'required' => ['%s is needed.', 'يجب إدخال %s.'],
        'unknown' => ['%s: this was not found, or you do not have access to it.', '%s: لم يُعثر عليه، أو لا تملك صلاحية الوصول إليه.'],
        'invalid' => ['%s: this value cannot be read.', '%s: تعذّر قراءة هذه القيمة.'],
        'masked' => ['%s was hidden from you, so it cannot be saved back.', 'لا يمكنك الاطلاع على %s، فلا يمكن حفظه من جديد.'],
        'erased' => ['%s was erased when its retention ended.', 'حُذف محتوى %s عند انتهاء مدة الاحتفاظ.'],
        'in_the_past' => ['%s has already passed.', '%s تاريخ مضى.'],
        'in_the_future' => ['%s cannot be in the future.', 'لا يمكن أن يكون %s في المستقبل.'],
        'before_it_starts' => ['%s is before the start date.', '%s يسبق تاريخ البداية.'],
        'before_the_version_it_replaces' => ['%s must be after the start of the version it replaces.', 'يجب أن يكون %s بعد بداية النسخة السابقة.'],
        'before_the_approval' => ['%s is before the text was approved.', '%s يسبق اعتماد النص.'],
        'before_the_step_it_follows' => ['A step cannot be due before the step it follows.', 'لا يمكن أن يحين موعد خطوة قبل الخطوة التي تسبقها.'],
        'not_for_this_source' => ['%s does not belong to this kind of source.', '%s لا يخص هذا النوع من المصادر.'],
        'decided_by_the_rule' => ['%s comes from the approved rule and cannot be changed here.', '%s يأتي من القاعدة المعتمدة ولا يُغيَّر من هنا.'],
        'already_uploaded' => ['This file has already been uploaded.', 'سبق رفع هذا الملف.'],
        'unreadable' => ['The file could not be read.', 'تعذّرت قراءة الملف.'],
        'holds_no_rows' => ['This is not a CSV file. Save the list as CSV and upload it again.', 'هذا ليس ملف CSV. احفظ القائمة بصيغة CSV ثم ارفعها من جديد.'],
        'empty' => ['The file holds no names.', 'لا يتضمن الملف أي أسماء.'],
        'already_used' => ['%s is already used here.', 'سبق استخدام %s هنا.'],
        'not_in_this_report' => ['This report cannot be narrowed by %s.', 'لا يمكن تصفية هذا التقرير بحسب %s.'],
    ];

    /** Keys that stand alone, whatever follows the colon. */
    private const ALONE = [
        'no_approved_rule_applies' => ['No approved rule says this business is covered, so nothing can be recorded here yet.', 'لا توجد قاعدة معتمدة تقول إن هذه المنشأة مشمولة، فلا يمكن تسجيل شيء هنا بعد.'],
        'entity_not_formed_yet' => ['This company does not exist yet, so no law asks anything of it.', 'هذه الشركة لم تُؤسَّس بعد، فلا يطلب منها أي قانون شيئاً.'],
        'needs_an_assessment' => ['This status comes from an assessment with evidence. Record an assessment.', 'هذه الحالة تأتي من تقييم مدعوم بدليل. سجّل تقييماً.'],
        'applicability' => ['Whether it applies has to be known before it can be assessed.', 'يجب أن يُعرف إن كان ينطبق قبل تقييمه.'],
        'not_open' => ['It is closed, replaced or no longer used, so it cannot be changed.', 'هو مغلق أو حلّ محله غيره أو لم يعد مستخدماً، فلا يمكن تغييره.'],
        'retired' => ['It no longer applies, so it cannot be changed.', 'لم يعد ينطبق، فلا يمكن تغييره.'],
        'somebody_relied_on_it' => ['Somebody has already relied on this version. Record a new version instead.', 'سبق أن استند أحدهم إلى هذه النسخة. سجّل نسخة جديدة بدلاً من ذلك.'],
        'this_kind_has_no_versions' => ['This register keeps no versions. Change the entry itself.', 'هذا السجل لا يحفظ نسخاً. عدّل القيد نفسه.'],
        'this_kind_takes_no_title' => ['This entry is about a person, so it takes no title of its own. Put the name in its own field.', 'هذا القيد يخص شخصاً، فلا يُكتب له عنوان. اكتب الاسم في حقله.'],
        'this_register_keeps_no_passage' => ['Entries of this register are not read out of a paper, so a passage has no place on them. Attach the paper instead.', 'قيود هذا السجل لا تُقرأ من مستند، فلا مكان فيها لفقرة. أرفق المستند نفسه.'],
        'not_what_was_read_any_more' => ['The paper was read again or replaced since this page was opened. Look at what it says now.', 'أُعيدت قراءة المستند أو استُبدل بعد فتح هذه الصفحة. اطّلع على ما يرد فيه الآن.'],
        'nothing_to_compare_with' => ['You may not read the words of papers here, so there is nothing for you to compare with the entry.', 'لا تملك صلاحية الاطلاع على نصوص المستندات هنا، فلا يوجد ما تقارنه بالقيد.'],
        'already_taken_over' => ['This has been dealt with already.', 'سبق البتّ في هذا.'],
        'cannot_be_counted_yet' => ['This day is counted back from the end of the contract. Record the end first.', 'يُحسب هذا اليوم رجوعاً من تاريخ انتهاء العقد. سجّل تاريخ الانتهاء أولاً.'],
        'passages_are_not_open_to_you' => ['You may not read the words of papers here, so you cannot write a passage either. Leave it empty.', 'لا تملك صلاحية الاطلاع على نصوص المستندات هنا، فلا يمكنك كتابة فقرة منها. اترك الحقل فارغاً.'],
        'this_kind_has_no_parent' => ['This entry does not belong under another.', 'هذا القيد لا يتبع قيداً آخر.'],
        'cannot_move' => ['It cannot go to that status from where it is.', 'لا يمكن نقله إلى تلك الحالة من حالته الحالية.'],
        'nothing_to_confirm' => ['There is nothing waiting to be confirmed.', 'لا يوجد ما ينتظر التأكيد.'],
        'nothing_to_decide' => ['This register does not ask for a decision.', 'هذا السجل لا يتطلب قراراً.'],
        'not_confirmed' => ['It was read from a document by a machine. A person has to confirm it first.', 'قُرئ آلياً من مستند. يجب أن يؤكده شخص أولاً.'],
        'already_given' => ['It has already been recorded as given, so its text is fixed.', 'سُجّل تسليمه من قبل، فلا يتغيّر نصه.'],
        'withdrawn' => ['It was withdrawn.', 'جرى سحبه.'],
        'erased' => ['Its text was erased when the retention period ended.', 'حُذف نصه عند انتهاء مدة الاحتفاظ.'],
        'not_approved' => ['Nobody has approved this exact text yet, so it cannot be recorded as given.', 'لم يعتمد أحد هذا النص بعينه بعد، فلا يمكن تسجيل تسليمه.'],
        'waiting_for_approval' => ['It is waiting for somebody else to approve it.', 'هو بانتظار اعتماد شخص آخر.'],
        'not_its_turn' => ['The step before it is not finished.', 'لم تنتهِ الخطوة التي تسبقها.'],
        'the_run_has_ended' => ['This run has ended.', 'انتهى هذا المسار.'],
        'not_active' => ['This workflow is no longer used.', 'لم يعد هذا المسار مستخدماً.'],
        'one_subject_only' => ['It can be about one thing only.', 'لا يمكن أن يتعلق إلا بأمر واحد.'],
        'already_open_for_this_period' => ['It is already open for this period.', 'هو مفتوح بالفعل لهذه الفترة.'],
        'too_many_steps' => ['There are too many steps.', 'عدد الخطوات أكبر من المسموح.'],
        'too_many_rows' => ['The file holds more lines than can be taken in at once.', 'عدد أسطر الملف أكبر من المسموح في المرة الواحدة.'],
        'missing_column' => ['The first line of the file has to name the columns "reference" and "name".', 'يجب أن يسمّي السطر الأول في الملف العمودين reference و name.'],
        'unreadable_line' => ['One line of the file has no reference or no name, so nothing was taken in.', 'في الملف سطر بلا مرجع أو بلا اسم، فلم يُحفظ منه شيء.'],
        'digest_mismatch' => ['It changed after it was approved, so the approval no longer covers it.', 'تغيّر بعد اعتماده، فلم يعد الاعتماد يشمله.'],
        'expired' => ['The approval has expired. Ask for a new one.', 'انتهت مدة الاعتماد. اطلب اعتماداً جديداً.'],
        'already_consumed' => ['The approval has already been used.', 'سبق استخدام هذا الاعتماد.'],
        'approver_may_not_any_more' => ['Whoever approved this may not approve it any more. Ask for the approval again.', 'من منح هذا الاعتماد لم يعد مخوّلاً بمنحه. اطلب الاعتماد من جديد.'],
        'needs_a_second_person' => ['Somebody else has to do this.', 'يجب أن يقوم بذلك شخص آخر.'],
        'tester_cannot_close' => ['Whoever ran the test cannot also close the failure it found.', 'لا يجوز لمن أجرى الاختبار أن يغلق الإخفاق الذي كشفه.'],
        'already_closed' => ['It is already closed.', 'هو مغلق من قبل.'],
        'a_review_is_open' => ['Somebody was already asked to review it and has not finished. Give that review to somebody else instead.', 'طُلبت مراجعته من شخص آخر ولم ينتهِ منها بعد. أسند تلك المراجعة إلى غيره بدلاً من طلب مراجعة جديدة.'],
        'the_person_may_not_read_this_area' => ['That person may not open the area this is about.', 'لا يحق لذلك الشخص فتح المجال الذي يخصه هذا العمل.'],
        'control_is_retired' => ['This control is no longer used.', 'لم يعد هذا الضابط مستخدماً.'],
        'already_decided' => ['A decision has already been recorded.', 'سُجّل قرار من قبل.'],
        'nobody_confirmed_it' => ['Nobody confirmed that this is the party on the list, so there is nothing to follow from it.', 'لم يؤكد أحد أن هذا هو الطرف الوارد في القائمة، فلا يترتب عليه شيء.'],
        'mark_already_lifted' => ['The mark was already taken off this party.', 'سبق رفع العلامة عن هذا الطرف.'],
        'its_risk_is_open' => ['A risk about this party is open already.', 'توجد مخاطرة مفتوحة بشأن هذا الطرف.'],
        'an_assessment_keeps_its_evidence' => ['An assessment relied on this document, so it stays. Record a new assessment instead.', 'استند تقييم إلى هذا المستند، فيبقى مرفقاً. سجّل تقييماً جديداً بدلاً من ذلك.'],
        'a_fine_is_paid_as_a_penalty' => ['This paid a fine that is on record, so it stays a penalty.', 'سُدِّدت به غرامة مسجَّلة، فيبقى غرامة.'],
        'not_the_currency_of_the_fine' => ['Give what was paid in the currency of the fine.', 'اذكر ما سُدِّد بعملة الغرامة.'],
        'more_than_is_left_of_the_fine' => ['This is more than is left of the fine it pays.', 'هذا أكثر من المتبقي من الغرامة التي يسددها.'],
        'nobody_on_file' => ['This legal entity\'s file names no shareholder, beneficial owner, director or bank yet.', 'لا يذكر ملف هذا الكيان أي مساهم أو مستفيد فعلي أو مدير أو بنك بعد.'],
    ];

    /**
     * @param  list<string>  $problems
     * @return list<array{code: string, field: string|null, en: string, ar: string}>
     */
    public static function explain(array $problems, ?RecordKind $kind = null): array
    {
        return array_map(static function (string $problem) use ($kind): array {
            [$what, $field] = [...explode(':', $problem, 2), null];
            [$en, $ar] = self::sentence($what, $field, $kind);

            return ['code' => $problem, 'field' => $field, 'en' => $en, 'ar' => $ar];
        }, array_values($problems));
    }

    /** @return array{0: string, 1: string} */
    private static function sentence(string $what, ?string $field, ?RecordKind $kind): array
    {
        if ($what === 'needs' && $field === Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) {
            return [
                'You may not see the names of people here, so you cannot write them either.',
                'لا تملك صلاحية الاطلاع على أسماء الأشخاص هنا، فلا يمكنك كتابتها.',
            ];
        }

        $gates = ApprovalWords::SENTENCES[$field === null ? $what : $what.':'.$field] ?? null;

        // The gate names what it did not find in words. Here it would be named by its key.
        if ($gates !== null && $field !== null && ! isset(self::FIELDS[$field])) {
            return $gates;
        }

        if (isset(self::ABOUT_A_FIELD[$what]) && $field !== null) {
            [$en, $ar] = self::nameOf($field, $kind);

            // Quoted, because a name such as "Keep the personal data until" is not a noun.
            return [sprintf(self::ABOUT_A_FIELD[$what][0], '“'.$en.'”'), sprintf(self::ABOUT_A_FIELD[$what][1], '«'.$ar.'»')];
        }

        return self::ALONE[$what] ?? $gates ?? [
            'This could not be saved. Check what you entered and try again.',
            'تعذّر الحفظ. راجع ما أدخلته ثم حاول مرة أخرى.',
        ];
    }

    /** @return array{0: string, 1: string} */
    private static function nameOf(string $field, ?RecordKind $kind): array
    {
        if (str_starts_with($field, 'fields.')) {
            $declared = $kind?->field(substr($field, 7));

            return $declared === null ? [substr($field, 7), substr($field, 7)] : [$declared->label, $declared->labelAr];
        }

        if (preg_match('/^steps\.(\d+)\./', $field, $step) === 1) {
            return ['Step '.((int) $step[1] + 1), 'الخطوة '.((int) $step[1] + 1)];
        }

        return self::FIELDS[$field] ?? [$field, $field];
    }
}
