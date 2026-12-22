<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Legal\ProblemSentences;

/** What a finding about a place is refused with, as the person who wrote it reads it. */
final class ResearchProblems
{
    private const SENTENCES = [
        'subject_not_known' => ['This is not one of the subjects places are compared on.', 'ليس هذا من الموضوعات التي تُقارَن بها الأماكن.'],
        'taxes_come_from_the_approved_rules' => ['Taxes and reliefs are read from the approved rules of the place. Add a rule there instead.', 'تُقرأ الضرائب والإعفاءات من القواعد المعتمدة للمكان. أضف قاعدة هناك.'],
        'place_not_found' => ['This place is not on file.', 'هذا المكان غير مسجَّل.'],
        'something_newer_is_on_file' => ['What is on file was read on a later day than this. Open it and check which one is right.', 'المسجَّل حالياً قُرئ في يوم أحدث من هذا. افتحه وتأكد أيّهما الصحيح.'],
        'say_what_was_found_in_both_languages' => ['Say what was found, in English and in Arabic.', 'اكتب ما وُجد بالعربية والإنجليزية.'],
        'say_the_day_it_was_read' => ['Give the day it was read. Fees and rules change, and an answer with no day looks current for ever.', 'اذكر اليوم الذي قُرئ فيه. فالرسوم والقواعد تتغيّر، والجواب بلا تاريخ يبدو حديثاً دائماً.'],
        'read_on_a_day_yet_to_come' => ['It cannot have been read on a day that has not come yet.', 'لا يمكن أن يكون قد قُرئ في يوم لم يأتِ بعد.'],
        'say_where_it_was_read' => ['Say where it was read, so that somebody else can look it up.', 'اذكر أين قُرئ، ليتمكن غيرك من الرجوع إليه.'],
        'source_not_found' => ['The source chosen is not on file.', 'المصدر المختار غير مسجَّل.'],
        'read_it_or_was_told_it' => ['Say whether you read it in the source yourself or were told it.', 'اذكر هل قرأته بنفسك في المصدر أم أُخبرت به.'],
        'give_an_amount_or_a_range_or_the_parts' => ['Give one amount, or a range, or the parts it is made of, and not two of these together.', 'اذكر مبلغاً واحداً، أو نطاقاً، أو الأجزاء التي يتكوّن منها، لا اثنين منها معاً.'],
        'an_amount_or_a_range_from_low_to_high' => ['The amount could not be read. A range needs two amounts, the lower one first.', 'تعذّرت قراءة المبلغ. والنطاق يحتاج إلى مبلغين، الأدنى أولاً.'],
        'an_amount_needs_its_currency' => ['Choose the currency the amount is in.', 'اختر عملة المبلغ.'],
        'each_part_has_a_name_and_an_amount' => ['Every part needs a name in both languages, an amount and a currency.', 'لكل جزء اسم باللغتين ومبلغ وعملة.'],
        'each_step_has_a_name' => ['Every step needs a name in both languages. Where it has an amount, that is a number with its currency.', 'لكل خطوة اسم باللغتين. وإن ذُكر لها مبلغ فهو رقم مع عملته.'],
        'a_length_is_in_whole_days' => ['Give a length in whole days, 1 or more.', 'اذكر المدة بأيام كاملة، يوم واحد فأكثر.'],
        'a_length_has_two_ends' => ['Give the shortest time it takes and the longest, in that order. Where it is one length, write it in both.', 'اذكر أقصر مدة ثم أطولها. وإن كانت مدة واحدة فاكتبها في الخانتين.'],
        'each_risk_is_in_both_languages' => ['Every risk is described in both languages.', 'يوصف كل خطر باللغتين.'],
        'each_risk_says_where_it_was_read' => ['Say where each risk was read, so that somebody else can look it up.', 'اذكر أين قُرئ كل خطر، ليتمكن غيرك من الرجوع إليه.'],
        'each_risk_has_a_subject_and_a_severity' => ['Choose what each risk is about and how bad it would be.', 'اختر موضوع كل خطر ومدى خطورته.'],
        'a_risk_takes_no_typed_amount' => ['An amount beside a risk comes from an approved rule. Choose the rule instead of writing a figure.', 'المبلغ المذكور مع الخطر يأتي من قاعدة معتمدة. اختر القاعدة بدلاً من كتابة رقم.'],
        'penalty_rule_not_in_force_there' => ['The rule chosen is not an approved penalty rule in force in this place today.', 'القاعدة المختارة ليست قاعدة غرامات معتمدة سارية في هذا المكان اليوم.'],
        'choose_the_answer' => ['Choose what the place allows.', 'اختر ما يسمح به المكان.'],
        'a_limit_needs_its_share' => ['Give the share the limit stops at, above 0 and no more than 100.', 'اذكر النسبة التي يقف عندها الحدّ، أكبر من 0 ولا تزيد على 100.'],
        'an_audit_limit_needs_its_size' => ['Give the turnover or the number of employees from which an audit is owed.', 'اذكر الإيراد أو عدد الموظفين الذي يجب عنده التدقيق.'],
        'say_which_activities' => ['Say which activities this was looked up for. It answers for those and no others.', 'اذكر الأنشطة التي بُحث لأجلها هذا. فهو يجيب عنها وحدها.'],
        'zone_not_known' => ['Choose the mainland or a free zone, or leave it empty.', 'اختر البرّ الرئيسي أو منطقة حرة، أو اتركه فارغاً.'],
        'each_requirement_is_in_both_languages' => ['Every requirement is written in both languages, with markets from the list or none.', 'يُكتب كل متطلَّب باللغتين، بأسواق من القائمة أو دون أسواق.'],
        'each_assumption_is_in_both_languages' => ['Every assumption is written in both languages.', 'يُكتب كل افتراض باللغتين.'],
    ];

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $codes): array
    {
        return ProblemSentences::explain(
            self::SENTENCES,
            ['Something in this could not be read.', 'تعذّرت قراءة شيء مما كُتب.'],
            $codes,
        );
    }
}
