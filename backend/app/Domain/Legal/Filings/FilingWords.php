<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\ProblemSentences;
use App\Models\LegalFormDefinition;
use App\Models\LegalTaxonomy;

/**
 * What each refusal in the filing register says to a person, in both languages.
 *
 * A code is `reason` or `reason{of}`. Whatever the engine names after the colon is put into the
 * sentence, so a reader is told which field and not only that there is one.
 */
final class FilingWords
{
    /** For a code nobody has written for. A test looks for those. */
    private const OTHERWISE = ['This could not be done as it was asked.', 'تعذّر تنفيذ هذا بالصورة المطلوبة.'];

    /** @var array<string, array{0: string, 1: string}> */
    private const SENTENCES = [
        // Opening one.
        'unknown:obligation' => ['There is no such obligation.', 'لا يوجد التزام بهذا المعرّف.'],
        'unknown:company' => ['There is no such company, or it is not yours to file for.', 'لا توجد شركة بهذا المعرّف، أو لا يحق لك التقديم عنها.'],
        'company_not_chosen' => ['These books belong to a company that is not among the ones you are looking at. Choose it first.', 'تعود هذه الدفاتر إلى شركة ليست ضمن الشركات المعروضة الآن. اخترها أولاً.'],
        'unknown:authority' => ['Choose one of the authorities of the country this duty comes from.', 'اختر إحدى جهات الدولة التي يأتي منها هذا الواجب.'],
        'unknown:form' => ['There is no such form.', 'لا يوجد نموذج بهذا المعرّف.'],
        'unknown:taxonomy' => ['There is no such taxonomy.', 'لا يوجد تصنيف بهذا المعرّف.'],
        'unknown:filing' => ['There is no such filing.', 'لا يوجد إقرار بهذا المعرّف.'],
        'unknown:subject' => ['What this request was about is no longer on record.', 'لم يعد ما يتعلق به هذا الطلب مسجَّلاً.'],
        'unknown:document' => ['There is no such document on this entity\'s file.', 'لا يوجد مستند بهذا المعرّف في ملف هذا الكيان.'],
        'entity_is_planned' => ['This entity is only planned. Nothing can be filed for a business that has not been registered.', 'هذا الكيان مخطط له فقط. ولا يُقدَّم إقرار عن منشأة لم تُسجَّل بعد.'],
        'name_the_books' => ['This entity keeps more than one set of books. Say which one the filing is for.', 'لهذا الكيان أكثر من دفتر. حدّد الدفتر الذي يخصه الإقرار.'],
        'obligation_does_not_apply' => ['This duty was found not to apply to the entity.', 'تبيّن أن هذا الواجب لا ينطبق على الكيان.'],
        'period_not_stated' => ['Say which period the filing is for.', 'حدّد الفترة التي يخصها الإقرار.'],
        'period_not_the_obligations' => ['The duty is for another period.', 'الواجب يخص فترة أخرى.'],
        'already_open' => ['There is already a filing for this duty, these books and this period.', 'يوجد إقرار لهذا الواجب ولهذه الدفاتر ولهذه الفترة.'],

        // Forms and taxonomies.
        'form_not_approved' => ['This version of the form has not been approved for use here.', 'هذا الإصدار من النموذج غير معتمد للاستخدام هنا.'],
        'form_retired' => ['This version of the form has been withdrawn from use.', 'سُحب هذا الإصدار من النموذج من الاستخدام.'],
        'form_not_for_this_period' => ['This version of the form is not for a period that ends on that day.', 'هذا الإصدار من النموذج ليس لفترة تنتهي في ذلك اليوم.'],
        'form_of_another_authority' => ['This form belongs to another authority.', 'هذا النموذج يخص جهة أخرى.'],
        'taxonomy_not_approved' => ['This version of the taxonomy has not been approved for use here.', 'هذا الإصدار من التصنيف غير معتمد للاستخدام هنا.'],
        'taxonomy_retired' => ['This version of the taxonomy has been withdrawn from use.', 'سُحب هذا الإصدار من التصنيف من الاستخدام.'],
        'taxonomy_not_for_this_period' => ['This version of the taxonomy is not for a period that ends on that day.', 'هذا الإصدار من التصنيف ليس لفترة تنتهي في ذلك اليوم.'],
        'taxonomy_of_another_authority' => ['This taxonomy belongs to another authority.', 'هذا التصنيف يخص جهة أخرى.'],
        'taxonomy_not_named' => ['Say which version of which taxonomy the document is to be written in.', 'حدّد التصنيف وإصداره اللذين يُكتب بهما المستند.'],
        'figure_not_mapped' => ['The taxonomy has no concept chosen for: {of}.', 'لم يُحدَّد في التصنيف مفهوم لهذا الرقم: {of}.'],
        'nothing_to_report' => ['None of what this filing says has a concept in the taxonomy.', 'لا شيء مما في هذا الإقرار مرتبط بمفهوم في التصنيف.'],
        'identifier_not_on_record' => ['The number that identifies the entity in this taxonomy is not on its record.', 'الرقم الذي يعرّف الكيان في هذا التصنيف غير مسجَّل في ملفه.'],
        'approved_does_not_change' => ['An approved version no longer changes. Describe another version beside it.', 'الإصدار المعتمد لا يتغيّر. أضف إصداراً آخر إلى جانبه.'],
        'waiting_for_a_decision' => ['This version is waiting for a decision. Take the request back first.', 'هذا الإصدار بانتظار قرار. اسحب الطلب أولاً.'],
        'version_exists' => ['This version is already on record.', 'هذا الإصدار مسجَّل من قبل.'],
        'runs_backwards' => ['The last day is before the first one.', 'اليوم الأخير يسبق اليوم الأول.'],
        'no_fields' => ['Describe at least one field.', 'صِف خانة واحدة على الأقل.'],
        'no_mappings' => ['No figure has a concept yet.', 'لم يُربط أي رقم بمفهوم بعد.'],
        'no_schema' => ['The schema this taxonomy starts from has not been uploaded.', 'لم يُرفع مخطط التصنيف الذي يبدأ منه.'],
        'field_key_not_readable' => ['The key "{of}" may hold only letters, digits, dots, hyphens and underscores.', 'المفتاح "{of}" لا يقبل سوى الأحرف اللاتينية والأرقام والنقطة والشرطة والشرطة السفلية.'],
        'field_named_twice' => ['Two fields have the key "{of}".', 'خانتان بالمفتاح "{of}".'],
        'field_not_named_in_both_languages' => ['Name the field "{of}" in Arabic and in English.', 'سمِّ الخانة "{of}" بالعربية والإنجليزية.'],
        'field_type_unknown' => ['The field "{of}" is of no known type.', 'نوع الخانة "{of}" غير معروف.'],
        'field_figure_unknown' => ['The field "{of}" asks for a figure that is not worked out here.', 'تطلب الخانة "{of}" رقماً لا يُحتسب هنا.'],
        'field_fact_unknown' => ['The field "{of}" asks for something that is not kept about an entity.', 'تطلب الخانة "{of}" معلومة لا تُحفظ عن الكيان.'],
        'field_source_unknown' => ['The field "{of}" does not say where it is filled from.', 'لا تبيّن الخانة "{of}" مصدر تعبئتها.'],
        'field_figure_is_an_amount' => ['The field "{of}" takes a figure, so it has to be an amount.', 'الخانة "{of}" تأخذ رقماً مالياً، فيجب أن يكون نوعها مبلغاً.'],

        'file_path_not_readable' => ['Give the file the path it was published under, in Latin letters.', 'اكتب مسار الملف كما نُشر، بأحرف لاتينية.'],
        'file_not_xml' => ['This is not an XML file that can be read safely.', 'هذا ليس ملف XML يمكن قراءته بأمان.'],
        'file_not_of_a_taxonomy' => ['This file is neither a schema nor a linkbase.', 'هذا الملف ليس مخططاً ولا ملف روابط.'],
        'taxonomy_too_large' => ['The files of one taxonomy may not come to more than 24 MB.', 'لا يجوز أن تتجاوز ملفات التصنيف الواحد 24 ميغابايت.'],
        'figure_unknown' => ['"{of}" is not worked out or kept here.', '"{of}" لا يُحتسب ولا يُحفظ هنا.'],
        'concept_unknown' => ['The taxonomy\'s files declare no concept called "{of}" that fits.', 'لا تعرّف ملفات التصنيف مفهوماً مناسباً بالاسم "{of}".'],
        'concept_is_a_heading' => ['"{of}" is only a heading in the taxonomy. Nothing is reported under it.', '"{of}" مجرد عنوان في التصنيف، ولا يُبلَّغ تحته بشيء.'],
        'concept_of_another_kind' => ['"{of}" does not take a value of this kind.', '"{of}" لا يقبل قيمة من هذا النوع.'],
        'concept_for_a_day' => ['"{of}" is reported for a single day, and this figure is for a whole period.', '"{of}" يُبلَّغ عنه في يوم واحد، وهذا الرقم عن فترة كاملة.'],
        'concept_for_a_period' => ['"{of}" is reported for a period, and this figure is what stands on a single day.', '"{of}" يُبلَّغ عنه عن فترة، وهذا الرقم هو ما كان قائماً في يوم واحد.'],
        'field_of_another_kind' => ['What the taxonomy calls "{of}" is not of the kind this field holds.', 'المفهوم المحدد في التصنيف للخانة "{of}" لا يقبل قيمة من نوعها.'],
        'axis_unknown' => ['The taxonomy has no breakdown called "{of}".', 'لا يوجد في التصنيف محور تفصيل بالاسم "{of}".'],
        'axis_named_twice' => ['"{of}" is named twice. A figure is reported for one member of it.', 'ذُكر "{of}" مرتين، والرقم يُبلَّغ عنه لعضو واحد منه.'],
        'axis_takes_a_value' => ['"{of}" is broken down by a value that is typed in, not by members. That is not written here.', '"{of}" يُفصَّل بقيمة تُكتب لا بأعضاء، وهذا لا يُكتب هنا.'],
        'axis_missing' => ['The taxonomy asks for a member of "{of}" here.', 'يطلب التصنيف هنا عضواً من "{of}".'],
        'axis_of_another_concept' => ['The taxonomy does not break this concept down by "{of}".', 'لا يفصّل التصنيف هذا المفهوم بحسب "{of}".'],
        'concept_not_broken_down' => ['The taxonomy does not break "{of}" down.', 'لا يفصّل التصنيف "{of}".'],
        'member_unknown' => ['"{of}" is not a member the taxonomy has for this breakdown.', '"{of}" ليس من الأعضاء الذين يذكرهم التصنيف لهذا التفصيل.'],
        'member_is_the_default' => ['"{of}" is what is meant where nothing is said, so it is left out.', '"{of}" هو المقصود إن لم يُذكر شيء، فلا يُكتب.'],
        'member_out_of_place' => ['"{of}" stands in the wrong place of the context.', '"{of}" في غير موضعه من السياق.'],
        'members_excluded' => ['The taxonomy rules this combination out for "{of}".', 'يستبعد التصنيف هذا الجمع للمفهوم "{of}".'],
        'decimals_not_stated' => ['Say how many decimal places the figure is exact to, or INF.', 'حدّد عدد المنازل العشرية التي يصحّ الرقم إليها، أو INF.'],
        'identifier_unknown' => ['Say which of the entity\'s numbers identifies it in this taxonomy.', 'حدّد أيّ أرقام الكيان يعرّفه في هذا التصنيف.'],
        'scheme_not_an_address' => ['The identifier scheme is written as an address.', 'يُكتب نظام المعرّفات على هيئة عنوان.'],
        'state_moved' => ['It has changed since this was asked.', 'تغيّر منذ أن قُدِّم هذا الطلب.'],
        'written_by_you' => ['You wrote in this one, so somebody who did not has to approve it.', 'شاركتَ في كتابته، فيعتمده شخص لم يشارك فيها.'],
        'nobody_else_to_approve' => [
            'Nobody here could approve it. That takes somebody with the permission to activate reviewed rules who neither wrote it nor asks for it.',
            'لا يوجد هنا من يستطيع اعتماده، فاعتماده لمن يملك صلاحية تفعيل القواعد المراجَعة ولم يكتبه ولم يطلبه.',
        ],

        // The document and its stages.
        'already_filed' => ['This filing has been handed in and no longer changes. Amend it instead.', 'قُدِّم هذا الإقرار ولم يعد يتغيّر. عدّله بإقرار معدَّل.'],
        'not_filed_yet' => ['Only a filing that has been handed in is amended. This one can still be changed.', 'لا يُعدَّل إلا إقرار قُدِّم. وهذا ما زال قابلاً للتغيير.'],
        'already_amended' => ['A later version already replaces this one.', 'يحل محلّ هذا الإقرار إصدار لاحق.'],
        'reason_not_given' => ['Say why.', 'اذكر السبب.'],
        'answer_unknown' => ['The form has no field to type into called "{of}".', 'لا توجد في النموذج خانة تُكتب بالاسم "{of}".'],
        'not_typed_here' => ['"{of}" is not typed by hand. It follows from the books, from the other lines or from an approved rule.', 'لا يُكتب "{of}" يدوياً، فهو يُستخرج من الدفاتر أو من البنود الأخرى أو من قاعدة معتمدة.'],
        'currency_not_said' => ['Nothing says which currency this company keeps its books in. Record it on the company\'s page, then type the amount.', 'لا شيء يبيّن العملة التي تمسك بها هذه الشركة دفاترها. سجّلها في صفحة الشركة ثم اكتب المبلغ.'],
        'answer_not_readable' => ['"{of}" does not hold a value of its kind.', 'القيمة المكتوبة في "{of}" ليست من نوعها.'],
        'format_unknown' => ['This cannot be made in that format.', 'لا يمكن إعداده بهذه الصيغة.'],
        'held_by_fields' => ['Some fields are not filled.', 'بعض الخانات غير معبّأة.'],
        'held_by_document' => ['There is no document that holds the figures as they are now.', 'لا يوجد مستند يحمل الأرقام كما هي الآن.'],
        'held_by_validation' => ['The document has not passed its checks.', 'لم يجتز المستند فحوصه.'],
        'held_by_closes' => ['The books of this period are not all closed.', 'لم تُقفل دفاتر هذه الفترة كلها.'],
        'review_not_standing' => ['Nobody has reviewed this document as it is.', 'لم يراجع أحد هذا المستند كما هو.'],
        'not_in_review' => ['Ask for a review first.', 'اطلب المراجعة أولاً.'],
        'already_approved' => ['This filing is already approved.', 'هذا الإقرار معتمد من قبل.'],
        'already_waiting' => ['Somebody has already been asked, and has not answered yet.', 'سبق الطلب ولم يُبتّ فيه بعد.'],
        'nothing_waiting' => ['Nothing is waiting for a decision.', 'لا شيء بانتظار قرار.'],
        'document_changed' => ['The file is not the one this request was made for.', 'الملف ليس هو الذي قُدِّم الطلب من أجله.'],

        // Handing it in.
        'not_approved' => ['No document of this filing has been approved.', 'لم يُعتمد أي مستند لهذا الإقرار.'],
        'approval_not_standing' => ['The approval was given to another document.', 'أُعطي الاعتماد لمستند آخر.'],
        'file_not_as_approved' => ['The file kept here is not the one that was approved.', 'الملف المحفوظ هنا ليس هو الذي اعتُمد.'],
        'submitted_in_the_future' => ['It cannot have been handed in at a time that has not come yet.', 'لا يمكن أن يكون قد قُدِّم في وقت لم يأتِ بعد.'],
        'nothing_to_show_for_it' => ['Give the authority\'s number for it or its receipt. If you have neither, say so.', 'اذكر رقم الجهة أو أرفق إيصالها. وإن لم يكن لديك أيٌّ منهما فصرّح بذلك.'],
        'outcome_in_the_future' => ['The answer cannot be dated on a day that has not come yet.', 'لا يمكن أن يكون تاريخ الرد في يوم لم يأتِ بعد.'],
        'outcome_before_submission' => ['The answer cannot be dated before the filing was handed in.', 'لا يمكن أن يسبق تاريخ الرد تاريخ التقديم.'],
        'receipt_already_recorded' => ['A receipt for this is already on record.', 'إيصال هذا التقديم مسجَّل من قبل.'],
        'outcome_already_recorded' => ['The authority\'s answer to this is already on record.', 'رد الجهة على هذا مسجَّل من قبل.'],
        'rejection_without_a_reason' => ['Write down the reason the authority gave.', 'اكتب السبب الذي ذكرته الجهة.'],
        'evidence_not_named' => ['An answer recorded from the authority\'s own document names that document.', 'الرد المأخوذ من مستند الجهة يذكر ذلك المستند.'],

        // Sending it from here.
        'sending_is_off' => ['Sending filings from this platform is switched off.', 'إرسال الإقرارات من هذه المنصة متوقف.'],
        'no_endpoint' => ['No address of this authority is on record.', 'لا يوجد عنوان مسجَّل لهذه الجهة.'],
        'unknown:endpoint' => ['There is no such address.', 'لا يوجد عنوان بهذا المعرّف.'],
        'verification_without_a_source' => ['Say where you saw that this is the authority\'s own address.', 'اذكر أين رأيت أن هذا هو عنوان الجهة.'],
        'endpoint_not_verified' => ['Nobody has confirmed that the address on record is the authority\'s own.', 'لم يؤكد أحد أن العنوان المسجَّل هو عنوان الجهة.'],
        'host_not_approved' => ['Nobody has allowed this platform to talk to that address.', 'لم يسمح أحد لهذه المنصة بالاتصال بذلك العنوان.'],
        'address_not_public' => ['The address on record is not one a public authority would use.', 'العنوان المسجَّل ليس مما تستخدمه جهة عامة.'],
        'no_connector' => ['This platform has no connection to that authority.', 'لا يوجد في هذه المنصة ربط بتلك الجهة.'],
        'no_answer' => ['The authority\'s system did not answer, so nobody knows whether it arrived. Ask the authority before trying again.', 'لم يردّ نظام الجهة، فلا يُعرف إن كان الإقرار قد وصل. اسأل الجهة قبل المحاولة من جديد.'],
        'no_reference_to_ask_about' => ['The authority gave no number to ask about it by.', 'لم تعطِ الجهة رقماً يُستفسر به عنه.'],
        'answer_not_understood' => ['The authority\'s system answered something this platform does not understand. Nothing was recorded.', 'ردّ نظام الجهة بما لا تفهمه هذه المنصة. ولم يُسجَّل شيء.'],
        'sending_not_approved' => ['Nobody has approved sending this document.', 'لم يعتمد أحد إرسال هذا المستند.'],
        'invented_is_not_sent' => ['It is written on a form or in a taxonomy that was invented for trying the software. Nothing of that kind is sent to an authority.', 'أُعدّ على نموذج أو تصنيف مخترع لتجربة البرنامج، ولا يُرسل شيء من ذلك إلى جهة.'],
    ];

    /**
     * @param  list<string>  $problems
     * @param  array<string, array{en: string, ar: string}>  $named  what to call something the code names by its key
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $problems, array $named = []): array
    {
        $words = [];

        foreach ($problems as $problem) {
            // A key is quoted as somebody wrote it, unless there is a name for it.
            $key = explode(':', $problem, 2)[1] ?? '';
            $words[$key] = isset($named[$key]) ? [$named[$key]['en'], $named[$key]['ar']] : [$key, $key];
        }

        return ProblemSentences::explain(self::sentences(), self::OTHERWISE, array_values(array_unique($problems)), $words);
    }

    /**
     * The same, under the names a reason in a list of checks is given by.
     *
     * @param  list<string>  $problems
     * @param  array<string, array{en: string, ar: string}>  $named
     * @return list<array{code: string, message: string, message_ar: string}>
     */
    public static function say(array $problems, array $named = []): array
    {
        return array_map(
            static fn (array $said): array => ['code' => $said['code'], 'message' => $said['en'], 'message_ar' => $said['ar']],
            self::explain($problems, $named),
        );
    }

    public static function has(string $problem): bool
    {
        return isset(self::sentences()[$problem]) || isset(self::sentences()[explode(':', $problem, 2)[0]]);
    }

    /** @return array<string, array{0: string, 1: string}> the gate's own and a filing's */
    private static function sentences(): array
    {
        return [...ApprovalWords::SENTENCES, ...self::SENTENCES];
    }

    /** Why this version is not the one to use for a period that ends on this day. @return list<string> */
    public static function whyNotUsable(LegalFormDefinition|LegalTaxonomy $published, int $authorityId, string $periodEnd): array
    {
        $kind = $published instanceof LegalTaxonomy ? 'taxonomy' : 'form';

        return array_values(array_filter([
            (int) $published->authority_id !== $authorityId ? $kind.'_of_another_authority' : null,
            match (true) {
                $published->isApproved() => null,
                $published->status === LegalFormDefinition::RETIRED => $kind.'_retired',
                default => $kind.'_not_approved',
            },
            $published->isFor($periodEnd) ? null : $kind.'_not_for_this_period',
        ]));
    }
}
