#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The houses that this many people get, planned by the planner of the product, for `measure.mjs`.
 *
 *   php tools/office/houses.php 10 30 60 150 300
 *
 * Prints `{people: {layout, figures}}`: everybody at a desk of their own, one in six a person, a dozen people to a department at most twelve
 * of them. No database is asked. Everybody is invented.
 */

use App\Domain\Workforce\Office\Catalogue;
use App\Domain\Workforce\Office\LayoutPlanner;
use App\Domain\Workforce\Office\Needs;
use App\Domain\Workforce\Office\Occupant;
use Illuminate\Contracts\Console\Kernel;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$trades = array_keys(Catalogue::trades());
$doing = [['works_at_desk', 'busy'], ['works_at_desk', 'busy'], ['reads_at_desk', 'review'], ['waits_at_desk', 'waits'], ['sits_at_desk', 'off']];
$houses = [];

foreach (array_map(intval(...), array_slice($argv, 1)) as $many) {
    $departments = array_map(static fn (int $n): array => ['id' => $n, 'trade' => $trades[$n % count($trades)], 'open' => true, 'parent' => null], range(1, min(12, max(1, intdiv($many, 12)))));
    $id = static fn (int $n): string => ($n % 6 === 5 ? 'u' : 'd').$n;
    $plan = LayoutPlanner::plan(new Needs($departments, array_map(static fn (int $n): Occupant => new Occupant($id($n), 1 + $n % count($departments)), range(1, $many)), '2027-08-01'), null);
    $houses[$many] = ['layout' => ['id' => 'house-'.$many, 'version' => 1] + $plan['layout'], 'figures' => array_map(static fn (int $n): array => [
        'id' => $id($n), 'being' => $n % 6 === 5 ? 'human' : 'ai', 'room' => $plan['seats'][$id($n)]['room'], 'seat' => $plan['seats'][$id($n)]['seat'], 'posture' => $doing[$n % 5][0], 'mark' => $doing[$n % 5][1],
    ], range(1, $many))];
}

echo json_encode($houses, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
