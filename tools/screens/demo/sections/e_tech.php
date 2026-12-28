<?php

declare(strict_types=1);

/*
 * What a project of the technology is measured against, and whose a cost of it is. Both registers wait for a second
 * person, so each holds rows that hold and one that still waits, and the plans carry items enough for a long list.
 */

use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);
    /** The projects of a company, by the name the sources gave them, newest first. @return array<string, int> */
    $projects = static fn (int $company): array => DB::table('fabric_entities')->where(['legal_entity_id' => $company, 'kind' => 'project'])
        ->orderByDesc('id')->pluck('id', 'name')->map(static fn (mixed $id): int => (int) $id)->all();

    /** @var list<array{0: string, 1: int, 2: int, 3: string, 4: string, 5: list<array{0: string, 1: string, 2: int, 3: string}>, 4: string}> */
    $plans = [
        // company, rung, which project (newest first), name, why, its items, how far it got
        ['trading', 0, 0, 'What the shop site is measured against this half-year',
            'So that a release of the shop is judged against what was planned and not against what anybody remembers of it.',
            [
                ['CART-1', 'The basket keeps what was put in it when the page is left', 30, 'released'],
                ['PAY-2', 'Paying with a card without leaving the page', 40, 'seen'],
                ['AR-3', 'Every page of the shop reads from right to left', 15, 'merged'],
                ['SPEED-4', 'A page of the shop is there in under two seconds on a telephone', 10, 'tested'],
                ['SEARCH-5', 'Searching by the name a clinic uses and not only by the catalogue name', 5, 'committed'],
            ], 'holds'],
        ['trading', 2, 1, 'The year of the warehouse, as it was agreed in the spring',
            'The warehouse was changed four times in a year and nobody could say against what.',
            [
                ['SHELF-1', 'Every shelf is counted once a week and the count is kept', 50, 'released'],
                ['SCAN-2', 'A parcel is read by its number at the door', 30, 'tested'],
                ['DEFECT-3', 'A defect is written against the lot it came in', 20, 'merged'],
            ], 'holds'],
        ['trading', 4, 2, 'What is asked of the reading of the bank before it is believed',
            'A reading was believed for three days after it had stopped telling anything new.',
            [
                ['READ-1', 'A reading says the hour it last answered', 60, 'released'],
                ['GAP-2', 'A day with no movement at all is told apart from a day that was not read', 40, 'seen'],
            ], 'waiting'],
        ['service', 1, 0, 'What the service is measured against while it is being taken apart',
            'Half of it is being moved and the other half is not, and both are released from one place.',
            [
                ['SPLIT-1', 'The billing stands on its own and is released on its own', 35, 'released'],
                ['QUEUE-2', 'Nothing is lost when the queue is emptied twice', 25, 'seen'],
                ['WATCH-3', 'Every part of it says whether it is answering', 20, 'tested'],
                ['DOC-4', 'Whoever pays can read what each figure of the bill means', 20, 'committed'],
            ], 'holds'],
        ['service', 3, 1, 'The application in the store, for the quarter that is running',
            'What the store asks of it changes faster than what we plan for it.',
            [
                ['OFFLINE-1', 'The application opens where there is no network', 45, 'merged'],
                ['PUSH-2', 'A message about a bill reaches the telephone', 30, 'released'],
                ['AR-3', 'The application reads from right to left on both systems', 25, 'seen'],
            ], 'holds'],
        ['service', 5, 2, 'What the monitoring has to see before an outage counts as seen by us and not by whoever pays for it',
            'The last outage was told to us by somebody who pays, twenty minutes after it began.',
            [
                ['SEE-1', 'Every service answers a question about itself once a minute', 70, 'released'],
                ['WAKE-2', 'Whoever answers at night is woken within two minutes', 30, 'tested'],
            ], 'holds'],
    ];

    foreach ($plans as [$company, $rung, $which, $name, $why, $items, $far]) {
        $center->on($center->rung($rung), static function () use ($center, $projects, $company, $which, $name, $why, $items, $far): void {
            $of = (int) $center->companies[$company]->id;

            if (DB::table('enterprise_project_plans')->where(['legal_entity_id' => $of, 'name' => $name])->exists()) {
                return;
            }

            $all = array_values($projects($of));

            if (! isset($all[$which])) {
                return;
            }

            $its = $center->say('chief', 'POST', $company, 'project-plans', [
                'project' => $all[$which], 'name' => $name, 'why' => $why,
                'items' => array_map(static fn (array $one): array => ['code' => $one[0], 'title' => $one[1], 'weight' => $one[2], 'needs' => $one[3]], $items),
            ]);

            if ($far === 'holds') {
                $center->approved('owner', (int) $its['approval_id'], 'Read with whoever leads the project, item by item.');
            }
        });
    }

    // ── Whose a cost is, and by what a shared one is divided ────────────────────────────────────
    /** @var list<array{0: string, 1: int, 2: array<string, mixed>, 3: string}> */
    $rules = [
        ['trading', 0, ['kind' => 'label', 'project' => 0, 'label' => "project\nshop-site", 'grows' => 'variable', 'why' => 'Everything marked for the site of the shop belongs to the shop and to nothing else.'], 'holds'],
        ['trading', 1, ['kind' => 'label', 'project' => 1, 'label' => "project\nwarehouse", 'grows' => 'fixed', 'why' => 'The machines of the warehouse cost the same whatever is sold, and they are its own.'], 'holds'],
        ['trading', 2, ['kind' => 'driver', 'category' => 'network', 'divided_by' => 'revenue', 'why' => 'What the network costs follows what is sold, and no mark of the provider says whose it is.'], 'holds'],
        ['trading', 3, ['kind' => 'driver', 'service' => 'Sahab Cloud example, the shared machines', 'divided_by' => 'use', 'measure' => 'cloud_hours', 'why' => 'The shared machines are divided by the hours each project took of them.'], 'waiting'],
        ['service', 1, ['kind' => 'label', 'project' => 0, 'label' => "service\nbilling", 'grows' => 'fixed', 'why' => 'The billing stands on its own now, and what it costs is its own as well.'], 'holds'],
        ['service', 2, ['kind' => 'driver', 'category' => 'ai', 'divided_by' => 'subscribers', 'why' => 'What the models cost rises with how many are served, and with nothing else.'], 'holds'],
        ['service', 4, ['kind' => 'driver', 'service' => 'Yaqiz Monitoring example', 'divided_by' => 'named', 'why' => 'The monitoring watches two things in a share that was agreed and written down.'], 'holds'],
    ];

    foreach ($rules as [$company, $rung, $said, $far]) {
        $center->on($center->rung($rung), static function () use ($center, $projects, $company, $said, $far): void {
            $of = (int) $center->companies[$company]->id;
            $all = array_values($projects($of));
            $body = $said + ['from_day' => $center->day($center->spans())];

            if (isset($body['project'])) {
                $body['project'] = $all[$body['project']] ?? null;
            }

            if (($body['divided_by'] ?? null) === 'named') {
                $body['shares'] = [['project' => $all[0], 'weight' => '3'], ['project' => $all[1], 'weight' => '1']];
            }

            if (in_array(null, [$body['project'] ?? 1, $all[0] ?? null], true)) {
                return;
            }

            if (DB::table('enterprise_cost_rules')->where(['legal_entity_id' => $of, 'why' => $body['why']])->exists()) {
                return;
            }

            $its = $center->say('chief', 'POST', $company, 'cost-rules', $body);

            if ($far === 'holds' && isset($its['approval_id'])) {
                $center->approved('owner', (int) $its['approval_id'], 'Read against what the provider marks and what it does not.');
            }
        });
    }
};
