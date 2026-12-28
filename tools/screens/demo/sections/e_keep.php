<?php

declare(strict_types=1);

/*
 * What the two companies hang on, what is done the day one of those things is gone, and how work is done here: the
 * three registers of `keep`. Each has rows enough for a long table, names that run past a column, figures that are
 * far apart, and one row whose state is not the usual one, so a page can be judged on more than its empty state.
 */

use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);
    $has = static fn (string $table, int $company, string $column, string $value): bool => DB::table($table)
        ->where('legal_entity_id', $company)->where($column, $value)->exists();

    // ── What a company hangs on ─────────────────────────────────────────────────────────────────
    /** @var list<array{0: string, 1: int, 2: string, 3: string, 4: string, 5: ?string, 6: ?string, 7: ?int, 8: ?string}> */
    $things = [
        // company, rung, kind, name, weight, share, of what, how long it bears being gone, note
        ['trading', 0, 'payer', 'Tadfuq Pay example, the gateway every card of the shop goes through', 'critical', '72.500', 'payments', 120, 'No card is taken while it is down, and the shop falls back on cash.'],
        ['trading', 0, 'store', 'Marsa Shop example, the shop itself', 'critical', '81.250', 'sales', 60, null],
        ['trading', 1, 'carrier', 'Qafila Express example, which carries nine parcels in ten', 'critical', '88.000', 'parcels', 480, 'The courier takes the rest, at twice the price.'],
        ['trading', 1, 'supplier', 'Hawdaj Wholesale example, from whom the dressings come', 'important', '46.750', 'purchases', 20160, null],
        ['trading', 2, 'cloud', 'Sahab Cloud example, where the shop and its pictures stand', 'critical', null, null, 90, null],
        ['trading', 2, 'connection', 'The reading of the bank, on which every figure of the treasury rests', 'important', null, null, 2880, 'A statement can be brought in as a file while it is gone.'],
        ['trading', 3, 'process', 'Typing the orders of the marketplace into the table by hand', 'helpful', '6.500', 'sales', 10080, 'It is the one thing here that no provider does.'],
        ['trading', 3, 'role', 'The head of connections, who alone may give a right to a provider', 'important', null, null, 7200, null],
        ['trading', 4, 'service', 'Diwan Desk example, where a case about an order is worked on', 'helpful', '12.000', 'work', 20160, null],
        // The one that bears being gone longest, by a wide margin, and the longest name in the table.
        ['trading', 5, 'app', 'The telephone application of the shop, which the clinics of the north and of the coast order through, and which has never been counted as more than a tenth of what is sold', 'helpful', '9.750', 'sales', 259200, 'Nobody has yet said what it would cost to be without it for a month.'],

        ['service', 0, 'cloud', 'Sahab Cloud example, where everything that serves runs', 'critical', '96.000', 'work', 45, 'There is nothing to fall back on.'],
        ['service', 1, 'payer', 'Tadfuq Pay example, through which every subscription is paid', 'critical', '99.250', 'payments', 60, null],
        ['service', 2, 'service', 'Ishtirak Billing example, which says who owes what', 'critical', null, null, 720, null],
        ['service', 3, 'app', 'Dawam in the app store example', 'important', '34.500', 'sales', 4320, null],
        ['service', 4, 'connection', 'The reading of the monitoring, without which no outage is seen', 'helpful', null, null, 14400, 'Then an outage is heard of from whoever pays for it.'],
        ['service', 5, 'role', 'Whoever answers for the service at night', 'important', null, null, 1440, null],
    ];

    foreach ($things as [$company, $rung, $kind, $name, $weight, $share, $of, $bears, $note]) {
        $center->on($center->rung($rung), static function () use ($center, $has, $company, $kind, $name, $weight, $share, $of, $bears, $note): void {
            if ($has('enterprise_essentials', (int) $center->companies[$company]->id, 'name', $name)) {
                return;
            }

            $center->say('chief', 'POST', $company, 'continuity/things', [
                'kind' => $kind, 'name' => $name, 'weight' => $weight, 'bears_minutes' => $bears,
            ] + ($share === null ? [] : ['share' => $share, 'share_of' => $of]) + ($note === null ? [] : ['note' => $note]));
        });
    }

    // ── What is done the day one of them is gone ────────────────────────────────────────────────
    // A plan stands on a thing, so it is written on the rung that thing was written on or a later one. On one rung
    // the things are written first, because the register of things above is run before this one.
    /** @var list<array{0: string, 1: int, 2: string, 3: string, 4: string, 5: int, 6: int, 7: list<array{0: string, 1: string, 2: int}>, 8: string}> */
    $plans = [
        // company, rung, the thing it is for, name, why it was written, back within, loses at most, its steps, how far it got
        ['trading', 1, 'Tadfuq Pay example, the gateway every card of the shop goes through', 'The day no card is taken', 'Written after the gateway was out for two hours in the autumn.', 240, 60,
            [['Turn the card off in the shop and leave cash on delivery on.', 'Head of connections', 15], ['Tell the courier that every parcel of today is paid in cash.', 'Head of connections', 30], ['Write to the provider and ask when it is back.', 'Treasurer', 120]], 'holds'],
        ['trading', 2, 'Qafila Express example, which carries nine parcels in ten', 'The day the carrier stops taking parcels', 'The carrier was out for a day and a half in the summer, and nobody knew whom to call.', 720, 240,
            [['Stop promising delivery the next day in the shop.', 'Head of connections', 30], ['Hand the parcels of today to the courier instead.', 'Warehouse', 180], ['Tell everyone who is waiting, in one message.', 'Head of connections', 240]], 'holds'],
        ['trading', 3, 'Sahab Cloud example, where the shop and its pictures stand', 'The day the shop cannot be opened', 'Nothing was written down for this, and it is the one thing the whole company rests on.', 180, 30,
            [['Put the page that says the shop is resting in front of it.', 'Head of connections', 10], ['Read what the monitoring says and write the hour it began.', 'Head of connections', 20], ['Open a case with the provider of the cloud.', 'Head of connections', 45], ['Count what was not sold, hour by hour, once it is back.', 'Treasurer', 2880]], 'holds'],
        ['trading', 3, 'The reading of the bank, on which every figure of the treasury rests', 'The day the bank answers nothing', 'A reading was refused for three days and every figure of the treasury went stale without saying so.', 1440, 1440,
            [['Download the statement of the bank and bring it in as a file.', 'Treasurer', 120], ['Say on the page of the account that the figures come from a file.', 'Treasurer', 180]], 'waiting'],
        ['trading', 5, 'Hawdaj Wholesale example, from whom the dressings come', 'The day the wholesale cannot deliver', 'Half of what is bought comes from one house, and there is no second price anywhere.', 20160, 10080,
            [['Ask the two other houses for a price for the dressings.', 'Buyer', 2880], ['Say in the shop what is out of stock, rather than let it be ordered.', 'Head of connections', 1440]], 'draft'],
        ['service', 1, 'Sahab Cloud example, where everything that serves runs', 'The day the service does not answer', 'Everything the company sells runs in one place.', 120, 15,
            [['Tell everyone who pays, before they tell us.', 'Whoever answers at night', 20], ['Bring the service up in the second place.', 'Whoever answers at night', 60], ['Write what was lost and what was promised.', 'Whoever answers at night', 1440]], 'holds'],
        ['service', 3, 'Ishtirak Billing example, which says who owes what', 'The day nobody can be billed', 'A month of bills went out four days late and nobody could say what was owed.', 2880, 1440,
            [['Hold the bills rather than send a wrong one.', 'Treasurer', 120], ['Say which month is late, in one message to all.', 'Treasurer', 720]], 'holds'],
        ['service', 3, 'Dawam in the app store example', 'The day the application is taken out of the store', 'The store can take it out without a word, and then nobody new can have it.', 10080, 10080,
            [['Read what the store says and write it down word for word.', 'Whoever answers at night', 240], ['Send whoever asks to the page of the service instead.', 'Whoever answers at night', 1440]], 'holds'],
    ];

    foreach ($plans as [$company, $rung, $thing, $name, $because, $back, $loses, $steps, $far]) {
        $center->on($center->rung($rung), static function () use ($center, $has, $company, $thing, $name, $because, $back, $loses, $steps, $far): void {
            $of = (int) $center->companies[$company]->id;

            if ($has('enterprise_recovery_plans', $of, 'name', $name)) {
                return;
            }

            $for = (int) DB::table('enterprise_essentials')->where(['legal_entity_id' => $of, 'name' => $thing])->value('id');

            if ($for === 0) {
                return;
            }

            $its = $center->say('chief', 'POST', $company, 'continuity/plans', [
                'name' => $name, 'essential_id' => $for, 'owner_id' => (int) $center->people['chief']->id, 'because' => $because,
                'says' => 'What is kept going, what is given up, and who says which.', 'back_within_minutes' => $back, 'loses_at_most_minutes' => $loses,
                'steps' => array_map(static fn (array $one): array => ['text' => $one[0], 'who' => $one[1], 'within_minutes' => $one[2]], $steps),
            ]);

            if ($far === 'draft') {
                return;
            }

            $center->say('chief', 'POST', $company, 'continuity/plans/'.$its['id'].'/approval', ['lock_version' => 1, 'from' => $center->day(0), 'review_on' => $center->day(-365)]);

            if ($far === 'holds') {
                $center->approved('owner', (int) DB::table('enterprise_recovery_plan_versions')->where('enterprise_recovery_plan_id', $its['id'])->orderByDesc('id')->value('approval_id'), 'Read with the head of connections, step by step.');
            }
        });
    }

    // ── How things are done here ────────────────────────────────────────────────────────────────
    /** @var list<array{0: string, 1: int, 2: string, 3: ?string, 4: ?string, 5: list<string>, 6: string, 7: string, 8: list<string>, 9: string}> */
    $procedures = [
        // company, rung, kind, area, process, what its reader must hold, title, why, its steps, how far it got
        ['trading', 0, 'procedure', 'treasury', 'payouts', ['enterprise.view_treasury'], 'How a payout of the marketplace is checked against the bank',
            'Written after the payouts of the marketplace were short twice in one month.',
            ['Open the payout in the center and read what it says was paid.', 'Find the movement of the bank for the same day and amount.', 'Where the two differ by more than a fils, open an improvement and name the payout in it.'], 'holds'],
        ['trading', 0, 'policy', 'integrations', null, ['enterprise.view_technology'], 'Who may give a provider a right to be read, and who may never',
            'A right was once given by somebody who could not say what it let through.',
            ['Only the head of connections asks a provider for a right.', 'A right that may write anything is refused, whatever the provider says.', 'Every right is read once a quarter and whoever gave it says it is still needed.'], 'holds'],
        ['trading', 1, 'rule', 'commerce', 'returns', ['enterprise.view_commerce'], 'A return is counted on the day the warehouse has it, not the day it was asked for',
            'Two months were closed on two different counts of the same returns.',
            ['Count a return on the day the warehouse says it came back.', 'Where the warehouse says nothing, the return is not counted and is not estimated either.'], 'holds'],
        ['trading', 2, 'guide', 'supply', 'stock', ['enterprise.view_supply'], 'Reading the stock of the warehouse when two sources say two numbers',
            'The shop and the warehouse count the same shelf and do not agree.',
            ['Read what each of them says, and the moment each said it.', 'The warehouse is believed for what is on the shelf, the shop for what was sold.', 'Where they have differed for three days, it goes to the page of trust.'], 'holds'],
        ['trading', 3, 'lesson', 'excellence', null, [], 'What the bad lot of dressings taught us about the warehouse',
            'Written so the next lot is caught in a week and not in two months.',
            ['A lot whose defects pass one in twenty is held, not sold.', 'Whoever holds it writes the number of the lot the same day.'], 'holds'],
        ['trading', 4, 'procedure', 'marketing', 'campaigns', ['enterprise.view_marketing'], 'How a campaign is stopped when it has sold nothing for a fortnight',
            'A campaign was paid for a whole quarter and sold nothing at all.',
            ['Read what each campaign sold over a fortnight, by the figures of the center and not of the platform.', 'Where it sold nothing and cost more than fifty dinars, stop it and write why.'], 'waiting'],
        ['trading', 5, 'procedure', 'data', null, ['enterprise.view_trust'], 'How a figure that two sources disagree about is settled, and by whom, and what is written down afterwards so that the next person does not have to find it out again',
            'Nothing was written down for this, and each of us settled it differently.',
            ['Whoever finds it writes which two sources differ and by how much.', 'The one that speaks for that figure on that day is believed, and the other is kept beside it.', 'Where neither speaks for it, nobody is believed and the figure says so.'], 'draft'],
        ['trading', 5, 'policy', 'technology', null, ['enterprise.view_technology'], 'What a machine of the cloud may cost before somebody has to say yes',
            'A machine was left running through a whole quarter and cost more than the project it was for.',
            ['A machine over two hundred dinars a month is asked for by name.', 'Whatever costs nothing to stop is stopped at the end of the day it was made.'], 'holds'],
        ['service', 0, 'procedure', 'technology', 'incidents', ['enterprise.view_technology'], 'How an outage of the service is told to whoever pays for it',
            'Those who pay heard of the last outage from each other.',
            ['Write the hour it began before writing what caused it.', 'Tell everyone who pays within twenty minutes, even where nothing is known yet.', 'Say afterwards what was lost and what is promised.'], 'holds'],
        ['service', 2, 'rule', 'commerce', 'subscriptions', ['enterprise.view_commerce'], 'A subscription that was not paid is not counted as revenue',
            'A month was closed on bills that were sent and never paid.',
            ['Count what was paid, and keep what was billed beside it.', 'Say in every figure which of the two it is.'], 'holds'],
        ['service', 3, 'guide', 'treasury', null, ['enterprise.view_treasury', 'finance.view_profit'], 'Reading the money of the service when it comes in three currencies',
            'Three currencies were added up as though they were one.',
            ['Every figure says the currency it is in.', 'What is turned into another currency says the day of the rate it was turned at.'], 'holds'],
        ['service', 4, 'lesson', 'excellence', null, [], 'What the second monitoring project taught us about buying twice',
            'Two projects watched the same thing for a year.',
            ['Before a tool is bought, somebody says in writing what of it we do not have already.'], 'holds'],
    ];

    foreach ($procedures as [$company, $rung, $kind, $area, $process, $needs, $title, $because, $steps, $far]) {
        $center->on($center->rung($rung), static function () use ($center, $has, $company, $kind, $area, $process, $needs, $title, $because, $steps, $far): void {
            $of = (int) $center->companies[$company]->id;

            if (DB::table('enterprise_procedure_versions')->where('legal_entity_id', $of)->where('title', $title)->exists()) {
                return;
            }

            $its = $center->say('chief', 'POST', $company, 'procedures', [
                'kind' => $kind, 'area' => $area, 'process' => $process, 'needs' => $needs, 'owner_id' => (int) $center->people['chief']->id,
                'keeps_months' => 24, 'title' => $title, 'summary' => $steps[0], 'text' => implode("\n", array_map(static fn (int $at, string $one): string => ($at + 1).'. '.$one, array_keys($steps), $steps)),
                'because' => $because, 'steps' => array_map(static fn (string $one): array => ['text' => $one, 'is_must' => true], $steps),
            ]);

            if ($far === 'draft') {
                return;
            }

            $center->say('chief', 'POST', $company, 'procedures/'.$its['id'].'/approval', ['lock_version' => 1, 'from' => $center->day(0), 'review_on' => $center->day(-365)]);

            if ($far === 'holds') {
                $center->approved('owner', (int) DB::table('enterprise_procedure_versions')->where('enterprise_procedure_id', $its['id'])->orderByDesc('id')->value('approval_id'), 'Read line by line with whoever answers for it.');
            }
        });
    }
};
