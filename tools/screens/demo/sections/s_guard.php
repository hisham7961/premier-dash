<?php

declare(strict_types=1);

/*
 * What the guardians found in the books and what people did about it: one incident taken and closed as right,
 * one that was a false alarm, one put off, one muted, one that is somebody's, and remedies at each step, one
 * of them measured. One guardian was set another way by a person, one is off. What they find comes out of
 * the books of the demonstration, so nothing here names an incident: the first of each kind is taken.
 */

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    /** The incidents that nobody has touched, the gravest first, and what is done to one of them. */
    $untouched = static fn (): array => array_values(array_filter($center->say($owner, 'GET', 'guard/incidents?state=open&per_page=100'), static fn (array $one): bool => ! in_array($one['id'], $center->kept['incidents'] ?? [], true)));
    $does = static function (string $act, array $body = []) use ($center, $owner, $untouched): ?int {
        $one = $untouched()[0]['id'] ?? null;

        if ($one !== null) {
            $center->kept['incidents'][] = $one;
            $center->say($owner, 'POST', "guard/incidents/{$one}/{$act}", $body);
        }

        return $one;
    };
    /** The first remedy at a step, or null. */
    $remedy = static function (string $state) use ($center, $owner): ?int {
        $one = $center->say($owner, 'GET', 'guard/remedies?state='.$state)[0] ?? null;
        $center->kept['incidents'][] = $one['incident']['id'] ?? 0; // Work is under way for it, so it is not closed beside that.

        return $one['id'] ?? null;
    };

    $center->on(57, static function () use ($center, $owner): void {
        $guardians = array_column($center->say($owner, 'GET', 'guard')['guardians'], null, 'key');
        $names = array_keys($guardians);
        $center->say($owner, 'PUT', 'guard/guardians/'.$names[0], ['cadence' => 'daily', 'hour' => 7, 'tells_from' => 'medium', 'told_to' => [$owner->id], 'because' => 'It is looked at every morning.']);
        $center->say($owner, 'PUT', 'guard/guardians/'.$names[count($names) - 2], ['is_on' => false, 'because' => 'Nobody here can answer it yet.']);
    });

    $center->on(57, static function () use ($center, $owner, $does, $remedy): void {
        $center->kept['incident.taken'] = $does('take');
        $offered = $remedy('offered');
        $offered === null || $center->say($owner, 'POST', "guard/remedies/{$offered}/choose", ['holder_id' => $owner->id, 'due_on' => $center->day(45), 'because' => 'It costs least and can be taken back.']);
    });

    $center->on(44, static function () use ($center, $owner, $does, $remedy): void {
        foreach (['approved', 'offered'] as $state) {
            $one = $remedy($state);
            if ($one !== null && $state === 'approved') {
                $center->say($owner, 'POST', "guard/remedies/{$one}/start");
                $center->say($owner, 'POST', "guard/remedies/{$one}/done", ['on' => $center->day(45), 'note' => 'Done as it was agreed.']);
            }
        }
        $does('judge', ['verdict' => 'false_alarm', 'note' => 'The largest customer paid the week after.']);
    });

    $center->on(20, static function () use ($center, $does): void {
        $does('close', ['verdict' => 'right', 'note' => 'Two customers were called, and both have paid.']);
        $does('snooze', ['until' => $center->day(-20), 'note' => 'Looked at after the season.']);
        $does('mute', ['note' => 'We know, and it is meant to be so.']);
    });

    $center->on(5, static function () use ($center, $owner, $does, $remedy): void {
        $does('take');
        foreach ([['choose', ['holder_id' => $owner->id, 'due_on' => $center->day(-14), 'because' => 'To begin with the oldest invoices.']], ['choose', ['due_on' => $center->day(-30), 'because' => 'نبدأ بالأصناف الراكدة.']], ['drop', ['note' => 'It would cost more than it brings.']]] as [$act, $body]) {
            $one = $remedy('offered');
            $one === null || $center->say($owner, 'POST', "guard/remedies/{$one}/{$act}", $body);
        }
        $one = $remedy('approved');
        $one === null || $center->say($owner, 'POST', "guard/remedies/{$one}/start");
    });
};
