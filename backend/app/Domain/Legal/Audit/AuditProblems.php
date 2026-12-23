<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Legal\ProblemSentences;

/**
 * What each refusal of the audit says to the person who was refused.
 */
final class AuditProblems
{
    private const SENTENCES = [
        'no_longer_there' => [
            'The latest run no longer found this, so there is nothing left to act on.',
            'لم يعد آخر تشغيل يجد هذه النتيجة، فلا شيء بقي ليُتخذ بشأنها.',
        ],
        'note_is_blank' => ['Say what should be done.', 'اكتب ما ينبغي فعله.'],
        'title_is_blank' => ['Say what should be done.', 'اكتب ما ينبغي فعله.'],
        'explanation_is_blank' => ['Say why it is right as it is.', 'اكتب لماذا هو صحيح كما هو.'],
        'the_assignee_may_not_open_this_finding' => [
            'That person cannot open this finding. Choose somebody from the list, or nobody yet.',
            'لا يستطيع هذا الشخص فتح هذه النتيجة. اختر شخصاً من القائمة، أو اتركها بلا أحد الآن.',
        ],
        'not_a_date:target_on' => ['That is not a date.', 'هذا ليس تاريخاً صحيحاً.'],

        'nothing_is_held_for_this_company' => [
            'No record of this company is held, so there is no first day to start from. Choose one.',
            'لا سجلات محفوظة لهذه الشركة، فلا يُعرف يوم أول يبدأ منه الفحص. اختر يوماً.',
        ],
        'starts_after_today' => ['The first day has not come yet. Choose an earlier one.', 'لم يحن اليوم الأول بعد. اختر يوماً أسبق.'],
        'too_far_back' => ['Choose a day in the last {of} years.', 'اختر يوماً ضمن آخر {of} سنة.'],
        'one_is_already_running' => [
            'Somebody is already looking back over this company. Wait for it, or stop it first.',
            'هناك فحص للسنوات السابقة يجري الآن في هذه الشركة. انتظره أو أوقفه أولاً.',
        ],
        'the_run_has_ended' => ['It had already ended.', 'كان قد انتهى من قبل.'],
        'period_is_longer_than_months' => [
            'That is too long for one question. Choose {of} months at most, or look back over the years.',
            'هذه فترة أطول من أن يُجاب عنها دفعة واحدة. اختر {of} شهراً على الأكثر، أو افحص السنوات السابقة.',
        ],

        'not_every_company_is_open' => [
            'This reads the books of every company of this legal entity, and you do not hold all of them.',
            'يقرأ هذا دفاتر كل شركات هذا الكيان القانوني، وليست كلها ضمن صلاحيتك.',
        ],
        'unknown_frequency' => ['Choose months, quarters or years.', 'اختر أشهراً أو أرباعاً أو سنوات.'],
        'the_same_is_under_way' => [
            'The same is being looked through already. Wait until it is done.',
            'يجري الآن الفحص نفسه. انتظر حتى ينتهي.',
        ],
        'window_ends_before_it_starts' => ['The last day comes before the first.', 'اليوم الأخير يسبق اليوم الأول.'],
        'too_many_periods' => [
            'That makes {of} periods, and one comparison holds '.HistoricalAudit::MAX_PERIODS.' at most. Start later, or choose longer periods.',
            'عدد الفترات هنا {of}، وأقصى ما تحمله المقارنة الواحدة '.HistoricalAudit::MAX_PERIODS.'. ابدأ من يوم لاحق أو اختر فترات أطول.',
        ],
    ];

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $codes): array
    {
        return ProblemSentences::explain(
            self::SENTENCES,
            ['This could not be done as it was asked.', 'تعذّر إجراء هذا بالصورة المطلوبة.'],
            $codes,
        );
    }
}
