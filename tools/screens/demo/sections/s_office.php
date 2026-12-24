<?php

declare(strict_types=1);

/*
 * The executive office: when a brief is written and for whom, the briefs of several days, one that was read
 * and one that asked for something, a report laid beside, a meeting that ended and one that is open.
 */

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $latest = static fn (): ?int => $center->say($owner, 'GET', 'office/briefs')[0]['id'] ?? null;

    $center->on(44, static function () use ($center, $owner): void {
        $center->say($owner, 'PUT', 'office/settings', ['rhythms' => ['daily' => ['is_on' => true, 'hour' => 7, 'weekdays' => [0, 1, 2, 3, 4, 5, 6]], 'weekly' => ['is_on' => true, 'weekday' => 0, 'hour' => 8]], 'language' => 'ar', 'tells_from' => 'high']);
    });

    $center->on(3, static function () use ($center, $owner, $latest): void {
        $brief = $latest() ?? (int) $center->say($owner, 'POST', 'office/briefs', ['kind' => 'daily'])['id'];
        $center->say($owner, 'POST', "office/briefs/{$brief}/acknowledge");
        $center->say($owner, 'POST', "office/briefs/{$brief}/tasks", ['title' => 'Call the two customers who have not paid', 'target_on' => $center->day(-3), 'for' => $owner->id]);
        $center->say($owner, 'POST', "office/briefs/{$brief}/decisions", ['question' => 'Who answers the pharmacies on Fridays?', 'kind' => 'other', 'decide_by' => $center->day(-8)]);
        $meeting = (int) $center->say($owner, 'POST', 'office/meetings', ['brief_id' => $brief, 'language' => 'en'])['id'];
        $center->say($owner, 'POST', "office/meetings/{$meeting}/end");
    });

    $center->on(0, static function () use ($center, $owner): void {
        $weekly = (int) $center->say($owner, 'POST', 'office/briefs', ['kind' => 'weekly'])['id'];
        $center->say($owner, 'POST', 'office/meetings', ['brief_id' => $weekly, 'language' => 'ar']);
    });
};
