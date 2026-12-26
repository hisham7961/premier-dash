<?php

declare(strict_types=1);

/*
 * What the work costs. The office may pay for words of a model from the first day. Finance has little of it left,
 * the products have used up theirs, and somebody asks for more. One answer came without saying what it cost.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';
    // It puts nothing into figures, so whatever stands in the record it holds.
    $center->modelSays('', 'تعرض النتيجة ما في الدفاتر كما هو، وتذكر ما لم يُعرف وسببه. ويستحق ما تغيّر أكثر من غيره نظرة قبل اتخاذ قرار.');
    $budget = static fn (string $scope, ?int $target, string $money, string $because, string $near = 'go_on'): array => ['scope' => $scope] + ($target === null ? [] : ['target' => $target]) + [
        'currency' => 'USD', 'month_money' => $money, 'paid_sources' => ['capture'], 'limits' => [], 'when_near' => $near, 'because' => $because,
    ];
    $words = static fn (string $method): array => ['input' => ['method' => $method, 'period' => ['from' => $center->day(54), 'to' => $center->day(25)]], 'expects' => ['words' => true, 'language' => 'ar']];

    $center->on(24, static function () use ($center, $here, $budget): void {
        $center->say('owner', 'POST', $here, 'costs/budgets/now', $budget('office', null, '12.5', 'Words for the results of the first month.', 'urgent_only') + ['run_money' => '0.5']);
        $center->say('owner', 'POST', $here, 'costs/budgets/now', $budget('department', $center->department($here, 'finance'), '0.055', 'Finance needs few words.'));
        $center->say('owner', 'POST', $here, 'costs/budgets/now', $budget('department', $center->department($here, 'products'), '0.025', 'To try it once.'));
    });

    $center->on(3, static function () use ($center, $here, $words): void {
        $center->give($here, 'manager', 'worded', 'financial_analyst', 'ملخص مالي لاجتماع الشركاء', 'ليُقرأ في دقيقتين', 'فقرة واحدة فوق الأرقام', $words('finance_picture'));
        // An invoice came late, so the same question about the same month has two answers. A third look settles which counts.
        $center->anInvoiceCameLate($center->day(54), $center->day(25));
        $center->itsPriceIsTold = false;
        $center->give($here, 'chief', 'worded_products', 'product_analyst', 'المنتجات الراكدة بكلمات قليلة', 'لنشرة الأسبوع', 'فقرة واحدة فوق الجدول', $words('product_review'));
        $center->itsPriceIsTold = true;
        $center->give($here, 'chief', 'unpriced', 'sales_analyst', 'مبيعات الشهر بكلمات قليلة', 'لمن لا يقرأ الجداول', 'فقرة واحدة فوق الجدول', $words('sales_review'));
    });

    // It takes the salaries behind the figures, which no employee is given: this one stands still.
    $center->on(1, static fn () => $center->give($here, 'manager', 'not_allowed', 'cfo', 'قائمة الأرباح والخسائر للشهر الماضي', 'لاجتماع القسم', 'القائمة كاملة', ['input' => ['method' => 'financial_statement', 'period' => ['from' => $center->day(54), 'to' => $center->day(25)], 'skill' => ['report' => 'profit_and_loss']]]));

    $center->on(1, static function () use ($center, $here, $budget): void {
        $center->say('chief', 'POST', $here, 'costs/budgets', $budget('department', $center->department($here, 'strategy'), '4', 'The market of the Emirates is to be read before the end of the month.'));
    });

    $center->on(0, static fn () => $center->give($here, 'manager', 'too_dear', 'cash_flow_analyst', 'السيولة بكلمات قليلة', 'لرسالة إلى البنك', 'فقرة واحدة فوق الأرقام', $words('cash_outlook')));
};
