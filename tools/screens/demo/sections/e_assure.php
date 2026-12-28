<?php

declare(strict_types=1);

/*
 * What could be better, so that the ledger of improvements has a shape to look at: a dozen records spread over the
 * months the world reaches back, in two companies, in more than one currency, with one title longer than a column
 * and one figure larger than the rest. Most of them are only seen; one was looked into, one is recommended and one
 * was dropped, so that "the usual state is quiet" can be read off the table.
 */
use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);
    // One cause about one thing is one record in a company and never a second, so a world that stands adds nothing.
    $stands = static fn (int $company, string $cause, string $about): bool => DB::table('enterprise_improvements')
        ->where(['legal_entity_id' => $company, 'cause_key' => $cause.'|'.$about])->exists();

    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: int, 7: array<string, string>|null, 8: string}> */
    $all = [
        // company, kind, cause, about, area, title, the rung of the world it was seen on, what it is worth, what became of it
        ['trading', 'saving', 'paid_without_use', 'two seats of the desk nobody opens', 'technology', 'Two seats of the service desk that nobody has opened since the spring', 0, ['from' => '240', 'to' => '420', 'currency' => 'KWD', 'cost' => '0'], 'seen'],
        ['trading', 'leak', 'money_missing', 'payouts of the marketplace that never arrived', 'treasury', 'Payouts of the marketplace that were promised and never arrived', 1, ['from' => '1180', 'to' => '1460', 'currency' => 'KWD', 'cost' => '60'], 'looked'],
        ['trading', 'saving', 'fee_too_high', 'the fee of the later-payment provider', 'commerce', 'The fee of the later-payment provider against the fee of the card', 1, ['from' => '860', 'to' => '1340', 'currency' => 'KWD', 'cost' => '120'], 'recommended'],
        ['trading', 'revenue', 'price_too_low', 'the price of the dressing packs', 'commerce', 'The price of the dressing packs has stood while the landed cost rose', 2, ['from' => '2400', 'to' => '3900', 'currency' => 'KWD', 'cost' => '0'], 'seen'],
        ['trading', 'saving', 'spent_without_result', 'the search campaign that sells nothing', 'marketing', 'The search campaign that is paid for every day and sells nothing', 2, ['from' => '520', 'to' => '780', 'currency' => 'KWD', 'cost' => '0'], 'seen'],
        ['trading', 'saving', 'there_twice', 'two warehouses hold the same boxes', 'supply', 'The same boxes are counted in the warehouse of the shop and in the one of the wholesale, so the stock is believed twice and the insurance is paid on both of them', 3, ['from' => '3100', 'to' => '4700', 'currency' => 'KWD', 'cost' => '400'], 'seen'],
        ['trading', 'saving', 'bought_too_dear', 'freight bought by the single parcel', 'supply', 'Freight that is bought by the single parcel where a month would cost less', 3, ['from' => '980', 'to' => '1510', 'currency' => 'KWD', 'cost' => '75'], 'dropped'],
        ['trading', 'leak', 'delivery', 'parcels that come back and are never asked after', 'commerce', 'Parcels that come back from the courier and are never asked after', 4, ['from' => '640', 'to' => '910', 'currency' => 'KWD', 'cost' => '0'], 'seen'],
        // The one large figure, and the one in a currency the company does not keep its books in.
        ['trading', 'saving', 'slow', 'the hours lost to typing orders by hand', 'excellence', 'The hours lost every week to typing the orders of the marketplace by hand', 5, ['from' => '98000', 'to' => '142500', 'currency' => 'USD', 'cost' => '18000'], 'seen'],
        ['trading', 'revenue', 'stock', 'what the shop could not sell for want of stock', 'commerce', 'What the shop could not sell for want of stock on the shelf', 5, null, 'seen'],

        ['service', 'saving', 'paid_without_use', 'machines of the cloud left running at night', 'technology', 'Machines of the cloud that are left running through the night', 0, ['from' => '1900', 'to' => '2600', 'currency' => 'USD', 'cost' => '0'], 'seen'],
        ['service', 'revenue', 'price_too_low', 'the yearly plan against the monthly one', 'commerce', 'The yearly plan costs less than twelve months of the monthly one', 2, ['from' => '7400', 'to' => '11200', 'currency' => 'USD', 'cost' => '0'], 'recommended'],
        ['service', 'leak', 'money_missing', 'bills that were sent and never paid', 'treasury', 'Bills that were sent and never paid, and nobody asked after them', 3, ['from' => '3300', 'to' => '5100', 'currency' => 'USD', 'cost' => '250'], 'looked'],
        ['service', 'saving', 'spent_without_result', 'the second monitoring project', 'technology', 'A second monitoring project that watches what the first one watches', 4, ['from' => '480', 'to' => '720', 'currency' => 'AED', 'cost' => '0'], 'seen'],
    ];

    foreach ($all as $which => [$company, $kind, $cause, $about, $area, $title, $rung, $worth, $became]) {
        $seenAgo = $center->rung($rung);
        // What it is about begins before it was seen, each a different stretch, so no two rows read alike.
        $begins = min($center->spans(), $seenAgo + 9 + 11 * ($which % 5));
        $center->on($seenAgo, static function () use ($center, $stands, $begins, $company, $kind, $cause, $about, $area, $title, $worth, $became): void {
            if ($stands((int) $center->companies[$company]->id, $cause, $about)) {
                return;
            }

            $its = $center->say('chief', 'POST', $company, 'improvements', [
                'kind' => $kind, 'cause' => $cause, 'about' => $about, 'area' => $area, 'title' => $title,
                'from_day' => $center->day($begins), 'until_day' => $center->day(0),
            ] + ($worth === null ? [] : ['worth' => $worth]));
            $at = 'improvements/'.$its['id'].'/';

            if ($became === 'seen') {
                return;
            }

            $its = $center->say('chief', 'POST', $company, $at.'found', [
                'lock_version' => $its['lock_version'],
                'found' => 'Looked into by the head of connections: the figures below come from what the sources told, and nothing was asked of anybody outside.',
            ]);

            if ($became === 'dropped') {
                $center->say('chief', 'POST', $company, $at.'drop', ['lock_version' => $its['lock_version'], 'why' => 'A month of freight was bought meanwhile, so there is nothing left to do here.']);

                return;
            }

            if ($became === 'recommended' && $worth !== null) {
                $center->say('chief', 'POST', $company, $at.'recommend', [
                    'lock_version' => $its['lock_version'], 'recommended' => 0, 'worth' => $worth,
                    'options' => [
                        ['name' => 'Change it now', 'says' => 'Change it this month and watch the next two months.'],
                        ['name' => 'Leave it until the quarter ends', 'says' => 'Leave it and look again when the quarter ends.'],
                    ],
                ]);
            }
        });
    }
};
