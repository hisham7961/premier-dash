<?php

declare(strict_types=1);

/*
 * The office of the group over the company that trades and the second one: the executives with those who work for
 * them, enough for three floors. Then the small office that was opened yesterday, and the one of a company that is
 * planned and has no books.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);

    /** Whoever leads a department stands under the general manager, and the others under whoever leads. */
    $team = static function (string $office, array $departments) use ($center): void {
        foreach ($departments as $department => $roles) {
            foreach ($roles as $at => $role) {
                $center->employ($office, is_array($role) ? $role[0] : $role, (is_array($role) ? $role[1] : []) + ['place' => array_filter([
                    'department_id' => $center->department($office, $department), 'responsible_user_id' => $center->people['chief']->id,
                    'manager_user_id' => $at === 0 ? $center->people['chief']->id : null, 'manager_deployment_id' => $at === 0 ? null : $center->kept[$office.'.'.(is_array($roles[0]) ? $roles[0][0] : $roles[0])],
                    'reviewer_user_id' => $at === 0 ? $center->people['owner']->id : $center->people['chief']->id,
                    // What comes by itself is asked of whoever leads. The others wait until they are asked.
                ])] + ($at === 0 ? [] : ['terms' => ['schedules' => []]]));
            }
        }
    };
    $called = static fn (string $en, string $ar): array => ['name_en' => $en, 'name_ar' => $ar];

    $center->on(14, static function () use ($center, $team, $called): void {
        $center->open('group', ['trading', 'emirates'], 'Cedarline Group', 'مجموعة خط الأرز');
        $center->say('chief', 'POST', 'group', 'departments', ['keys' => ['direction', 'finance', 'strategy', 'operations', 'commerce', 'marketing', 'products', 'data', 'audit']]);
        $center->colleague('group', 'chief', 'manager', 'Group General Manager', 'المدير العام للمجموعة', 'direction');
        $team('group', [
            'direction' => [['chief_of_staff', $called('Idris', 'إدريس')]],
            'finance' => [['cfo', $called('Maysoon', 'ميسون')], ['financial_analyst', $called('Rayyan', 'ريان')], ['reporting_accountant', $called('Bilal', 'بلال')], ['profitability_analyst', $called('Dana', 'دانة')], ['cash_flow_analyst', $called('Hala', 'هالة')]],
            'strategy' => [['investment_analyst', $called('Majed', 'ماجد')], ['strategic_planner', $called('Adel', 'عادل')], ['opportunity_scout', $called('Jana', 'جنى')]],
            'operations' => [['coo', $called('Anas', 'أنس')], ['operations_analyst', $called('Maha', 'مها')], ['demand_analyst', $called('Judi', 'جودي')]],
            'commerce' => [['cco', $called('Farah', 'فرح')], ['sales_analyst', $called('Malik', 'مالك')], ['retention_analyst', $called('Salwa', 'سلوى')]],
            'marketing' => [['cmo', $called('Zain', 'زين')], ['social_media_observer', $called('Raneem', 'رنيم')], ['brand_analyst', $called('Wael', 'وائل')], ['reputation_monitor', $called('Nawal', 'نوال')], ['website_observer', $called('Firas', 'فراس')], ['content_advisor', $called('Areej', 'أريج')]],
            'products' => [['cpo', $called('Tamer', 'تامر')], ['product_analyst', $called('Tala', 'تالا')], ['purchase_planner', $called('Hind', 'هند')]],
            'data' => [['cdo', $called('Yazan', 'يزن')], ['odoo_monitor', $called('Shahd', 'شهد')]],
            'audit' => [['chief_auditor', $called('Ghassan', 'غسان')], ['report_reviewer', $called('Amal', 'أمل')], ['risk_reviewer', $called('Nizar', 'نزار')]],
        ]);
    });

    $center->on(3, static fn () => $center->give('group', 'chief', 'beside', 'cfo', 'الشركتان جنباً إلى جنب', 'لاجتماع المساهمين', 'جدول بالأرقام نفسها لكل شركة دون جمعها', ['input' => ['method' => 'group_side_by_side']]));

    $center->on(3, static function () use ($center, $team, $called): void {
        $center->open('planned', ['planned']);
        $center->say('chief', 'POST', 'planned', 'departments', ['keys' => ['strategy', 'law']]);
        $center->colleague('planned', 'chief', 'manager', 'Who prepares the company', 'المسؤول عن تأسيس الشركة', 'strategy');
        $team('planned', ['strategy' => [['strategic_planner', $called('Bana', 'بانة')], ['market_researcher', $called('Kinan', 'كنان')]]]);
        // A company without books: whoever asks for figures is told that there are none.
        $center->give('planned', 'chief', 'nobooks', 'strategic_planner', 'What would a tenth more in price bring?', 'For the first plan of the company', 'What it does to the margin', ['input' => ['method' => 'what_would_happen', 'skill' => ['assumptions' => [['lever' => 'selling_price', 'change_percent' => '10']]]]]);
    });

    $center->on(1, static function () use ($center, $called): void {
        $center->open('small', ['emirates']);
        $center->say('chief', 'POST', 'small', 'departments', ['keys' => ['finance', 'commerce']]);
        $place = static fn (string $department): array => ['place' => ['department_id' => $center->department('small', $department), 'responsible_user_id' => $center->people['chief']->id, 'manager_user_id' => $center->people['chief']->id, 'reviewer_user_id' => $center->people['owner']->id]];
        $center->employ('small', 'financial_analyst', $called('Zeina', 'زينة') + $place('finance'));
        $center->employ('small', 'sales_analyst', $called('Karam', 'كرم') + $place('commerce'));
        $center->employ('small', 'customer_analyst', $called('Dima', 'ديما') + $place('commerce'), 'draft');
    });
};
