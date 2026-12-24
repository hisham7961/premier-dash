<?php

declare(strict_types=1);

/*
 * The countries the company looks at: one it sells in, one it would like to enter with a paper that is ready
 * and one that is not, one that was suggested and one set aside; what is known of each, with its source, its
 * day and how it was come by; what is asked for and nobody offers; and with whom it could be done. The
 * places are real and every number about them is invented.
 */

use App\Domain\Strategy\Markets\EntryDesk;

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $knows = static fn (string $market, array $what): array => $center->say($owner, 'POST', "markets/{$center->kept['market.'.$market]}/facts", ['seen_on' => now('Asia/Kuwait')->toDateString(), 'basis' => 'stated', ...$what]);
    $source = ['basis' => 'quoted', 'source_name' => 'Example Bureau of Numbers', 'address' => 'https://statistics-example.example/table-7'];
    $plan = static function (int $sold, array $cases) use ($center): array {
        $line = static fn (string $key, string $name, string $kind, string $for, array $amounts, string $basis = 'assumed'): array => ['key' => $key, 'name' => $name, 'kind' => $kind, 'what_for' => $for, 'currency' => 'KWD', 'basis' => $basis, 'amounts' => $amounts, ...($basis === 'assumed' ? [] : ['source' => 'An offer in writing (example)'])];
        $growing = array_map(static fn (int $month): string => (string) ($sold + 400 * $month), range(0, 11));

        return ['currency' => 'KWD', 'starts_on' => substr($center->day(-60), 0, 7).'-01', 'months' => 12, 'lines' => [
            $line('stock', 'First stock', 'outlay', 'stock', ['14000'], 'quoted'), $line('register', 'Registering the goods', 'outlay', 'approvals', ['3500']),
            $line('sold', 'Sales to pharmacies', 'revenue', 'sales', $growing), $line('goods', 'What the goods cost', 'variable_cost', 'goods', array_map(static fn (string $one): string => (string) (int) ((int) $one * 0.52), $growing), 'verified'),
            $line('person', 'One person on the road', 'fixed_cost', 'people', array_fill(0, 12, '850')),
        ], 'cases' => $cases];
    };

    $center->on(57, static function () use ($center, $owner, $knows, $source): void {
        foreach (['KW' => [], 'OM' => ['about' => 'Pharmacies in Muscat and Sohar first.', 'buyers' => 'businesses'], 'BH' => [], 'QA' => [], 'JO' => []] as $country => $with) {
            // Where the company says it sells, the center follows the country by itself.
            $there = array_column($center->say($owner, 'GET', 'markets'), 'id', 'country');
            $center->kept['market.'.$country] = (int) ($there[$country] ?? $center->say($owner, 'POST', 'markets', ['kind' => 'country', 'country' => $country, ...$with])['id']);
        }
        $center->kept['market.niche'] = (int) $center->say($owner, 'POST', 'markets', ['kind' => 'niche', 'parent_id' => $center->kept['market.OM'], 'name' => 'Care for sensitive skin sold by pharmacies outside the capital', 'name_ar' => 'العناية بالبشرة الحساسة في صيدليات خارج العاصمة', 'buyers' => 'consumers', 'about' => 'Creams and serums without scent; no make-up.'])['id'];
        $center->say($owner, 'POST', 'markets/'.$center->kept['market.JO'].'/decision', ['decision' => 'set_aside', 'because' => 'Not before Oman stands on its own feet.']);

        foreach ([
            ['measure' => 'population', 'value' => '4600000', ...$source, 'about_from' => $center->day(420), 'about_to' => $center->day(58)], ['measure' => 'market_growth', 'value' => '6.5', ...$source],
            ['measure' => 'market_size', 'value' => '38000000', 'value_to' => '45000000', 'currency' => 'OMR', 'definition' => 'Skin care sold by pharmacies and shops in one year', 'nature' => 'estimate', ...$source, 'about_from' => $center->day(420), 'about_to' => $center->day(58)],
            ['measure' => 'competitors_seen', 'value' => '9', 'definition' => 'Shops that sell the same kind of serum online', 'basis' => 'observed', 'source_name' => 'Looked up by hand'],
            ['measure' => 'delivery_days', 'value' => '6', 'definition' => 'From our store to a pharmacy in Muscat', 'basis' => 'quoted', 'source_name' => 'Offer of a carrier (example)'],
            ['measure' => 'entry_cost', 'value' => '17500', 'currency' => 'KWD', 'definition' => 'First stock and the registration of twelve articles', 'basis' => 'assumed'],
            ['topic' => 'demand', 'names' => ['Vitamin C serum', 'Sun fluid'], 'text' => 'Asked for at a fair by eleven of thirty pharmacies.'],
            ['topic' => 'problems', 'names' => ['Sun care'], 'text' => 'يشتكي الصيادلة من نفاد واقي الشمس في بداية كل صيف.', 'language' => 'ar'],
            ['topic' => 'channels', 'names' => ['Pharmacies', 'Beauty shops', 'Marketplaces']],
        ] as $fact) {
            $knows('OM', $fact);
        }
        foreach (['8.500', '7.250', '10.900'] as $at => $price) {
            $knows('OM', ['measure' => 'price_level', 'offer_key' => 'offer:'.$center->kept['offer.serum'], 'value' => $price, 'currency' => 'OMR', 'definition' => 'A serum of 30 ml with vitamin C', 'basis' => 'observed', 'source_name' => 'Shop '.($at + 1).' (example)']);
        }
        $knows('KW', ['measure' => 'population', 'value' => '4900000', ...$source]);
        $knows('KW', ['topic' => 'competition', 'names' => ['Tirazel Care', 'Halvenda Stores'], 'text' => 'Both sell to the same pharmacies.']);
        $knows('BH', ['measure' => 'inflation', 'value' => '1.2', ...$source]);
    });

    $center->on(44, static function () use ($center, $owner): void {
        foreach ([
            ['kind' => 'asked_for', 'subject' => 'Sun care in small packs', 'subject_ar' => 'واقي شمس بعبوات صغيرة', 'market_id' => $center->kept['market.OM'], 'offer_key' => 'offer:'.$center->kept['offer.sunscreen'], 'asked' => 'Eleven pharmacies asked for a pack for the bag.', 'offered' => 'Two sell one, at a high price.', 'could' => 'Lumenara fills it in 20 ml.', 'against' => 'The maker asks for two thousand pieces.'],
            ['kind' => 'complaint', 'subject' => 'Late deliveries to the south', 'market_id' => $center->kept['market.KW'], 'asked' => 'Pharmacies in Fahaheel wait three days.'],
            ['kind' => 'price_band', 'subject' => 'سيروم بأقل من خمسة دنانير', 'market_id' => $center->kept['market.KW'], 'asked' => 'يسأل العملاء عن سيروم أرخص.', 'language' => 'ar'],
        ] as $at => $gap) {
            $center->kept['gap.'.$at] = (int) $center->say($owner, 'POST', 'market-gaps', $gap)['id'];
        }
        $center->say($owner, 'POST', "market-gaps/{$center->kept['gap.0']}/decision", ['decision' => 'confirmed']);
        $center->say($owner, 'POST', "market-gaps/{$center->kept['gap.2']}/decision", ['decision' => 'set_aside', 'because' => 'We do not go below what the goods cost.']);

        foreach ([
            'dalmira' => ['name' => 'Dalmira Pharma Distribution', 'name_ar' => 'دالميرا لتوزيع المستلزمات', 'role' => 'distributor', 'why' => 'Calls on two hundred pharmacies in Oman.', 'address' => 'https://dalmira.example/', 'markets' => ['OM']],
            'nazimora' => ['name' => 'Nazimora Packaging', 'role' => 'supplier', 'why' => 'Fills small packs.', 'address' => 'https://supplies-nazimora.example/', 'markets' => ['KW', 'OM']],
            'sahil' => ['name' => 'سوق الساحل الإلكتروني (مثال)', 'role' => 'marketplace', 'why' => 'يبيع في مسقط وصحار.', 'markets' => ['OM']],
            'vorenta' => ['name' => 'Vorenta Laboratories', 'role' => 'manufacturer', 'why' => 'Makes serums under the label of others.', 'markets' => ['BH']],
        ] as $key => $partner) {
            $center->kept['partner.'.$key] = (int) $center->say($owner, 'POST', 'partners', $partner)['id'];
        }
        $dalmira = $center->kept['partner.dalmira'];
        $center->say($owner, 'PATCH', "partners/{$dalmira}", ['handles' => ['Skin care', 'Food supplements'], 'channels' => ['Pharmacies'], 'capacity' => 'Twelve people on the road', 'risks' => ['They sell a competitor of ours as well'], 'contact_kind' => 'form', 'contact' => 'The form on their page', 'contact_page' => 'https://dalmira.example/contact', 'contact_seen_on' => $center->day(44)]);
        $center->say($owner, 'POST', "partners/{$dalmira}/decision", ['decision' => 'confirm']);
        $center->say($owner, 'POST', "partners/{$center->kept['partner.vorenta']}/decision", ['decision' => 'reject', 'because' => 'They fill from ten thousand pieces on.']);
        $center->say($owner, 'PUT', "partners/{$dalmira}/checks/capacity", ['answer' => 'yes', 'note' => 'Seen at a visit.']);
        $center->say($owner, 'PUT', "partners/{$dalmira}/checks/no_conflict", ['answer' => 'no', 'note' => 'They carry Tirazel Care.']);
        $center->say($owner, 'PUT', "partners/{$dalmira}/checks/terms", ['answer' => 'unknown']);
    });

    $center->on(27, static function () use ($center, $owner, $plan): void {
        $worst = ['worst' => ['changes' => ['revenue' => '-40']], 'best' => ['changes' => ['revenue' => '20']]];
        $settled = array_map(static fn (string $key): array => ['key' => $key, 'state' => $key === 'premises' ? 'not_needed' : 'settled', 'note' => $key === 'premises' ? 'The partner stores the goods.' : 'Looked into and written down.'], EntryDesk::ASKS);
        $first = (int) $center->say($owner, 'POST', 'market-entries', ['market_id' => $center->kept['market.OM'], 'name' => 'Into Oman with one distributor', 'plan' => $plan(2400, []), 'offer_keys' => ['offer:'.$center->kept['offer.serum']], 'stops' => ['No order from a pharmacy within four months']])['id'];
        $center->say($owner, 'POST', "market-entries/{$first}/versions", ['written_on_version' => 1, 'market_id' => $center->kept['market.OM'], 'plan' => $plan(2600, $worst), 'offer_keys' => ['offer:'.$center->kept['offer.serum'], 'offer:'.$center->kept['offer.cream']], 'asks' => $settled, 'stops' => ['No order from a pharmacy within four months', 'The registration takes longer than half a year'], 'note' => 'With a worse case and with every question answered.']);
        $second = (int) $center->say($owner, 'POST', 'market-entries', ['market_id' => $center->kept['market.BH'], 'name' => 'A shop window in Bahrain', 'plan' => $plan(600, $worst), 'asks' => [['key' => 'customs', 'state' => 'open'], ['key' => 'people', 'state' => 'open']]])['id'];
        $center->say($owner, 'POST', "market-entries/{$second}/tasks", ['ask' => 'customs', 'detail' => 'Ask the carrier what is paid at the border.', 'target_on' => $center->day(-12)]);
        $third = (int) $center->say($owner, 'POST', 'market-entries', ['market_id' => $center->kept['market.OM'], 'name' => 'Our own shop in Muscat', 'plan' => $plan(900, $worst)])['id'];
        $center->say($owner, 'POST', "market-entries/{$third}/decision", ['decision' => 'set_aside', 'on_version' => 1, 'because' => 'A partner costs a third of it.']);
        $center->kept['entry'] = $first;
    });
};
