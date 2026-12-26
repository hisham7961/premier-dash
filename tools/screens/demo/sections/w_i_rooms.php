<?php

declare(strict_types=1);

/*
 * The house grew by itself with whoever came. One floor of the company that trades was then arranged by hand:
 * two who changed seats, a room with another floor and name, one kept as a set, and a draft nobody published yet.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';
    $house = static fn (string $office): array => $center->say('owner', 'GET', $office, 'layout');

    $center->on(1, static function () use ($center, $here, $house): void {
        $center->say('owner', 'POST', $here, 'layout/seats/exchange', ['who' => 'd'.$center->kept['trading.financial_analyst'], 'with' => 'd'.$center->kept['trading.receivables_analyst']]);

        $finance = $center->department($here, 'finance');
        $draft = $center->say('owner', 'POST', $here, 'layout/draft');
        $room = null;
        foreach ($draft['layout']['floors'] as &$floor) {
            foreach ($floor['rooms'] as &$one) {
                if (($one['department'] ?? null) === $finance && $one['kind'] === 'open') {
                    [$room, $one] = [$one['id'], ['label' => 'Accounts', 'label_ar' => 'الحسابات', 'finish' => 'carpet_navy'] + $one];
                }
            }
        }
        unset($floor, $one);
        $draft = $center->say('owner', 'PUT', $here, 'layout/draft', ['lock_version' => $draft['lock_version'], 'layout' => $draft['layout']]);
        $center->say('owner', 'POST', $here, 'layout/draft/publish', ['lock_version' => $draft['lock_version'], 'note' => 'The accounts have their own floor covering, and their name on the door.']);
        $center->say('owner', 'POST', $here, 'room-sets', ['room' => $room, 'name' => 'Accounts of a trading company', 'name_ar' => 'غرفة حسابات لشركة تجارية']);
        $center->say('owner', 'PUT', $here, 'layout/modes', ['scope' => 'room', 'id' => $room, 'by_hand' => true, 'seen' => $house($here)['version']['number']]);
    });

    $center->on(0, static function () use ($center, $here, $house): void {
        $center->say('owner', 'POST', $here, 'layout/draft');
        $center->say('owner', 'PUT', 'small', 'layout/character', ['stone' => 'white', 'wood' => 'oak', 'accent' => 'navy', 'seen' => $house('small')['version']['number']]);
    });
};
