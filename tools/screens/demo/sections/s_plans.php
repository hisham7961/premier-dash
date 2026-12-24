<?php

declare(strict_types=1);

/*
 * Plans at each step: one in force since autumn with goals that are ahead, behind and not counted yet, its
 * second version waiting for a yes, one that is being written by somebody who may not approve, one that was
 * refused and one that ended. Beside them the analyses they rest on. Figures of goals are the books' own.
 */

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $second = $world->second();
    $its = static fn (): array => [
        'name' => 'Grow at home, begin in Oman', 'language' => 'en', 'summary' => 'Two years ago everything was sold to pharmacies. This plan brings the shop and one country beside them.', 'starts_on' => $center->day(71), 'ends_on' => $center->day(-290), 'owner_id' => $owner->id,
        'countries' => ['KW', 'OM'], 'offer_keys' => ['offer:'.$center->kept['offer.serum'], 'offer:'.$center->kept['offer.cream']], 'because' => 'The pharmacies buy no more than last year, and people order at home.', 'trade_off' => 'No perfume and no third country in these twelve months.',
        'themes' => [['key' => 'home', 'name' => 'More from those who know us', 'priority' => 1], ['key' => 'oman', 'name' => 'A beginning in Oman', 'why' => 'Asked for at the fair', 'priority' => 2]],
        'assumptions' => [['key' => 'carrier', 'text' => 'The carrier keeps its price for a year.', 'basis' => 'quoted', 'source' => 'Offer in writing (example)'], ['key' => 'demand', 'text' => 'يبقى الطلب على العناية بالبشرة كما هو.', 'basis' => 'assumed']],
        'risks' => [['key' => 'price', 'text' => 'A competitor goes on lowering the price of the serum.', 'likelihood' => 'high', 'effect' => 'medium', 'answer' => 'Say what ours is made of, and hold the price.', 'person_id' => $owner->id], ['key' => 'permit', 'text' => 'The registration in Oman takes longer than half a year.', 'likelihood' => 'medium', 'effect' => 'high']],
        'objectives' => [
            ['key' => 'more', 'name' => 'Sell more at home', 'theme_key' => 'home', 'person_id' => $owner->id, 'due_on' => $center->day(-290), 'key_results' => [
                ['key' => 'sales', 'name' => 'Invoiced sales in a month', 'measure' => 'metric', 'metric' => 'net_invoiced_sales', 'over' => 'month', 'target' => '3500000', 'target_on' => $center->day(-290), 'person_id' => $owner->id],
                ['key' => 'margin', 'name' => 'Gross profit in a month', 'measure' => 'metric', 'metric' => 'gross_profit', 'over' => 'month', 'target' => '900000', 'target_on' => $center->day(-290)],
                ['key' => 'returning', 'name' => 'Customers who order a second time', 'measure' => 'counted', 'unit' => 'of 100', 'baseline' => '31', 'baseline_on' => $center->day(74), 'target' => '45', 'target_on' => $center->day(-120), 'person_id' => $owner->id],
            ]],
            ['key' => 'first', 'name' => 'أول طلب من صيدلية في عُمان', 'theme_key' => 'oman', 'due_on' => $center->day(-90), 'key_results' => [
                ['key' => 'pharmacies', 'name' => 'Pharmacies there that ordered', 'measure' => 'counted', 'unit' => 'pharmacies', 'baseline' => '0', 'baseline_on' => $center->day(74), 'target' => '30', 'target_on' => $center->day(-90)],
                ['key' => 'complaints', 'name' => 'Complaints about late deliveries in a month', 'measure' => 'counted', 'unit' => 'complaints', 'better' => 'down', 'target' => '3', 'target_on' => $center->day(-90)],
            ]],
        ],
        'initiatives' => [
            ['key' => 'page', 'name' => 'New texts on every page of the shop', 'objective_keys' => ['more'], 'theme_key' => 'home', 'person_id' => $owner->id, 'starts_on' => $center->day(65), 'due_on' => $center->day(20), 'budget' => ['amount' => '1800', 'currency' => 'KWD', 'basis' => 'quoted', 'source' => 'Offer of a writer (example)'], 'milestones' => [['key' => 'ten', 'name' => 'The first ten pages', 'on' => $center->day(45)], ['key' => 'all', 'name' => 'All of them', 'on' => $center->day(20)]]],
            ['key' => 'box', 'name' => 'A box for the month that comes by itself, with what a family orders again and again, and a letter in it that asks what was missing', 'objective_keys' => ['more'], 'theme_key' => 'home', 'starts_on' => $center->day(40), 'due_on' => $center->day(-40), 'budget' => ['amount' => '6500', 'currency' => 'KWD', 'basis' => 'assumed'], 'milestones' => [['key' => 'fifty', 'name' => 'Fifty boxes', 'on' => $center->day(10)]]],
            ['key' => 'partner', 'name' => 'Agree with one distributor', 'objective_keys' => ['first'], 'theme_key' => 'oman', 'person_id' => $owner->id, 'country' => 'OM', 'starts_on' => $center->day(30), 'due_on' => $center->day(-15), 'milestones' => [['key' => 'signed', 'name' => 'Signed by both', 'on' => $center->day(-10)]]],
            ['key' => 'register', 'name' => 'تسجيل ستة أصناف في عُمان', 'objective_keys' => ['first'], 'theme_key' => 'oman', 'country' => 'OM', 'starts_on' => $center->day(-20), 'due_on' => $center->day(-85), 'waits_for' => ['partner']],
        ],
    ];
    $handIn = static function (int $plan, int $version) use ($center, $owner): string {
        $revision = $center->say($owner, 'GET', "plans/{$plan}?version={$version}")['version']['revision'];

        return (string) $center->say($owner, 'POST', "plans/{$plan}/versions/{$version}/submit", ['revision' => $revision])['version']['digest'];
    };

    $center->on(73, static function () use ($center, $owner, $second, $its, $handIn): void {
        $plan = $center->kept['plan'] = (int) $center->say($owner, 'POST', 'plans', $its())['id'];
        $center->say($second, 'POST', "plans/{$plan}/versions/1/approve", ['digest' => $handIn($plan, 1), 'note' => 'With the promise that nothing is spent on perfume.']);
        $old = (int) $center->say($owner, 'POST', 'plans', [...$its(), 'name' => 'The year of the pharmacies', 'countries' => ['KW'], 'summary' => null])['id'];
        $center->say($second, 'POST', "plans/{$old}/versions/1/approve", ['digest' => $handIn($old, 1)]);
        $center->kept['plan.old'] = $old;
        $refused = (int) $center->say($owner, 'POST', 'plans', [...$its(), 'name' => 'Four countries at once', 'countries' => ['KW', 'OM', 'BH', 'QA']])['id'];
        $center->say($second, 'POST', "plans/{$refused}/versions/1/refuse", ['digest' => $handIn($refused, 1), 'note' => 'One country after the other.']);
    });

    $center->on(44, static function () use ($center, $owner): void {
        $at = 'plans/'.$center->kept['plan'];
        $center->say($owner, 'POST', $at.'/steps', ['initiative' => 'page', 'state' => 'underway', 'on' => $center->day(60)]);
        $center->say($owner, 'POST', $at.'/steps', ['initiative' => 'page', 'milestone' => 'ten', 'state' => 'done', 'on' => $center->day(46)]);
        $center->say($owner, 'POST', $at.'/readings', ['key_result' => 'returning', 'value' => '33', 'on' => $center->day(45), 'note' => 'Counted from the orders of the shop.']);
        $center->say($owner, 'POST', "plans/{$center->kept['plan.old']}/end", ['because' => 'The next plan takes its place.']);
    });

    $center->on(20, static function () use ($center, $owner): void {
        $at = 'plans/'.$center->kept['plan'];
        $center->say($owner, 'POST', $at.'/steps', ['initiative' => 'page', 'state' => 'done', 'on' => $center->day(20), 'note' => 'All pages have their text.']);
        $center->say($owner, 'POST', $at.'/steps', ['initiative' => 'box', 'state' => 'held_up', 'on' => $center->day(20), 'note' => 'The boxes come from abroad and are late.']);
        $center->say($owner, 'POST', $at.'/steps', ['initiative' => 'partner', 'state' => 'underway', 'on' => $center->day(28)]);
        $center->say($owner, 'POST', $at.'/readings', ['key_result' => 'returning', 'value' => '36', 'on' => $center->day(21)]);
        $center->say($owner, 'POST', $at.'/readings', ['key_result' => 'pharmacies', 'value' => '2', 'on' => $center->day(21), 'note' => 'Two on trial.']);
        $center->say($owner, 'POST', $at.'/tasks', ['initiative' => 'box', 'detail' => 'Ask a printer nearby for a price.', 'target_on' => $center->day(2)]);

        $swot = (int) $center->say($owner, 'POST', 'analyses', ['kind' => 'swot', 'name' => 'Where we stand this winter', 'plan_id' => $center->kept['plan']])['id'];
        foreach ([['strength', 'The next morning in every pharmacy.', 'en', 'high'], ['strength', 'علامة نملكها ولا يبيعها غيرنا.', 'ar', 'medium'], ['weakness', 'Two of three customers never order again.', 'en', 'high'], ['opportunity', 'Pharmacies in Oman ask for us.', 'en', 'medium'], ['threat', 'Tirazel Care lowers its price every month.', 'en', 'high']] as [$place, $text, $language, $weight]) {
            $center->say($owner, 'POST', "analyses/{$swot}/items", ['place' => $place, 'text' => $text, 'language' => $language, 'weight' => $weight]);
        }
        $center->say($owner, 'POST', 'analyses', ['kind' => 'pestle', 'name' => 'Oman, seen from outside', 'frame' => ['countries' => ['OM']]]);
    });

    $center->on(8, static function () use ($center, $owner, $its, $handIn): void {
        $plan = $center->kept['plan'];
        $draft = $center->say($owner, 'POST', "plans/{$plan}/versions");
        $version = (int) ($draft['version']['version'] ?? 2);
        $revision = $center->say($owner, 'GET', "plans/{$plan}?version={$version}")['version']['revision'];
        $changed = $its();
        $changed['objectives'][1]['key_results'][0]['target'] = '22';
        $center->say($owner, 'PATCH', "plans/{$plan}/versions/{$version}", ['revision' => $revision, 'because' => 'Two chains there have fewer shops than we were told.', 'trade_off' => 'Eight pharmacies fewer, and no second person there this year.', 'objectives' => $changed['objectives']]);
        $handIn($plan, $version);
        $center->say($center->preparer, 'POST', 'plans', [...$its(), 'name' => 'خطة المتجر الإلكتروني للسنة القادمة', 'language' => 'ar', 'owner_id' => $center->preparer->id, 'starts_on' => $center->day(-10), 'ends_on' => $center->day(-370), 'summary' => 'نصف مبيعات علامتنا من المتجر، ومن يطلب مرة يعود.', 'initiatives' => [], 'objectives' => []]);
    });
};
