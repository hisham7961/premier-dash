<?php

declare(strict_types=1);

/*
 * The strategic officer: a mandate that was refused, one that somebody withdrew, one in force that asks
 * before it reads public pages, and a wider one that waits for a yes. Its steps are those of the days this
 * world has lived: done, nothing to do, left out by a person, and waiting for a yes today.
 */

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $second = $world->second();
    $propose = static function (array $duties, string $because, array $with = []) use ($center, $owner): array {
        $officer = $center->say($owner, 'GET', 'officer');
        $terms = $officer['terms'];

        return $center->say($owner, 'POST', 'officer/mandates', [
            'duties' => [...array_map(static fn (mixed $one): string => is_array($one) ? (string) ($one['mode']['key'] ?? $one['mode'] ?? $one['key']) : (string) $one, $terms['duties']), ...$duties],
            'limits' => $terms['limits'], 'quiet' => ['from' => '22:00', 'to' => '05:00'], 'hears' => [$owner->id], 'responsible_id' => $owner->id, 'because' => $because, ...$with,
        ]);
    };

    $center->on(44, static function () use ($center, $owner, $second, $propose): void {
        $all = $propose(['public_research' => 'alone', 'local_tasks' => 'alone'], 'Everything it can do, from the first day.');
        $center->say($second, 'POST', "officer/mandates/{$all['id']}/refuse", ['digest' => $all['approval']['digest'], 'note' => 'It shall ask before it opens tasks for others.']);
        $gone = $propose(['public_research' => 'off'], 'Only what is in our own books.');
        $center->say($owner, 'POST', "officer/mandates/{$gone['id']}/withdraw");
    });

    $center->on(8, static function () use ($center, $second, $propose): void {
        $one = $propose(['public_research' => 'asks'], 'It reads what is public after somebody has said yes.', ['until' => $center->day(-180)]);
        $center->say($second, 'POST', "officer/mandates/{$one['id']}/approve", ['digest' => $one['approval']['digest'], 'note' => 'For half a year.']);
    });

    $center->on(3, static function () use ($center, $owner): void {
        // A step that is answered with yes is taken at once, and what it does can put a newer one in the place of
        // another: so the no is given first, and what waits is read again before each answer.
        foreach ([false, true] as $yes) {
            $waiting = array_values(array_filter($center->say($owner, 'GET', 'officer')['today']['steps'] ?? [], static fn (array $one): bool => $one['state']['key'] === 'waits_for_a_yes'));
            isset($waiting[0]) && $center->say($owner, 'POST', "officer/steps/{$waiting[0]['id']}/answer", ['yes' => $yes]);
        }
    });

    $center->on(0, static fn (): array => $propose(['public_research' => 'alone'], 'Two weeks of asking have shown that nothing goes wrong.'));
};
