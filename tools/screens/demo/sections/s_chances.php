<?php

declare(strict_types=1);

/*
 * What the company could do, in every step a chance can stand at: found by the center, written by a person,
 * looked into, with a study, waiting for a yes, refused, put off, given up, joined with another, carried out
 * and learned from. The one that was carried out missed one of its figures and kept another.
 */

use App\Models\User;

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $second = $world->second();
    $begin = static fn (string $type, string $scope, string $title, ?string $arabic, string $because, array $more = []): array => $center->say($owner, 'POST', 'opportunities', [
        'type' => $type, 'scope' => $scope, 'title' => $title, 'title_ar' => $arabic, 'because' => $because, 'owner_id' => $owner->id, ...$more,
    ]);
    $act = static fn (array $one, string $how, string $where, array $body = [], ?User $by = null): array => $center->say($by ?? $owner, $how, "opportunities/{$one['id']}{$where}", ['revision' => $one['revision'], ...$body]);
    $again = static fn (array $one): array => $center->say($owner, 'GET', 'opportunities/'.$one['id']);
    $move = static fn (array $one, string $to, array $with = []): array => $act($one, 'POST', '/moves', ['to' => $to, ...$with]);
    $weighed = static function (array $one, string $low, string $high, string $cost, string $to = 'simulate') use ($act, $move, $again, $center): array {
        $one = $act($one, 'PATCH', '', ['next_review_on' => $center->day(-9), 'next_step' => 'Ask the two largest buyers.', 'next_step_on' => $center->day(-4)]);

        $act($one, 'POST', '/evidence', ['text' => 'Eleven of thirty pharmacies asked for it at the fair, and two wrote again afterwards.', 'role' => 'supports']);
        $act($one, 'POST', '/evidence', ['text' => 'باع منافس الصنف نفسه بسعر أقل طوال الصيف.', 'role' => 'contradicts']);
        $one = $again($one);
        $rests = ['evidence_ids' => [$one['evidence']['rows'][0]['id']]];

        $says = [
            'fit' => ['text' => 'We buy from the same makers already and our own people deliver.'],
            'demand' => ['level' => 'high', 'basis' => 'observed', ...$rests], 'competition' => ['level' => 'medium'], 'capability' => ['level' => 'enough'], 'effort' => ['level' => 'medium'],
            'value' => ['low' => $low, 'high' => $high, 'currency' => 'KWD', 'over_months' => 12], 'cost' => ['low' => $cost, 'currency' => 'KWD', 'basis' => 'quoted', ...$rests],
            'risks' => ['items' => [['what' => 'The registration takes longer than half a year', 'level' => 'medium', 'answer' => 'Begin with six articles that are registered already'], ['what' => 'يخفض منافس سعره', 'level' => 'low']]],
            'alternatives' => ['items' => [['what' => 'Sell there through a partner', 'because' => 'It costs less and earns less.']]],
        ];
        // Before it is researched, why it fits is all that is asked for.
        foreach ($to === 'research' ? ['fit' => $says['fit']] : $says as $field => $its) {
            $one = $act($one, 'PUT', '/says/'.$field, ['state' => 'known', 'basis' => 'assumed', ...$its]);
        }
        $one = $act($one, 'PUT', '/says/financing', ['state' => 'unknown', 'text' => 'Nobody has asked the bank yet.']);

        foreach (['qualify', 'research', 'evaluate', 'simulate'] as $step) {
            $one = $move($one, $step);
            if ($step === $to) {
                break;
            }
        }

        return $one;
    };
    $paper = static function (array $one, string $name, int $from, array $changes = []) use ($center, $owner): array {
        $line = static fn (string $key, string $what, string $kind, array $its): array => ['key' => $key, 'name' => $what, 'kind' => $kind, 'currency' => 'KWD', 'basis' => 'quoted', 'source' => 'An offer in writing (example)', ...$its];

        return ['name' => $name, 'content' => [
            'summary' => 'Six articles, one distributor, one year. What is sold in the first four months decides whether it goes on.',
            'alternatives' => [
                ['key' => 'do_nothing', 'title' => 'Leave it', 'what' => 'Sell as before and look again next year.', 'is_chosen' => false],
                ['key' => 'partner', 'title' => 'With a partner', 'what' => 'Deliver to one distributor who calls on the pharmacies.', 'is_chosen' => true, 'plan' => [
                    'currency' => 'KWD', 'starts_on' => substr($center->day($from), 0, 7).'-01', 'months' => 12, 'discount_rate' => ['percent' => '9', 'source' => 'Rate of the bank (example)', 'on' => now()->toDateString()],
                    'lines' => [$line('stock', 'First stock', 'outlay', ['amounts' => ['9000']]), $line('sales', 'Sales', 'revenue', ['amount' => '4200', 'from' => 1, 'to' => 12, 'basis' => 'assumed']), $line('goods', 'What the goods cost', 'variable_cost', ['amount' => '2100', 'from' => 1, 'to' => 12])],
                    'cases' => ['worst' => ['changes' => ['revenue' => '-25'], 'why' => 'A quarter less is ordered'], 'best' => ['changes' => ['revenue' => '15'], 'why' => 'A second city from the start']],
                ]],
            ],
            'evidence_ids' => array_slice(array_values(array_unique(array_column($one['evidence']['rows'] ?? [], 'id'))), 0, 20), 'capacity' => [['what' => 'People who pack', 'has' => '4', 'needs' => '3', 'is_enough' => true], ['what' => 'Room in the store', 'has' => '80 shelves', 'needs' => '20 shelves', 'is_enough' => true]],
            'tax' => ['is_settled' => true, 'text' => 'Example: the partner declares what is due at the border.'],
            'roadmap' => [['what' => 'Agree on six articles', 'starts_on' => $center->day($from), 'ends_on' => $center->day($from - 10), 'person_id' => $owner->id, 'done_when' => 'The list is signed by both'], ['what' => 'The first delivery', 'starts_on' => $center->day($from - 11), 'ends_on' => $center->day($from - 25), 'person_id' => $owner->id, 'done_when' => 'It has arrived at the partner']],
            'criteria' => [['measure' => 'npv', 'at_least' => '5000']], 'risks' => [['what' => 'The partner orders once and never again', 'level' => 'medium', 'answer' => 'A least quantity in the agreement']], 'stops' => ['Sales below two thousand a month for three months.'],
            'measures' => [
                ['key' => 'pharmacies', 'name' => 'Pharmacies that ordered', 'over_days' => 20, 'is_better' => 'up', 'checkpoints' => [['on' => $center->day($from - 25), 'expected' => '40', 'low' => '30', 'high' => '55']]],
                ['key' => 'sales', 'name' => 'Invoiced sales of the company', 'metric' => 'net_invoiced_sales', 'currency' => 'KWD', 'over_days' => 10, 'is_better' => 'up', 'checkpoints' => [['on' => $center->day($from - 24), 'expected' => '100000', 'low' => '50000', 'high' => '2000000']]],
            ],
            'responsible_id' => $owner->id, 'budget' => ['amount' => '12000', 'currency' => 'KWD'], 'until' => $center->day($from - 150), ...$changes,
        ]];
    };
    $asked = static function (array $one, string $name, int $from) use ($center, $owner, $paper, $again, $move): array {
        $center->say($owner, 'POST', "opportunities/{$one['id']}/papers", $paper($one, $name, $from));

        return $move($move($again($one), 'plan'), 'awaiting_approval');
    };
    $answered = static fn (array $one, string $how, array $with = []): array => $center->say($second, 'POST', "opportunities/{$one['id']}/moves/{$one['waits_for']['id']}/{$how}", ['digest' => $one['waits_for']['digest'], ...$with]);

    $center->on(57, static function () use ($center, $begin, $weighed, $asked, $answered, $move): void {
        $one = $begin('distribution', 'channel', 'Three more pharmacy chains for the night cream', 'ثلاث سلاسل صيدليات إضافية لكريم الليل', 'Two of them asked at the fair.', ['country' => 'KW', 'offer_keys' => ['offer:'.$center->kept['offer.cream']]]);
        $one = $answered($asked($weighed($one, '18000', '26000', '7500'), 'Night cream in three chains', 56), 'approve');
        $center->kept['chance.done'] = $move($one, 'in_progress');
    });

    $center->on(44, static function () use ($begin, $weighed, $asked, $answered): void {
        $refused = $asked($weighed($begin('product', 'brand', 'A perfume under our own label', 'عطر بعلامتنا', 'Customers ask for it at the counter.'), '9000', '30000', '22000'), 'A perfume of our own', 40);
        $answered($refused, 'refuse', ['note' => 'Not in a year in which Oman begins.']);
    });

    $center->on(30, static function () use ($center, $owner, $act, $again, $move): void {
        $one = $again($center->kept['chance.done']);
        $one = $act($one, 'POST', '/reviews', ['kind' => 'progress', 'reasons' => ['Two of the three chains have ordered.'], 'chosen' => 'continue', 'next_review_on' => $center->day(5)]) === [] ? $one : $again($one);
        $one = $move($one, 'completed', ['evidence' => 'All three chains have the cream on their shelves; the orders are in the books.']);
        $center->say($owner, 'POST', "opportunities/{$one['id']}/readings", ['measure' => 'pharmacies', 'on' => $center->day(31), 'value' => '27', 'how' => 'Counted from the list of deliveries.']);
        $center->kept['chance.done'] = $again($one);
    });

    $center->on(5, static function () use ($center, $begin, $weighed, $asked, $answered, $act, $again, $move): void {
        $done = $move($again($center->kept['chance.done']), 'outcome_review');
        $act($done, 'POST', '/reviews', ['kind' => 'outcome', 'reasons' => ['Fewer shops than expected, and larger orders from each.'], 'chosen' => 'do_more', 'outcome' => 'partly', 'lesson' => 'Count orders and not shops before the next chain is asked.']);
        $move($again($done), 'learned');

        $begin('customer_growth', 'segment', 'Families who order once and not again', 'أسر تطلب مرة ولا تعود', 'One in three orders a second time.');
        $weighed($begin('partner', 'market', 'A course for pharmacists together with Lumenara', null, 'They asked for it.', ['country' => 'KW']), '4000', '9000', '2500', 'research');
        $weighed($begin('digital', 'channel', 'A shop window in the app of a marketplace for customers outside the capital who order for a month at a time', 'واجهة متجر داخل تطبيق سوق إلكتروني للعملاء خارج العاصمة الذين يطلبون حاجة شهر كامل', 'They cannot reach a shop of ours.'), '15000', '21000', '6000');
        $running = $answered($asked($weighed($begin('market', 'market', 'Six articles for pharmacies in Oman', 'ستة أصناف لصيدليات عُمان', 'Eleven of thirty pharmacies asked.', ['country' => 'OM', 'offer_keys' => ['offer:'.$center->kept['offer.serum'], 'offer:'.$center->kept['offer.cream']]]), '30000', '52000', '14000'), 'Oman with one partner', 5), 'approve', ['note' => 'With the least quantity in writing.']);
        $running = $move($running, 'in_progress');
        $center->say($center->world->owner, 'POST', "opportunities/{$running['id']}/tasks", ['title' => 'Agree on the six articles', 'on' => $center->day(-6)]);
        $center->kept['chance.oman'] = (int) $running['id'];

        $asked($weighed($begin('supplier', 'supplier', 'Small packs from a filler nearby', 'عبوات صغيرة من معبّئ قريب', 'Two thousand pieces instead of ten thousand.'), '6000', '9500', '3200'), 'Small packs', 4);
        $later = $weighed($begin('efficiency', 'company', 'One delivery round fewer in the week', 'جولة توزيع أقل في الأسبوع', 'The vans are half empty on Mondays.'), '3000', '4500', '400', 'evaluate');
        $move($later, 'deferred', ['because' => 'After the season.', 'deferred_until' => $center->day(-60)]);
        $gone = $begin('service', 'offer', 'Skin advice by video', null, 'Somebody had the idea.');
        $move($gone, 'abandoned', ['because' => 'Nobody here is allowed to give advice on skin.']);
        $twice = $begin('market', 'market', 'Pharmacies in Oman', 'صيدليات عُمان', 'Noted twice.', ['country' => 'OM']);
        $act($twice, 'POST', '/join', ['into' => $running['id'], 'because' => 'The same thing under a shorter name.']);
        $begin('competitive_gap', 'offer', 'سيروم بلا عطر للبشرة الحساسة', 'سيروم بلا عطر للبشرة الحساسة', 'كل ما عند المنافسين معطّر.');
    });
};
