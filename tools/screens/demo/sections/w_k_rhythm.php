<?php

declare(strict_types=1);

/*
 * What comes by itself in the company that trades: what was set to come each day, week and month, one that was
 * proposed and never turned on, one that rests, one that ended, and the hours in which nobody is disturbed.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';
    $set = static fn (string $who, ?string $employee, array $more): array => $center->say($who, 'POST', $here, 'schedules', ['deployment' => $employee === null ? null : $center->kept['trading.'.$employee], ...$more]);
    $then = static fn (array $one, string $act, ?string $why = null): array => $center->say('chief', 'POST', $here, "schedules/{$one['id']}/{$act}", ['seen' => $center->say('chief', 'GET', $here, "schedules/{$one['id']}")['seen'], 'why' => $why]);

    $center->on(14, static function () use ($center, $here, $set, $then): void {
        $center->say('chief', 'PUT', $here, 'schedules/quiet-hours', ['from' => '20:00', 'until' => '06:30']);
        $set('chief', 'cfo', ['method' => 'cash_outlook', 'name' => 'السيولة كل صباح أحد', 'purpose' => 'لنعرف ما يستحق في الأسبوع', 'every' => 'week', 'at' => '08:00', 'on_day' => 7]);
        $set('chief', 'cco', ['method' => 'sales_review', 'name' => 'Sales of the week', 'purpose' => 'For the meeting on Sunday', 'every' => 'week', 'at' => '16:00', 'on_day' => 4]);
        $set('chief', null, ['does' => 'day_end', 'name' => 'نهاية اليوم', 'every' => 'workday', 'at' => '18:00']);
        $ended = $set('chief', 'data_quality_monitor', ['method' => 'coverage_check', 'name' => 'Whether everything was read, each day of the first week', 'every' => 'day', 'at' => '07:30']);
        $then($ended, 'end', 'The first week is over.');
    });

    $center->on(3, static function () use ($center, $here, $set, $then): void {
        $then($set('chief', 'inventory_monitor', ['method' => 'stock_plan', 'name' => 'ما سينفد من المخزون', 'every' => 'workday', 'at' => '07:00']), 'pause', 'إلى أن ينتهي جرد المستودع.');
        // An employee thinks it should come by itself, and nobody said yes so far.
        $center->byItself($here, 'chief_of_staff', 'chief', 'schedule_work', ['what' => 'Look at the deliveries that are late', 'every' => 'week']);
    });
};
