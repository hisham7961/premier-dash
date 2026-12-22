<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

/**
 * What each problem with a study says to the person who wrote it.
 *
 * The codes are what a program switches on; these are what a form shows beside the field. Written
 * once here so that the web page and the phone cannot explain one refusal in two ways.
 */
final class StudyProblems
{
    private const SENTENCES = [
        'missing:title' => ['Give the study a name.', 'أعطِ الدراسة اسماً.'],
        'missing:title_ar' => ['Give the study a name in Arabic.', 'أعطِ الدراسة اسماً بالعربية.'],
        'malformed:reporting_currency' => ['Choose the currency to compare in.', 'اختر عملة المقارنة.'],
        'malformed:jurisdiction_ids' => ['Choose the places to compare.', 'اختر الأماكن التي تُقارَن.'],
        'fewer_than_two_jurisdictions' => ['Choose at least two places. One place on its own is not a comparison.', 'اختر مكانين على الأقل. فالمكان الواحد ليس مقارنة.'],
        'jurisdiction_not_found' => ['One of the places chosen is not on file.', 'أحد الأماكن المختارة غير مسجَّل.'],
        'legal_entity_not_found' => ['The company chosen could not be found among those you can open.', 'لم يُعثر على الشركة المختارة ضمن ما يمكنك فتحه.'],
        'profile.missing:activities' => ['Say what the company would do. Every answer about permission turns on it.', 'اذكر ما ستفعله الشركة. فكل جواب عن السماح يتوقف عليه.'],
        'profile.missing:owner_nationalities' => ['Say which nationalities the owners hold. Ownership limits turn on it.', 'اذكر جنسيات المُلّاك. فحدود الملكية تتوقف عليها.'],
        'profile.malformed:activities' => ['One of the activities could not be read.', 'تعذّرت قراءة أحد الأنشطة.'],
        'profile.malformed:owner_nationalities' => ['One of the nationalities could not be read.', 'تعذّرت قراءة إحدى الجنسيات.'],
        'profile.malformed:target_markets' => ['One of the markets could not be read.', 'تعذّرت قراءة أحد الأسواق.'],
        'profile.malformed:intended_ownership_percent' => ['The share to be owned must be above 0 and no more than 100.', 'يجب أن تكون نسبة الملكية أكبر من 0 وألا تزيد على 100.'],
        'profile.malformed:headcount' => ['The number of employees must be a whole number.', 'يجب أن يكون عدد الموظفين عدداً صحيحاً.'],
        'profile.malformed:turnover_band' => ['Give the expected turnover as two amounts, a low one and a high one.', 'اذكر الإيراد المتوقع بمبلغين: أدنى وأعلى.'],
        'profile.turnover_band_runs_low_to_high' => ['The lower turnover must not be more than the higher one.', 'يجب ألا يزيد الإيراد الأدنى على الأعلى.'],
        'definition_version_no_longer_replayable' => ['This study was written for an earlier set of questions and has to be written again.', 'كُتبت هذه الدراسة لمجموعة أسئلة سابقة، ويلزم كتابتها من جديد.'],
        'jurisdiction_is_gone' => ['One of the places this study compares is no longer on file.', 'أحد الأماكن التي تقارنها هذه الدراسة لم يعد مسجَّلاً.'],
        'fewer_than_two_jurisdictions_remain' => ['Fewer than two of the places are still on file, so there is nothing to compare.', 'لم يبقَ مسجَّلاً إلا أقل من مكانين، فلا شيء يُقارَن.'],
        'study_to_revise_not_found' => ['The study being changed could not be found.', 'لم يُعثر على الدراسة المراد تعديلها.'],
        'a_later_version_exists' => ['This study was already changed. Open the latest version and change that one.', 'عُدِّلت هذه الدراسة من قبل. افتح أحدث نسخة وعدّلها.'],
        'only_its_author_may_revise_it' => ['A study about a company not yet formed is changed by the person who wrote it. Save your own as a new study.', 'الدراسة عن شركة لم تُؤسَّس بعد يعدّلها من كتبها. احفظ دراستك كدراسة جديدة.'],
        'a_revision_keeps_its_subject' => ['A new version is about the same company as the one before it. Save a study about another company on its own.', 'النسخة الجديدة عن الشركة نفسها. ولدراسة شركة أخرى احفظ دراسة مستقلة.'],
    ];

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $codes): array
    {
        return array_map(static function (string $code): array {
            // A code may carry the id it is about after a colon; the sentence does not.
            $said = self::SENTENCES[$code]
                ?? self::SENTENCES[preg_replace('/:\d+$/', '', $code)]
                ?? ['Something in this study could not be read.', 'تعذّرت قراءة شيء في هذه الدراسة.'];

            return ['code' => $code, 'en' => $said[0], 'ar' => $said[1]];
        }, $codes);
    }
}
