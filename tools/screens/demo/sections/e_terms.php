<?php

declare(strict_types=1);

/*
 * What was agreed with whom, read out of the contracts that already stand in the world: a term of every kind the
 * register knows, each written at a sentence of a paper that a person read. Most of them speak; one was asked for
 * and waits, one was dropped, and two hold what was claimed under them. Two currencies, and dates over months.
 *
 * All of them belong to the trading company, because a term is read out of a paper and that is the company whose
 * papers this world holds. A company without contracts holds no terms, and its page says so rather than inventing
 * an agreement nobody signed.
 */

use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);

    /** @var list<array{0: string, 1: int, 2: string, 3: array<string, mixed>, 4: array<string, mixed>, 5: string, 6: ?array<string, string>}> */
    $all = [
        // company, rung, kind, what the term says, what else it says about itself, how far it got, a claim under it
        ['trading', 0, 'payment', ['days' => 30, 'from' => 'invoice', 'early_percent' => '2', 'early_days' => 10],
            ['owes' => 'we', 'notice_days' => 60, 'claim_days' => 30], 'speaks', null],
        ['trading', 0, 'delivery', ['days' => 14, 'of_work' => true],
            ['owes' => 'they', 'notice_days' => 30, 'claim_days' => 21], 'speaks', null],
        ['trading', 1, 'price_list', ['currency' => 'USD', 'tax' => 'net'],
            ['owes' => 'they', 'notice_days' => 90, 'claim_days' => 30], 'speaks', null],
        ['trading', 1, 'rebate', ['steps' => [['from' => '50000', 'percent' => '2'], ['from' => '120000', 'percent' => '3.5'], ['from' => '250000', 'percent' => '5']], 'on' => 'above',
            'measure' => 'amount', 'by' => 'year', 'counts' => 'invoiced', 'currency' => 'USD', 'tax' => 'net', 'less_returns' => true],
            ['owes' => 'they', 'notice_days' => 90, 'claim_days' => 60], 'speaks', ['amount' => '4280.000000', 'currency' => 'USD', 'number' => 'CN-2201']],
        ['trading', 2, 'least_quantity', ['least' => '180000', 'measure' => 'amount', 'by' => 'year', 'counts' => 'ordered', 'currency' => 'USD', 'tax' => 'net'],
            ['owes' => 'we', 'notice_days' => 120, 'claim_days' => 30], 'speaks', null],
        ['trading', 2, 'credit', ['for' => 'late_delivery', 'percent' => '1.5', 'per' => 'week', 'is_begun' => false, 'most_percent' => '10'],
            ['owes' => 'they', 'notice_days' => 60, 'claim_days' => 45], 'speaks', ['amount' => '915.500000', 'currency' => 'USD', 'number' => 'CN-2317']],
        ['trading', 3, 'bonus', ['steps' => [['from' => '1000', 'each' => '0.25'], ['from' => '5000', 'each' => '0.40', 'is_over' => true]], 'on' => 'whole',
            'measure' => 'pieces', 'by' => 'quarter', 'counts' => 'received', 'currency' => 'USD'],
            ['owes' => 'they', 'notice_days' => 45, 'claim_days' => 30], 'waiting', null],
        ['trading', 4, 'exclusive', ['countries' => ['KW'], 'articles' => []],
            ['partner' => 'Hawdaj Wholesale example', 'owes' => 'they', 'notice_days' => 180, 'claim_days' => 60], 'speaks', null],
        ['trading', 5, 'fee', ['per' => 'parcel', 'fixed' => '0.750', 'least_each' => '0.500', 'most_each' => '2.000', 'currency' => 'KWD', 'tax' => 'net'],
            ['partner' => 'Qafila Express example', 'owes' => 'we', 'notice_days' => 30, 'claim_days' => 14], 'dropped', null],

        ['trading', 4, 'commission', ['percent' => '2.9', 'fixed' => '0.30', 'currency' => 'KWD', 'tax' => 'net'],
            ['partner' => 'Tadfuq Pay example', 'owes' => 'we', 'notice_days' => 60, 'claim_days' => 30], 'speaks', null],
        ['trading', 5, 'service_level', ['percent' => '99.5'],
            ['partner' => 'Sahab Cloud example', 'owes' => 'they', 'notice_days' => 90, 'claim_days' => 30], 'speaks', null],
    ];

    foreach ($all as $which => [$company, $rung, $kind, $body, $about, $far, $claim]) {
        $today = $center->rung($rung);
        // What a term holds from begins before the day somebody read it, and no two of them run for the same stretch.
        $from = min($center->spans(), $today + 20 + 9 * ($which % 6));
        $until = -(270 + 120 * ($which % 5));
        $center->on($today, static function () use ($center, $today, $from, $until, $company, $kind, $body, $about, $far, $claim): void {
            $of = (int) $center->companies[$company]->id;

            if (DB::table('enterprise_terms')->where(['legal_entity_id' => $of, 'kind' => $kind])->exists()) {
                return;
            }

            // A term is read out of a paper a person has in front of them, and it names the sentence it was read at.
            // The page of terms lists those papers beside its table; here they are asked of the register itself.
            $papers = DB::table('legal_documents')->where(['legal_entity_id' => $of, 'classification' => 'contract'])
                ->whereNull('superseded_by_id')->orderByDesc('id')->limit(10)->pluck('id')->all();
            $at = null;
            $paper = null;

            foreach ($papers as $one) {
                $sentences = $center->say('chief', 'GET', $company, 'terms/papers/'.$one)['sentences'] ?? [];

                if ($sentences !== []) {
                    $paper = (int) $one;
                    $at = (int) $sentences[min(count($sentences) - 1, 2)]['at'];
                    break;
                }
            }

            if ($paper === null) {
                return;
            }

            $its = $center->say('chief', 'POST', $company, 'terms/papers/'.$paper.'/write', ['at' => $at, 'kind' => $kind]);
            // A price list speaks for the prices of a table that was brought in, and says nothing without one.
            $table = $kind !== 'price_list' ? [] : ['table' => (int) DB::table('connect_sources')->where(['legal_entity_id' => $of, 'kind' => 'table', 'state' => 'given'])
                ->whereIn('id', DB::table('fabric_listings')->where('legal_entity_id', $of)->whereNull('gone_at')->whereNotNull('price')->distinct()->pluck('connect_source_id'))->orderByDesc('id')->value('id')];

            if (($table['table'] ?? 1) === 0) {
                return;
            }

            $said = $center->say('chief', 'PUT', $company, 'terms/'.$its['id'], [
                'version' => (int) $its['version'], 'body' => $body, 'from' => $center->day($from), 'to' => $center->day($until),
            ] + $table + $about + (isset($about['partner']) ? [] : ['supplier' => (int) DB::table('fabric_entities')->where(['legal_entity_id' => $of, 'kind' => 'supplier'])->orderBy('id')->value('id')]));

            if ($far === 'dropped') {
                $center->say('chief', 'POST', $company, 'terms/'.$its['id'].'/drop', ['version' => (int) $said['version']]);

                return;
            }

            $asked = $center->say('chief', 'POST', $company, 'terms/'.$its['id'].'/ask', ['version' => (int) $said['version']]);

            if ($far !== 'speaks') {
                return;
            }

            $center->approved('owner', (int) $asked['approval_id'], 'Read against the paper it was taken from, sentence by sentence.');

            if ($claim !== null) {
                $center->say('chief', 'POST', $company, 'terms/'.$its['id'].'/credits', $claim + [
                    'for' => $center->day($today + 20), 'on' => $center->day($today), 'tax' => 'net',
                ]);
            }
        });
    }
};
