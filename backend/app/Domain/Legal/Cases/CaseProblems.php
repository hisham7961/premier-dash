<?php

declare(strict_types=1);

namespace App\Domain\Legal\Cases;

use App\Domain\Legal\ProblemSentences;

/**
 * What each refusal a case file gives says to the person who was refused.
 */
final class CaseProblems
{
    private const SENTENCES = [
        'missing:title' => ['Give the case a title.', 'أعطِ القضية عنواناً.'],
        'missing:title_ar' => ['Give the case a title in Arabic.', 'أعطِ القضية عنواناً بالعربية.'],
        'missing:description' => ['Say what the case is about.', 'اذكر موضوع القضية.'],
        'missing:description_ar' => ['Say it in Arabic as well.', 'اذكره بالعربية أيضاً.'],
        'unknown:type' => ['Choose what kind of case this is.', 'اختر نوع القضية.'],
        'unknown:forum' => ['Choose where it is being heard.', 'اختر الجهة التي تنظرها.'],
        'unknown:posture' => ['Choose which side the company is on.', 'اختر موقف الشركة فيها.'],
        'unknown:link' => ['Choose how the risk relates to this case.', 'اختر صلة المخاطرة بهذه القضية.'],
        'a_forum_is_named' => ['Name the authority or the court hearing it.', 'اذكر اسم الجهة أو المحكمة التي تنظرها.'],
        'a_contest_names_what_it_contests' => ['Say which decision or which risk this contests.', 'اذكر القرار أو المخاطرة محل الاعتراض.'],
        'dates_are_ordered' => ['The {of} cannot come before the day the case was filed.', 'لا يسبق {of} يوم رفع القضية.'],
        'a_decision_is_recorded_by_the_stage' => ['Record the decision by moving the case to its decided stage.', 'سجّل القرار بنقل القضية إلى مرحلة صدور القرار.'],

        'contested_case_not_found' => ['The case it contests could not be found.', 'لم يُعثر على القضية المعترض عليها.'],
        'contested_risk_not_found' => ['The risk it contests could not be found.', 'لم يُعثر على المخاطرة المعترض عليها.'],
        'risk_not_found' => ['That risk could not be found.', 'لم يُعثر على هذه المخاطرة.'],
        'a_case_does_not_contest_itself' => ['A case cannot contest itself.', 'لا تعترض القضية على نفسها.'],
        'a_contest_chain_does_not_loop' => ['That case already leads back to this one.', 'تلك القضية تعود في سلسلتها إلى هذه القضية.'],

        'only_a_draft_is_revisable' => ['This case has been lodged, so what was lodged is kept as it was. Record what happened next as a stage.', 'قُدِّمت هذه القضية، فيبقى ما قُدِّم كما هو. سجّل ما جرى بعده مرحلةً جديدة.'],
        'cannot_move' => ['A case of this kind does not go there from where it is now.', 'لا تنتقل قضية من هذا النوع إلى هذه المرحلة من مرحلتها الحالية.'],
        'missing:hearing_on' => ['Give the date of the hearing.', 'اذكر تاريخ الجلسة.'],
        'missing:filed_on' => ['Give the date it was filed.', 'اذكر تاريخ رفعها.'],
        'missing:decision_on' => ['Give the date of the decision.', 'اذكر تاريخ القرار.'],
        'missing:decision_summary' => ['Say what was decided.', 'اذكر ما تقرّر.'],
        'missing:decision_summary_ar' => ['Say what was decided in Arabic as well.', 'اذكر ما تقرّر بالعربية أيضاً.'],
        'a_proposal_records_no_decision' => ['A model proposed this case. A person has to record what was decided.', 'اقترح نموذجٌ هذه القضية، ويسجّل القرارَ شخص.'],
    ];

    private const DATES = [
        'hearing_on' => ['hearing', 'تاريخ الجلسة'],
        'decision_on' => ['decision', 'تاريخ القرار'],
        'action_deadline' => ['deadline', 'الموعد النهائي'],
    ];

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $codes): array
    {
        return ProblemSentences::explain(
            self::SENTENCES,
            ['This could not be recorded as it was given.', 'تعذّر تسجيل هذا بالصورة المذكورة.'],
            $codes,
            self::DATES,
        );
    }
}
