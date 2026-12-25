<?php

declare(strict_types=1);

/*
 * What employees may do and who says so: a policy, a permission for a time, work that waited for a yes and work
 * that still does, a stop that is over and one of a single department that holds today.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';

    $center->on(21, static function () use ($center, $here): void {
        $center->say('chief', 'POST', $here, 'governance/policies', ['act' => 'research_public', 'rule' => 'approve', 'because' => 'Until we know what research costs, somebody looks at each question first.']);
        $center->say('owner', 'PUT', $here, 'quality/rules', ['rules' => ['sample' => ['routine' => 20], 'books_days' => 2], 'why' => 'The first month one result in five is looked at.', 'seen' => (int) $center->say('owner', 'GET', $here, 'quality/rules')['number']]);
        $center->say('chief', 'POST', $here, 'governance/policies', ['act' => 'make_report', 'rule' => 'approve', 'because' => 'A file can leave the house. Somebody looks at it before it is made.']);
        $center->say('chief', 'POST', $here, 'governance/policies', ['act' => 'draft_document', 'rule' => 'forbid', 'data' => 'restricted', 'because' => 'Nothing about salaries is written by an employee.']);
    });

    // Everything stood still for an hour, and went on.
    $center->on(14, static function () use ($center, $here): void {
        $warned = array_column($center->say('chief', 'GET', $here, 'emergency/foreseen?scope=office&kind=stop')['warnings'], 'key');
        $hold = (int) $center->say('chief', 'POST', $here, 'emergency', ['scope' => 'office', 'kind' => 'stop', 'why' => 'The prices in the books were wrong this morning.', 'confirmed' => $warned])['id'];
        $center->say('owner', 'POST', $here, "emergency/{$hold}/lift", ['why' => 'The prices were put right and read again.']);
        $grant = $center->say('chief', 'POST', $here, 'governance/employees/'.$center->kept['trading.receivables_analyst'].'/grants', [
            'permissions' => ['finance.view_payables'], 'purpose' => 'A file of what customers owe for the auditor', 'because' => 'The auditor asked for it by the end of the month.', 'days' => 30,
        ]);
        $asked = $center->say('owner', 'GET', $here, 'approvals/'.$grant['approval_id']);
        $center->say('owner', 'POST', $here, "approvals/{$asked['id']}/approve", ['digest' => $asked['digest'], 'note' => 'For the auditor alone.']);
    });

    $center->on(1, static function () use ($center, $here): void {
        $center->say('chief', 'POST', $here, 'governance/employees/'.$center->kept['trading.inventory_monitor'].'/grants', [
            'permissions' => ['inventory.view_valuation'], 'purpose' => 'A list of the shortages for the buyer', 'because' => 'The buyer has no account here.', 'days' => 14,
        ]);
    });

    $center->on(0, static function () use ($center, $here): void {
        $center->say('chief', 'POST', $here, 'emergency', ['scope' => 'department', 'target' => $center->department($here, 'products'), 'why' => 'The list of products is being cleaned up today.']);
        $center->give($here, 'chief', 'held', 'product_analyst', 'أفضل عشرة منتجات هذا الشهر', 'لصفحة العروض', 'جدول بالمنتجات ومبيعاتها', ['input' => ['method' => 'product_review']]);
        // The rule about files holds this one until somebody says yes, and no budget covers what the other would cost.
        $center->give($here, 'chief', 'file', 'sales_analyst', 'مبيعات الشهر الماضي كملف', 'لاجتماع المحاسبين غداً', 'ملف واحد يمكن فتحه في الاجتماع', ['input' => ['method' => 'report_as_a_file', 'skill' => ['report' => 'sales_by_product', 'from' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'to' => now()->subMonthNoOverflow()->endOfMonth()->toDateString()]]]);
        $center->give($here, 'chief', 'asks_first', 'market_researcher', 'What is written about wound care in the Emirates?', 'To see whether the market is worth a visit', 'What was found, each with its source and day', ['input' => ['method' => 'public_look', 'question' => 'What is written about wound care in the Emirates?', 'skill' => ['kind' => 'market', 'words' => ['wound care', 'Emirates']]]]);
    });
};
