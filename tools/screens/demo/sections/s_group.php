<?php

declare(strict_types=1);

/*
 * The companies side by side: what each would use money for, a comparison that was laid down, a scenario
 * that was chosen, and a collaboration of the two. The second company has hardly said anything yet, and the
 * pages show it so.
 */

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;

    $center->on(3, static function () use ($center, $owner): void {
        $use = static fn (array $what): array => $center->say($owner, 'POST', 'capital-options', ['language' => 'en', 'act' => 'start', 'subject' => 'market', ...$what]);
        $line = static fn (string $key, string $name, string $kind, array $its): array => ['key' => $key, 'name' => $name, 'kind' => $kind, 'currency' => 'KWD', 'basis' => 'assumed', ...$its];
        $first = $use(['title' => 'Six articles in Oman', 'country' => 'OM', 'because' => 'Asked for by eleven of thirty pharmacies.', 'starts_on' => substr($center->day(-40), 0, 7), 'plan' => [
            'currency' => 'KWD', 'starts_on' => substr($center->day(-40), 0, 7).'-01', 'months' => 12,
            'lines' => [$line('stock', 'First stock', 'outlay', ['amounts' => ['9000']]), $line('sales', 'Sales', 'revenue', ['amount' => '4200', 'from' => 2, 'to' => 12]), $line('goods', 'Goods', 'variable_cost', ['amount' => '2100', 'from' => 2, 'to' => 12])],
            'cases' => ['worst' => ['changes' => ['revenue' => '-25']], 'best' => ['changes' => ['revenue' => '15']]],
        ]]);
        $van = $use(['title' => 'سيارة توزيع ثانية', 'language' => 'ar', 'act' => 'grow', 'subject' => 'equipment', 'because' => 'تصل الطلبات متأخرة إلى الجنوب.', 'amount' => '7800', 'currency' => 'KWD', 'amount_basis' => 'quoted', 'amount_source' => 'Offer of a dealer (example)']);
        $stop = $use(['title' => 'The old warehouse in the north', 'act' => 'stop', 'subject' => 'place', 'because' => 'Half of it stands empty.', 'amount' => '1500', 'amount_low' => '1200', 'amount_high' => '2600', 'currency' => 'KWD', 'amount_basis' => 'assumed', 'amount_source' => 'Our own reckoning']);
        $center->say($owner, 'POST', "capital-options/{$first['id']}/state", ['to' => 'asked', 'version' => $first['version']]);
        $center->kept['uses'] = [(int) $first['id'], (int) $van['id'], (int) $stop['id']];
    });

    $center->on(0, static function () use ($center, $owner): void {
        $other = (int) $center->say($owner, 'POST', 'capital-options', ['title' => 'A desk in the free zone', 'language' => 'en', 'act' => 'start', 'subject' => 'place', 'because' => 'The licence asks for an address.', 'amount' => '26000', 'currency' => 'AED', 'amount_basis' => 'quoted', 'amount_source' => 'Offer of the zone (example)'], $center->new)['id'];
        $both = [(int) $center->ours->id, (int) $center->new->id];
        $keep = static fn (string $kind, array $what): array => $center->say($owner, 'POST', '/strategy/group/records/'.$kind.'?entities=all', ['language' => 'en', 'company_ids' => $both, ...$what]);
        $keep('selection', ['name' => 'Both companies that trade']);
        $keep('scenario', ['name' => 'Oman and the desk', 'because' => 'To see both in the same months.', 'choices' => [['option_id' => $center->kept['uses'][0], 'case' => 'base'], ['option_id' => $other, 'case' => 'base', 'later_months' => 3]]]);
        $keep('collaboration', ['name' => 'مخزن واحد للشركتين', 'language' => 'ar', 'about' => 'distribution', 'purpose' => 'مخزن واحد في دبي تأخذ منه الشركتان.', 'risks' => 'من يدفع ثمن ما يتلف في الطريق؟', 'review_on' => $center->day(-90), 'sides' => [
            ['company_id' => $both[0], 'gives' => 'البضاعة ونظام المخزن', 'gets' => 'توصيلًا أسرع إلى عُمان'], ['company_id' => $both[1], 'gives' => 'المكان وشخصًا واحدًا', 'gets' => null],
        ]]);
    });
};
