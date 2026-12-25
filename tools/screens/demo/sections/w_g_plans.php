<?php

declare(strict_types=1);

/*
 * Several pieces of work under one plan, asked for in a sentence: one that led to something and was looked back at,
 * one whose decision waits, one under way with steps side by side, one that stands still, one that waits for a
 * yes, one with a question, one refused and one called off.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';

    $center->on(21, static fn () => $center->project($here, 'chief', 'collecting', 'من عليه مبالغ مستحقة وكيف نحصّلها؟', [
        'known' => ['playbook' => 'collecting'], 'title' => 'تحصيل المستحقات قبل نهاية الشهر', 'begins' => true, 'expected_outcome' => 'أن ينخفض المتأخر بمقدار الربع', 'look_on' => $center->day(3), 'due_on' => $center->day(14),
    ]));
    $center->on(17, static fn () => $center->lookAtTheSteps($here, 'collecting'));
    $center->on(14, static fn () => $center->lookAtTheSteps($here, 'collecting'));

    $center->on(10, static function () use ($center, $here): void {
        $center->onProject($here, 'owner', 'collecting', 'decide', ['yes' => true, 'note' => 'نبدأ بالثلاثة الأكبر.', 'next' => [
            ['title' => 'الاتصال بأكبر ثلاثة عملاء متأخرين', 'to' => 'u'.$center->people['manager']->id, 'due_on' => $center->day(5)], ['title' => 'Agree on instalments with the two hospitals', 'to' => 'u'.$center->people['chief']->id, 'due_on' => $center->day(-6)],
        ]]);
        $center->project($here, 'manager', 'cash', 'هل ستنقص السيولة في الأسابيع القادمة وماذا نفعل؟', ['known' => ['playbook' => 'pressure_on_cash'], 'title' => 'ضغط السيولة في نهاية العام', 'begins' => true, 'priority' => 'high']);
    });

    $center->on(7, static function () use ($center, $here): void {
        $center->lookAtTheSteps($here, 'cash');
        $center->project($here, 'manager', 'dear', 'Why was the last month so expensive?', ['known' => ['playbook' => 'dear_month'], 'title' => 'An expensive month', 'begins' => true]);
    });

    $center->on(3, static function () use ($center, $here): void {
        $center->lookAtTheSteps($here, 'cash');
        $center->lookAtTheSteps($here, 'dear', ['expenses' => ['refused', ['findings' => [['issue' => 'wrong_figure', 'severity' => 'critical', 'said' => 'One rent is counted twice, so the month looks dearer than it was.']]]]]);
        $center->onProject($here, 'chief', 'collecting', 'outcome', ['outcome' => 'partly', 'note' => 'سدّد اثنان من الثلاثة، والثالث طلب التقسيط.']);
        $center->project($here, 'manager', 'month', 'المراجعة المالية الشهرية', ['known' => ['playbook' => 'month_of_finance'], 'title' => 'المراجعة المالية للشهر الماضي', 'begins' => true, 'due_on' => $center->day(-2)]);
    });

    $center->on(1, static function () use ($center, $here): void {
        $center->project($here, 'chief', 'market', 'Should we begin to sell in Saudi Arabia?', ['known' => ['playbook' => 'enter_a_market', 'countries' => ['SA']], 'title' => 'Saudi Arabia, yes or no', 'due_on' => $center->day(-30)]);
        $center->project($here, 'chief', 'data', 'How good is what was read from Odoo?', ['known' => ['playbook' => 'quality_of_data'], 'title' => 'Quality of the data']);
        $center->onProject($here, 'owner', 'data', 'refuse', ['number' => 1, 'why' => 'It was looked at last month, and nothing changed since.']);
        $center->project($here, 'chief', 'brief', 'What does the end of the day look like?', ['known' => ['playbook' => 'end_of_the_day'], 'title' => 'The day in one page']);
        $center->onProject($here, 'chief', 'brief', 'cancel', ['why' => 'The assistant says it every evening already.']);
    });

    $center->on(0, static fn () => $center->project($here, 'chief', 'launch', 'نريد إطلاق منتج جديد للعناية بالجروح', ['title' => 'منتج جديد للعناية بالجروح']));
};
