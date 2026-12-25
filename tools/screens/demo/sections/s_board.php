<?php

declare(strict_types=1);

/*
 * What was put before the board: a decision that was approved, carried out and measured with its lesson,
 * one that waits for a yes, one refused, one put off, one that is being heard, one still being written, one
 * in Arabic. Beside them what waits in the inbox, with a mark on it.
 */

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $second = $world->second();
    $project = static function (int $daysAgo, string $sales, string $rent) use ($center): array {
        $line = static fn (string $key, string $name, string $kind, string $amount, string $basis): array => ['key' => $key, 'name' => $name, 'kind' => $kind, 'basis' => $basis, 'currency' => 'KWD', 'from' => 1, 'to' => 6, 'amount' => $amount, ...($basis === 'quoted' ? ['source' => 'An offer in writing (example)'] : [])];

        return ['currency' => 'KWD', 'starts_on' => substr($center->day($daysAgo), 0, 7).'-01', 'months' => 6, 'lines' => [$line('sales', 'Sales', 'revenue', $sales, 'assumed'), $line('rent', 'Rent and people', 'fixed_cost', $rent, 'quoted')], 'cases' => ['worst' => ['changes' => ['revenue' => '-30']]]];
    };
    $open = static fn (string $kind, string $question, array $options, array $with = []): int => (int) $center->say($owner, 'POST', 'decisions', ['kind' => $kind, 'language' => 'en', 'question' => $question, 'options' => $options, 'severity' => 'high', 'holder_id' => $owner->id, ...$with])['id'];
    $leave = ['key' => 'leave', 'name' => 'Leave things as they are', 'is_nothing' => true];
    /** Heard, chosen and handed in; the number of the request it waits for. */
    $ask = static function (int $decision, string $chosen, array $measure) use ($center, $owner): int {
        $center->say($owner, 'POST', "decisions/{$decision}/sessions");
        $revision = $center->say($owner, 'GET', "decisions/{$decision}")['version']['revision'];
        $center->say($owner, 'PUT', "decisions/{$decision}/version", ['revision' => $revision, 'chosen' => $chosen, 'because' => 'It earns in the worse case too.', 'responsible_id' => $owner->id, 'holds_until' => $center->day(-120), 'measure' => $measure]);

        return (int) $center->say($owner, 'POST', "decisions/{$decision}/submit", ['revision' => $revision + 1])['version']['approval_id'];
    };
    $answer = static function (int $request, string $how, array $with = []) use ($center, $second): void {
        $center->say($second, 'POST', "requests/{$request}/{$how}", ['seen_digest' => $center->say($second, 'GET', "requests/{$request}")['digest'], ...$with]);
    };
    $counts = static fn (string $name, string $expected, int $from, int $to): array => ['metric' => 'own', 'name' => $name, 'expected' => $expected, 'higher_is_better' => true, 'tolerance' => '5', 'from' => $center->day($from), 'to' => $center->day($to)];

    $center->on(57, static function () use ($center, $owner, $open, $project, $leave, $ask, $answer, $counts): void {
        $one = $center->kept['decision.measured'] = $open('investment', 'Do we open a counter in the south?', [
            ['key' => 'counter', 'name' => 'A counter inside a pharmacy', 'what' => 'Two metres of shelf, one person, six days a week.', 'countries' => ['KW'], 'ability' => ['state' => 'enough', 'because' => 'The team is there.'], 'reaction' => ['state' => 'mild', 'because' => 'Two others stand there already.'], 'risks' => [['text' => 'The rent goes up', 'likelihood' => 'low', 'effect' => 'low', 'answer' => 'A year at a fixed price']], 'project' => $project(55, '3800', '1400')],
            $leave,
        ], ['decide_by' => $center->day(50), 'why' => 'Customers there wait three days for a delivery.', 'baseline' => 'Nothing is sold there today.', 'assumptions' => [['text' => 'The pharmacy keeps its hours.', 'basis' => 'quoted', 'source' => 'Its letter (example)']]]);
        $answer($ask($one, 'counter', $counts('Visitors in a month', '400', 50, 25)), 'approve');
        $center->say($owner, 'POST', "decisions/{$one}/begin");
        $center->say($owner, 'POST', "decisions/{$one}/tasks", ['title' => 'Order the shelf', 'target_on' => $center->day(52), 'for_id' => $owner->id]);
    });

    $center->on(44, static function () use ($open, $project, $leave, $ask, $answer, $counts): void {
        $one = $open('discontinue', 'Do we stop selling the magnesium of Orvanta?', [['key' => 'stop', 'name' => 'Sell what is left and stop', 'countries' => ['KW'], 'project' => $project(40, '900', '300')], $leave], ['severity' => 'medium']);
        $answer($ask($one, 'stop', $counts('Shelves that are free', '12', 35, 10)), 'refuse', ['note' => 'Three pharmacies order it every week.']);
    });

    $center->on(20, static function () use ($center, $owner): void {
        $one = $center->kept['decision.measured'];
        $center->say($owner, 'POST', "decisions/{$one}/close", ['note' => 'The counter stands and is open.']);
        $center->say($owner, 'POST', "decisions/{$one}/outcome", ['value' => '512', 'note' => 'Counted at the door by the person who stands there.']);
        $center->say($owner, 'POST', "decisions/{$one}/lessons", ['text' => 'Ask for the numbers of the pharmacy before the rent is agreed.', 'language' => 'en']);
        $lesson = $center->say($owner, 'GET', "decisions/{$one}")['lessons'][0]['id'] ?? null;
        $lesson === null || $center->say($owner, 'PUT', "lessons/{$lesson}", ['state' => 'approved', 'note' => 'Holds for every counter.']);
    });

    $center->on(4, static function () use ($center, $owner, $open, $project, $leave, $ask, $counts): void {
        $waits = $open('market_entry', 'Do we begin in Oman with one distributor, and with which six articles?', [
            ['key' => 'partner', 'name' => 'With one distributor', 'countries' => ['OM'], 'ability' => ['state' => 'enough'], 'reaction' => ['state' => 'unknown'], 'risks' => [['text' => 'The registration takes longer than half a year', 'likelihood' => 'medium', 'effect' => 'high', 'answer' => 'Begin with what is registered']], 'project' => $project(-30, '4200', '900')],
            ['key' => 'own', 'name' => 'مع مكتب ومخزن لنا في مسقط', 'countries' => ['OM'], 'ability' => ['state' => 'not_enough', 'because' => 'Nobody of ours lives there.'], 'project' => $project(-30, '5200', '4900')],
            $leave,
        ], ['severity' => 'critical', 'decide_by' => $center->day(-3), 'why' => 'The distributor holds his offer until the end of the month.']);
        $center->kept['decision.waits'] = $ask($waits, 'partner', $counts('Pharmacies that ordered', '30', -20, -110));
        $later = $open('supplier_change', 'Do we buy the bottles nearby?', [['key' => 'near', 'name' => 'From a filler nearby'], $leave], ['severity' => 'low']);
        $center->say($owner, 'POST', "decisions/{$later}/defer", ['until' => $center->day(-45), 'note' => 'When his second offer is here.']);
    });

    $center->on(1, static function () use ($center, $open, $project, $leave, $owner): void {
        $heard = $open('pricing', 'هل نرفع سعر واقي الشمس قبل الصيف؟', [['key' => 'raise', 'name' => 'نرفعه خمسة بالمئة', 'levers' => [['lever' => 'selling_price', 'percent' => '5']]], ['key' => 'leave', 'name' => 'يبقى كما هو', 'is_nothing' => true]], ['language' => 'ar', 'severity' => 'medium', 'decide_by' => $center->day(-12)]);
        $center->say($owner, 'POST', "decisions/{$heard}/sessions");
        $open('new_offer', 'A box for the month, or a smaller one for the week, or both at once for a trial of three months in two parts of the city?', [['key' => 'month', 'name' => 'For the month', 'project' => $project(-30, '2600', '2100')], $leave], ['severity' => 'medium']);
        // What the board heard, put into words by a model, with no figure in them that it was not given.
        $center->modelSays('plain modern Arabic', 'رفع السعر يحتمله من يشتري كل شهر، ولا يُعرف بعد ما يفعله غيره. الأسلم أن يبدأ في فرع ثم يُنظر فيما تغيّر.');
        $session = $center->say($owner, 'GET', 'board-sessions')[0]['id'];
        $center->say($owner, 'POST', "board-sessions/{$session}/words", ['language' => 'ar']);
        $waiting = $center->say($owner, 'GET', 'inbox?whose=all');
        isset($waiting[0]['record_id']) && $center->say($owner, 'PUT', 'inbox/marks', ['kind' => $waiting[0]['kind'], 'record_id' => $waiting[0]['record_id'], 'put_off_until' => $center->day(-2), 'note' => 'After the call on Thursday.']);
    });
};
