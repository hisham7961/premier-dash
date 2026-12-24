<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\ProblemSentences;

/**
 * What each refusal about a scenario says to the person who was refused.
 *
 * A problem with an input already carries its own sentence, naming the input. These are the rest.
 */
final class ScenarioProblems
{
    private const SENTENCES = [
        'missing:name' => ['Give the scenario a name.', 'أعطِ السيناريو اسماً.'],
        'legal_entity_not_found' => ['The company chosen could not be found among those you can open.', 'لم يُعثر على الشركة المختارة ضمن ما يمكنك فتحه.'],
        'name_is_taken_by_a_finance_scenario' => ['You already have a scenario of this name under What if. Choose another name.', 'لديك سيناريو بهذا الاسم في «ماذا لو». اختر اسماً آخر.'],
        'name_is_taken' => ['You already have a scenario of this name. Choose another name, or open that one and change it.', 'لديك سيناريو بهذا الاسم. اختر اسماً آخر، أو افتح ذلك السيناريو وغيّره.'],
        'supposes_nothing' => ['Say what would change: the price, the discount, the volume or a cost.', 'اذكر ما الذي يتغيّر: السعر أو الخصم أو حجم المبيعات أو إحدى التكاليف.'],
        'a_price_change_says_nothing_about_volume' => ['A change in price needs a sales volume beside it. If people would buy exactly as much, add the volume with a change of 0.', 'يحتاج تغيّر السعر إلى حجم مبيعات بجانبه. فإن كان الشراء سيبقى كما هو فأضف الحجم بتغيّر مقداره 0.'],

        'not_approved' => ['Nobody has agreed to this plan yet.', 'لم يوافق أحد على هذه الخطة بعد.'],
        'expired' => ['The approval has run out. Ask for it again.', 'انتهت مدة الموافقة. اطلبها من جديد.'],
        'already_consumed' => ['This approval has already been used.', 'استُخدمت هذه الموافقة من قبل.'],
        'approver_may_not_any_more' => ['Whoever approved this may not approve it any more. Ask for the approval again.', 'من منح هذه الموافقة لم يعد مخوّلاً بمنحها. اطلب الموافقة من جديد.'],
        'unknown:approval' => ['The approval could not be found.', 'لم يُعثر على الموافقة.'],
        'digest_mismatch' => ['The question has changed since this was approved, so the approval no longer covers it. Ask again.', 'تغيّر السؤال منذ الموافقة، فلم تعد تشمله. اطلبها من جديد.'],
    ];

    /**
     * @param  list<string>  $codes
     * @param  list<array{code: string, en: string, ar: string}>  $said  problems that came with their own sentence
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $codes, array $said = []): array
    {
        $said = array_values(array_filter($said, static fn (array $one): bool => in_array($one['code'], $codes, true)));

        return [
            ...$said,
            ...ProblemSentences::explain(
                self::SENTENCES,
                ['This scenario could not be saved as it was written.', 'تعذّر حفظ هذا السيناريو بالصورة المكتوبة.'],
                array_values(array_diff($codes, array_column($said, 'code'))),
            ),
        ];
    }
}
