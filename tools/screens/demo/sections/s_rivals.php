<?php

declare(strict_types=1);

/*
 * Whom the company competes with: one followed closely, with prices over eleven weeks, one whose name is
 * long, one that is written in Arabic alone, a score of small ones so that the list has pages, and of each
 * decision one: confirmed, suggested, left out, not a competitor, the same as another. What changed at them
 * is weighed by the work of the night, and two of the changes are answered. Every name is invented.
 */

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $name = static function (string $key, array $with) use ($center, $owner): int {
        return $center->kept['rival.'.$key] = (int) $center->say($owner, 'POST', 'rivals', ['markets' => ['KW'], ...$with])['id'];
    };
    $sees = static fn (string $rival, int $daysAgo, string $kind, string $value, array $with = []): array => $center->say($owner, 'POST', "rivals/{$center->kept['rival.'.$rival]}/sightings", ['seen_on' => $center->day($daysAgo), 'kind' => $kind, 'value' => $value, ...$with]);
    $shows = static function (string $rival, string $key, int $daysAgo, array $item, array $prices) use ($center, $owner): void {
        $at = "rivals/{$center->kept['rival.'.$rival]}/items";
        $id = $center->kept['item.'.$key] = (int) $center->say($owner, 'POST', $at, ['seen_on' => $center->day($daysAgo), 'kind' => 'product', ...$item])['id'];

        foreach ($prices as $day => $amount) {
            $center->say($owner, 'POST', "{$at}/{$id}/prices", ['seen_on' => $center->day($day), 'kind' => 'list', 'amount' => $amount, 'currency' => 'KWD', 'place' => 'KW', 'tax' => 'included', 'shipping' => 'extra', 'shipping_amount' => '1.000']);
        }
    };

    $center->on(73, static function () use ($center, $owner, $name, $sees, $shows): void {
        $name('tirazel', ['name' => 'Tirazel Care', 'name_ar' => 'تيرازيل كير', 'address' => 'https://tirazel.example/', 'markets' => ['KW', 'BH'], 'kind' => 'direct', 'because' => 'The same pharmacies are offered both.', 'scope' => 'Skin care and hair care']);
        $name('halvenda', ['name' => 'Halvenda Stores', 'address' => 'https://halvenda.example/', 'kind' => 'indirect', 'because' => 'They sell ours beside their own.']);
        $name('qandeela', ['name' => 'قنديلة للعناية', 'name_ar' => 'قنديلة للعناية', 'address' => 'https://qandeela.example/', 'kind' => 'direct', 'because' => 'تبيع السيروم نفسه للعميل نفسه.']);
        $name('marsoona', ['name' => 'Marsoona Beauty and Health Supplies General Trading and Distribution Company for the Gulf States', 'name_ar' => 'شركة مرسونة لتجارة وتوزيع مستلزمات الجمال والصحة العامة في دول الخليج', 'markets' => ['KW', 'BH', 'OM'], 'kind' => 'aspirational', 'because' => 'What they do in Oman is what we would like to do.']);
        $shows('tirazel', 'serum', 73, ['name' => 'Tirazel Bright Serum 30 ml', 'name_ar' => 'سيروم تيرازيل المضيء 30 مل', 'brand' => 'Tirazel', 'category' => 'Skin care', 'size' => '30 ml', 'features' => ['Vitamin C', 'Glass bottle'], 'limits' => ['Scented'], 'address' => 'https://tirazel.example/serum'], [73 => '6.900']);
        $shows('tirazel', 'cream', 73, ['name' => 'Tirazel Night Cream 50 ml', 'brand' => 'Tirazel', 'category' => 'Skin care', 'size' => '50 ml'], [73 => '5.900']);
        $shows('qandeela', 'qserum', 73, ['name' => 'سيروم قنديلة المضيء 30 مل', 'name_ar' => 'سيروم قنديلة المضيء 30 مل', 'category' => 'Skin care', 'size' => '30 ml'], [73 => '5.500']);
        $shows('marsoona', 'mshampoo', 73, ['name' => 'Marsoona Argan Shampoo 400 ml', 'category' => 'Hair care', 'size' => '400 ml'], [73 => '2.950']);
        $center->say($owner, 'POST', "rivals/{$center->kept['rival.tirazel']}/pages", ['address' => 'https://tirazel.example/serum', 'kind' => 'product']);
        $center->say($owner, 'POST', "rivals/{$center->kept['rival.halvenda']}/pages", ['address' => 'https://halvenda.example/', 'kind' => 'site']);
        $sees('tirazel', 73, 'rating', '4.6 of 5', ['number' => '4.6', 'unit' => 'of 5', 'sample' => 212]);
        $sees('tirazel', 73, 'praise', 'Arrives the same day');
        $sees('tirazel', 73, 'complaint', 'The bottle leaks when it is laid down');
        $sees('marsoona', 73, 'claim', 'More than two hundred shops in the Gulf', ['topic' => 'customers', 'address' => 'https://marsoona.example/about']);
        $sees('qandeela', 73, 'channel', 'تبيع عبر تطبيقها وحده');
    });

    $center->on(60, static function () use ($name, $sees): void {
        foreach (['Ovantra Health', 'Belquora', 'Sefrana', 'Dalvika', 'Yorvenna', 'Tamoura Care', 'Lunaxara', 'Wardelia', 'Zafrenna', 'Koralune', 'Jasmivo', 'Orpheline Gulf', 'Rimazora', 'Shamsira', 'مزن للجمال', 'رَهوة', 'Vantelia', 'Nurella Box'] as $at => $one) {
            $name('small.'.$at, ['name' => $one, 'markets' => [['KW'], ['BH'], ['OM']][$at % 3], ...($at < 6 ? ['kind' => 'indirect', 'because' => 'Sells to the same homes, by other ways.'] : [])]);
        }
        $sees('marsoona', 61, 'expansion', 'A second warehouse in Muscat', ['place' => 'OM', 'happened_on' => date('Y-m-d', strtotime('-70 days'))]);
    });

    $center->on(44, static function () use ($center, $owner, $sees): void {
        $of = static fn (int $at): int => $center->kept['rival.small.'.$at];
        $center->say($owner, 'POST', 'rivals/'.$of(10).'/decision', ['decision' => 'exclude', 'because' => 'We agreed not to look at them.']);
        $center->say($owner, 'POST', 'rivals/'.$of(11).'/decision', ['decision' => 'reject', 'because' => 'They make music and sell no soap.']);
        $center->say($owner, 'POST', 'rivals/'.$of(17).'/decision', ['decision' => 'merge', 'into' => $of(16), 'because' => 'The same house under an older name.']);
        $sees('tirazel', 44, 'campaign', 'Two for the price of one until the end of the month', ['valid_until' => $center->day(30)]);
        $sees('halvenda', 44, 'place', 'A shop in Salmiya, opened this month', ['place' => 'KW']);
    });

    $prices = static function (int $daysAgo, array $of) use ($center, $owner): void {
        foreach ($of as [$rival, $item, $amount, $kind]) {
            $center->say($owner, 'POST', "rivals/{$center->kept['rival.'.$rival]}/items/{$center->kept['item.'.$item]}/prices", ['seen_on' => $center->day($daysAgo), 'kind' => $kind, 'amount' => $amount, 'currency' => 'KWD', 'place' => 'KW', 'tax' => 'included', 'shipping' => 'extra', 'shipping_amount' => '1.000']);
        }
    };
    $center->on(60, static fn () => $prices(60, [['tirazel', 'serum', '6.900', 'list'], ['tirazel', 'cream', '6.100', 'list'], ['qandeela', 'qserum', '5.500', 'list']]));
    $center->on(44, static fn () => $prices(44, [['tirazel', 'serum', '6.500', 'list'], ['marsoona', 'mshampoo', '2.950', 'list']]));
    $center->on(30, static fn () => $prices(30, [['tirazel', 'cream', '6.250', 'list'], ['qandeela', 'qserum', '6.000', 'list']]));
    $center->on(14, static fn () => $prices(14, [['tirazel', 'serum', '5.250', 'offer'], ['tirazel', 'cream', '6.250', 'list'], ['marsoona', 'mshampoo', '2.400', 'offer']]));

    // The two that sell nearly the same are laid beside ours by a person.
    $center->on(27, static function () use ($center, $owner): void {
        $offer = static fn (string $which): string => 'offer:'.$center->kept['offer.'.$which];
        $center->say($owner, 'PUT', 'rival-matches', ['offer' => $offer('serum'), 'item' => $center->kept['item.serum'], 'verdict' => 'substitute']);
        $center->say($owner, 'PUT', 'rival-matches', ['offer' => $offer('cream'), 'item' => $center->kept['item.cream'], 'verdict' => 'substitute']);
        $center->say($owner, 'PUT', 'rival-matches', ['offer' => $offer('shampoo'), 'item' => $center->kept['item.serum'], 'verdict' => 'refused', 'because' => 'One is for the hair.']);
    });

    // An answer to a change that was carried out and looked at, and one that was only chosen.
    $center->on(27, static function () use ($center, $owner): void {
        $changes = $center->say($owner, 'GET', 'rival-changes');

        if ($changes !== []) {
            $center->kept['response'] = (int) $center->say($owner, 'POST', 'rival-responses', [
                'change' => $changes[count($changes) - 1]['id'], 'chosen' => 'differentiate', 'because' => 'Ours is made without scent, and the page did not say so.', 'metric' => 'revenue',
                'success' => 'The sales of the serum hold for a month.', 'review_on' => $center->day(9),
            ])['id'];
            $center->say($owner, 'PATCH', 'rival-responses/'.$center->kept['response'], ['state' => 'carried_out', 'on' => $center->day(27), 'note' => 'A new text stands on the page of the serum.']);
        }
    });
    $center->on(8, static function () use ($center, $owner): void {
        isset($center->kept['response']) && $center->say($owner, 'PATCH', 'rival-responses/'.$center->kept['response'], ['state' => 'looked_at', 'lesson' => 'A clear sentence on the page did more than a lower price.']);
        $answered = array_column(array_column($center->say($owner, 'GET', 'rival-responses'), 'change'), 'id');
        $open = array_values(array_filter($center->say($owner, 'GET', 'rival-changes'), static fn (array $one): bool => ! in_array($one['id'], $answered, true)));
        $open === [] || $center->say($owner, 'POST', 'rival-responses', ['change' => $open[0]['id'], 'chosen' => 'watch_closer', 'because' => 'A price of a week says little.', 'review_on' => $center->day(-20)]);
    });
};
