<?php

declare(strict_types=1);

/*
 * Who works in the office of the company that trades: twenty-four employees and what became of each. Most began on
 * the first day. Later one was changed, one promoted, one moved, one put to rest and one retired, and there is
 * somebody in every state on the way to work.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';

    /** Whom somebody stands under, who looks at the work, and which person answers for them. */
    $place = static fn (string $department, ?string $above, ?string $looks = null, string $answers = 'chief'): array => ['place' => array_filter([
        'department_id' => $center->department($here, $department), 'responsible_user_id' => $center->people[$answers]->id,
        'manager_deployment_id' => $above === null ? null : $center->kept["{$here}.{$above}"], 'manager_user_id' => $above === null ? $center->people[$answers]->id : null,
        'reviewer_deployment_id' => $looks === null ? null : $center->kept["{$here}.{$looks}"], 'reviewer_user_id' => $looks === null ? $center->people[$answers === 'chief' ? 'owner' : 'chief']->id : null,
    ])];

    // What comes by itself is asked of those who lead, of the cash and of the shelves. The others wait until they are asked.
    $whenAsked = ['terms' => ['schedules' => []]];

    $center->on(24, static function () use ($center, $here, $place, $whenAsked): void {
        $center->employ($here, 'chief_of_staff', $place('direction', null) + ['terms' => ['limits' => ['at_once' => 3], 'may_begin' => ['open_task', 'notify', 'plan_work', 'open_meeting']]]);
        $center->employ($here, 'personal_assistant', $place('direction', 'chief_of_staff') + ['for_user_id' => $center->people['chief']->id]);
        $center->employ($here, 'cfo', $place('finance', null, null, 'manager') + ['terms' => ['limits' => ['at_once' => 2]]]);
        $center->employ($here, 'coo', $place('operations', null));
        $center->employ($here, 'cco', $place('commerce', null));
        $center->employ($here, 'financial_reviewer', $place('audit', null));
        $center->employ($here, 'ai_reviewer', $place('audit', null));

        foreach (['financial_analyst', 'cash_flow_analyst', 'receivables_analyst', 'expense_controller'] as $role) {
            $center->employ($here, $role, $place('finance', 'cfo', 'financial_reviewer', 'manager') + ($role === 'cash_flow_analyst' ? [] : $whenAsked));
        }

        foreach (['inventory_monitor' => 'operations', 'supply_monitor' => 'operations'] as $role => $where) {
            $center->employ($here, $role, $place($where, 'coo', 'ai_reviewer') + ($role === 'inventory_monitor' ? [] : $whenAsked));
        }

        foreach (['sales_analyst', 'customer_analyst'] as $role) {
            $center->employ($here, $role, $place('commerce', 'cco', 'ai_reviewer') + $whenAsked);
        }

        $center->employ($here, 'market_researcher', $place('strategy', null, 'ai_reviewer') + $whenAsked);
        $center->employ($here, 'data_quality_monitor', $place('data', null, 'ai_reviewer') + $whenAsked);
        $center->employ($here, 'product_analyst', $place('products', null, 'ai_reviewer') + $whenAsked);
        // From here on whoever works on the law is approved by the counsel, and by nobody else.
        $center->say('owner', 'POST', $here, 'studio/approvers', ['field' => 'law', 'user_id' => $center->people['counsel']->id, 'because' => 'Whoever works on the law of the company is approved by its counsel.']);
        $center->employ($here, 'legal_analyst', $place('law', null, null, 'counsel') + $whenAsked, by: 'counsel');
    });

    // Later in the first week: somebody who is known in every office, and one who will not stay.
    $center->on(21, static function () use ($center, $here, $place, $whenAsked): void {
        foreach (['cfo', 'coo', 'cco'] as $leads) {
            $center->say('owner', 'POST', $here, 'deployments/'.$center->kept['trading.'.$leads].'/promotion', ['lock_version' => $center->lock($here, $center->kept['trading.'.$leads]), 'leads' => true, 'reason' => 'What is asked of the department goes through one place.']);
        }

        $center->employ($here, 'competitor_analyst', $place('strategy', null, 'ai_reviewer') + $whenAsked);
        $center->employ($here, 'ai_cost_monitor', $place('data', null, 'ai_reviewer') + ['kind' => 'shared']);
    });

    // One learns to do two things at once, one is promoted.
    $center->on(14, static function () use ($center, $here): void {
        $cash = $center->kept['trading.cash_flow_analyst'];
        $center->say('chief', 'POST', $here, "deployments/{$cash}/versions", ['lock_version' => $center->lock($here, $cash), 'terms' => ['limits' => ['at_once' => 2]]]);
        $center->bring($here, $cash);
        $sales = $center->kept['trading.sales_analyst'];
        $center->say('owner', 'POST', $here, "deployments/{$sales}/promotion", [
            'lock_version' => $center->lock($here, $sales), 'title_en' => 'Senior Sales Analyst', 'title_ar' => 'كبير محللي المبيعات', 'reason' => 'Six reviews in a row without a correction.',
        ]);
    });

    // One moves to the cold chain, and one leaves with its work handed over to whoever goes on with it.
    $center->on(10, static function () use ($center, $here): void {
        $supply = $center->kept['trading.supply_monitor'];
        $center->say('chief', 'PUT', $here, "deployments/{$supply}/place", [
            'lock_version' => $center->lock($here, $supply), 'department_id' => $center->department($here, 'Cold chain'), 'reason' => 'Late deliveries are felt in the cold chain first.',
        ]);
        [$leaves, $goesOn] = [$center->kept['trading.competitor_analyst'], $center->kept['trading.market_researcher']];
        $center->say('chief', 'POST', $here, "deployments/{$leaves}/hand-over", ['to' => 'd'.$goesOn, 'done' => 'Two of the four competitors were looked at.', 'open' => 'The two that sell online only.']);
        $center->move($here, $leaves, 'retired', 'The market researcher does this work as well.', ['successor_deployment_id' => $goesOn]);
    });

    // One rests, one works for as much as it passed, and the next ones are on their way.
    $center->on(7, static function () use ($center, $here, $place): void {
        $center->move($here, $center->kept['trading.expense_controller'], 'suspended', 'It counted two rents of one month. It rests until its sources are looked at.', by: 'chief');
        // It may not make a file, so it does not pass what asks for one, and begins with what it passed.
        $center->employ($here, 'demand_analyst', $place('operations', 'coo', 'ai_reviewer') + ['terms' => ['permissions' => ['dashboard.view', 'dashboard.view_forecasts', 'sales.view', 'products.view', 'reports.view', 'strategy.view_finance']]]);
        $center->employ($here, 'subscription_analyst', array_replace_recursive($place('commerce', 'cco', 'ai_reviewer'), ['place' => ['from_on' => $center->day(-5)]]), 'approved');
        $center->employ($here, 'pricing_analyst', $place('products', null, 'ai_reviewer'), 'in_review');
        $center->employ($here, 'contract_reviewer', $place('law', null, null, 'counsel'), 'in_review');
        $center->employ($here, 'supplier_monitor', $place('products', null, 'ai_reviewer'), 'testing');
    });

    $center->on(0, static function () use ($center, $here, $place): void {
        $center->employ($here, 'brand_analyst', $place('strategy', null, 'ai_reviewer'), 'draft');
        // Somebody at work whose next version is still being written.
        $customers = $center->kept['trading.customer_analyst'];
        $center->say('chief', 'POST', $here, "deployments/{$customers}/versions", ['lock_version' => $center->lock($here, $customers), 'terms' => ['tone' => 'brief', 'language' => 'ar', 'instructions' => 'Begin with the customers who bought less than the month before.']]);
        $center->say('chief', 'POST', $here, 'studio/templates', ['deployment_id' => $center->kept['trading.receivables_analyst'], 'title_en' => 'Receivables analyst of a trading company', 'title_ar' => 'محلل ذمم لشركة تجارية']);
    });
};
