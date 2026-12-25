<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Office;

use App\Domain\Workforce\Office\Blueprint;
use App\Domain\Workforce\Office\HouseRule;
use App\Domain\Workforce\Office\LayoutBody;
use App\Domain\Workforce\Office\LayoutPlanner;
use App\Domain\Workforce\Office\LayoutRules;
use App\Domain\Workforce\Office\Needs;
use App\Domain\Workforce\Office\Occupant;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What can be built is one law, read by the server and by the engine that draws: `resources/js/office/rules.test.mjs` reads the same file. */
final class LayoutRulesTest extends TestCase
{
    #[Test]
    public function the_server_says_of_each_case_what_the_engine_says(): void
    {
        ['layout' => $layout, 'cases' => $cases] = json_decode((string) file_get_contents(base_path('tests/fixtures/office-layouts.json')), true, flags: JSON_THROW_ON_ERROR);
        $codes = [];

        foreach ($cases as $case) {
            $changed = $layout;

            foreach ($case['set'] ?? [] as $path => $value) {
                data_set($changed, $path, $value);
            }

            foreach ($case['drop'] ?? [] as $path) {
                data_forget($changed, $path);
                data_set($changed, $list = substr($path, 0, (int) strrpos($path, '.')), array_values(data_get($changed, $list)));
            }

            $this->assertSame($case['lines'], LayoutRules::problems($changed), $case['name']);
            $this->assertSame($case['codes'], array_values(array_unique(array_column($pieces = LayoutRules::pieces($changed), 'code'))), $case['name']);
            $this->assertCount(count($case['lines']), $pieces);
            $codes = [...$codes, ...$case['codes']];
        }

        // Every code has a sentence, and nearly every one a case.
        foreach (array_unique($codes) as $code) {
            $this->assertNotSame('workforce_provision.rules.'.$code, __('workforce_provision.rules.'.$code));
        }

        $this->assertGreaterThanOrEqual(12, count(array_unique($codes)));
    }

    #[Test]
    public function offices_of_every_size_after_many_acts_are_right_by_both_and_nobody_is_moved_who_need_not(): void
    {
        $layouts = [];

        foreach ([3 => 8, 11 => 40, 23 => 120, 42 => 300] as $seed => $most) {
            mt_srand($seed);
            $departments = array_map(static fn (int $n): array => ['id' => $n, 'trade' => ['direction', 'finance', 'law', 'marketing', 'people', 'audit'][$n - 1] ?? 'people', 'open' => true, 'parent' => null], range(1, 9));
            $who = [];
            [$stands, $n, $earlier] = [null, 0, []];

            for ($act = 0; $act < 50; $act++) {
                $concerned = [];
                $wentBack = false;

                if ($act % 12 === 7) {
                    // A department is closed, and whoever worked there goes to the next one.
                    $closed = mt_rand(1, 8);
                    $departments[$closed - 1]['open'] = false;
                    $departments[$closed]['open'] = true;
                    $concerned = array_keys($who, $closed, true);
                    $who = array_map(static fn (int $one): int => $one === $closed ? $closed + 1 : $one, $who);
                } elseif ($act % 12 === 10) {
                    // Somebody keeps a room or a whole floor by hand, or everything goes by itself again.
                    $floor = mt_rand(0, count($stands['layout']['floors']) - 1);
                    $stands['layout']['floors'][$floor]['rooms'][0]['hand'] = true;

                    if ($act === 34) {
                        $stands['layout']['floors'][$floor]['hand'] = true;
                    }
                } elseif ($act % 12 === 11) {
                    $stands['layout'] = $earlier[array_rand($earlier)];
                    $wentBack = true;
                }

                $isOpen = static fn (int $one): int => $departments[$one - 1]['open'] ? $one : (int) array_find_key($departments, static fn (array $any): bool => $any['open']) + 1;

                // First everybody at once, then one act after the other.
                for ($come = $act === 0 ? $most - 10 : mt_rand(0, (int) (count($who) < 300)); $come > 0; $come--) {
                    $who['d'.(++$n)] = $isOpen(mt_rand(1, 9));
                    $concerned[] = 'd'.$n;
                }

                if ($act > 0 && $who !== [] && mt_rand(0, 2) === 0) {
                    unset($who[array_rand($who)]);
                } elseif ($act > 0 && $who !== [] && mt_rand(0, 3) === 0) {
                    $who[$concerned[] = array_rand($who)] = $isOpen(mt_rand(1, 9));
                }

                $needs = new Needs($departments, array_map(static fn (string $key, int $department): Occupant => new Occupant($key, $department, $department === 6 ? Occupant::AUDITOR : Occupant::MEMBER), array_keys($who), $who), '2027-08-0'.(1 + intdiv($act, 10)));
                $plan = LayoutPlanner::plan($needs, $stands);

                $this->assertEqualsCanonicalizing(array_keys($who), array_keys($plan['seats']));
                $this->assertCount(count($who), array_unique(array_column($plan['seats'], 'seat')));
                $this->assertEquals([$plan['layout'], $plan['seats']], [($again = LayoutPlanner::plan($needs, $plan))['layout'], $again['seats']], 'The same is not answered twice.');

                foreach ($wentBack ? [] : $stands['seats'] ?? [] as $key => $seat) {
                    if (isset($who[$key]) && ! in_array($key, $concerned, true)) {
                        $this->assertSame($seat['seat'], $plan['seats'][$key]['seat'], "{$key} was moved without a reason.");
                    }
                }

                $stands = $plan;
                $earlier[] = $plan['layout'];

                if ($act % 10 === 9) {
                    $this->assertSame([], LayoutRules::problems($plan['layout']), "Seed {$seed}, act {$act}.");
                }
            }

            $this->assertSame([], LayoutRules::problems($stands['layout']));
            $layouts[] = $stands['layout'];
        }

        // The engine that draws them says the same.
        $file = tempnam(sys_get_temp_dir(), 'layouts');
        file_put_contents($file, json_encode($layouts, JSON_THROW_ON_ERROR));
        $script = 'import {readFileSync} from "node:fs"; import {problemsOfLayout} from '.json_encode('file://'.resource_path('js/office/plan.js')).'; console.log(JSON.stringify(JSON.parse(readFileSync(process.argv[1],"utf8")).map(problemsOfLayout)));';
        $said = shell_exec('node --input-type=module -e '.escapeshellarg($script).' '.escapeshellarg($file));
        unlink($file);
        $this->assertSame(array_fill(0, count($layouts), []), json_decode((string) $said, true));
    }

    #[Test]
    public function a_house_is_laid_the_same_to_the_centimetre_on_both_sides(): void
    {
        $room = static fn (string $id, string $set, string $trade): array => ['id' => $id, 'set' => $set, 'trade' => $trade];
        $floors = [
            ['id' => 'f1', 'back' => [$room('r1', 'dept_3', 'strategy'), $room('r2', 'dept_1', 'finance'), $room('r3', 'dept_4', 'law')], 'west' => $room('r4', 'dept_2', 'marketing'), 'left' => $room('r5', 'executive', 'direction'), 'right' => $room('r6', 'reception', 'direction')],
            ['id' => 'f2', 'back' => [$room('r7', 'dept_8', 'commerce'), $room('r8', 'audit_2', 'audit')], 'east' => $room('r9', 'executive_small', 'finance'), 'left' => $room('r10', 'dept_4', 'data'), 'right' => $room('r11', 'dept_3', 'products')],
        ];

        foreach (['lantern_6', 'lantern_10', 'lantern_14'] as $lantern) {
            $measures = HouseRule::measures($lantern, $floors);
            $here = array_map(static fn (array $floor, int $n): array => HouseRule::floor($floor, $n === 0, $measures), $floors, array_keys($floors));
            $script = 'import {layHouse} from '.json_encode('file://'.resource_path('js/office/samples.js')).'; console.log(JSON.stringify(layHouse(JSON.parse(process.argv[1])).floors));';
            $there = json_decode((string) shell_exec('node --input-type=module -e '.escapeshellarg($script).' '.escapeshellarg((string) json_encode(['id' => 'h', 'lantern' => $lantern, 'floors' => $floors]))), true, flags: JSON_THROW_ON_ERROR);

            foreach ($there as $n => $floor) {
                $this->assertEquals([$floor['width'], $floor['depth'], $floor['cut']], [$here[$n]['width'], $here[$n]['depth'], $here[$n]['cut']], $lantern);
                $this->assertEqualsWithDelta($this->standing($floor), $this->standing($here[$n]), 0.0101, $lantern);
            }
        }
    }

    /**
     * Every room with its walls and doors and every piece with its place, by their names.
     *
     * @param  array<string, mixed>  $floor
     * @return array<string, array<string, mixed>>
     */
    private function standing(array $floor): array
    {
        $all = ['between' => array_column($floor['pieces'], null, 'id')];

        foreach ($floor['rooms'] as $room) {
            $pieces = array_column($room['pieces'], null, 'id');
            ksort($pieces);
            $all[$room['id']] = ['at' => [$room['x'], $room['z'], $room['w'], $room['d']], 'door' => $room['doors'][0]['at'] ?? null, 'side' => $room['doors'][0]['side'] ?? null, 'pieces' => $pieces];
        }

        ksort($all);

        return $all;
    }

    #[Test]
    public function a_house_for_three_hundred_is_planned_in_a_fifth_of_a_second(): void
    {
        $departments = array_map(static fn (int $n): array => ['id' => $n, 'trade' => 'finance', 'open' => true, 'parent' => null], range(1, 12));
        $needs = static fn (int $many): Needs => new Needs($departments, array_map(static fn (int $n): Occupant => new Occupant('d'.$n, 1 + $n % 12, Occupant::MEMBER), range(1, $many)), '2027-08-01');
        $stands = LayoutPlanner::plan($needs(299), null);
        $quickest = PHP_INT_MAX;

        for ($try = 0; $try < 5; $try++) {
            $from = hrtime(true);
            $plan = LayoutPlanner::plan($needs(300), $stands);
            $quickest = min($quickest, hrtime(true) - $from);
        }

        $this->assertCount(300, $plan['seats']);
        $this->assertLessThan(200, intdiv($quickest, 1_000_000));
    }

    #[Test]
    public function beyond_the_house_it_says_so_and_seats_the_others(): void
    {
        $needs = new Needs([['id' => 1, 'trade' => 'finance', 'open' => true, 'parent' => null]], array_map(static fn (int $n): Occupant => new Occupant('d'.$n, 1, Occupant::MEMBER), range(1, 320)), '2027-08-01');
        $plan = LayoutPlanner::plan($needs, null);

        $this->assertNotSame([], $plan['without']);
        $this->assertLessThanOrEqual(LayoutPlanner::PLACES, count($plan['seats']));
        $this->assertSame(320, count($plan['seats']) + count($plan['without']));
        $this->assertContains('too_many_for_a_house', array_column($plan['told'], 'what'));
        $this->assertSame([], LayoutRules::problems($plan['layout']));
    }

    #[Test]
    public function in_a_full_house_whoever_has_a_desk_keeps_it_and_whoever_comes_last_finds_none(): void
    {
        $colleagues = array_map(static fn (int $n): Occupant => new Occupant('u'.$n, 1 + $n % 12), range(1, 11));
        $needs = static fn (array $employees): Needs => new Needs(array_map(static fn (int $n): array => ['id' => $n, 'trade' => 'finance', 'open' => true, 'parent' => null], range(1, 12)),
            [...array_map(static fn (int $n): Occupant => new Occupant('d'.$n, 1 + $n % 12), $employees), ...$colleagues], '2027-08-01');
        $full = LayoutPlanner::plan($needs(range(2, 290)), null);
        $this->assertCount(300, $full['seats']);

        // One with the lowest number and one with the highest: both are named before the colleagues.
        $plan = LayoutPlanner::plan($needs(range(1, 291)), $full);
        $this->assertSame(['d1', 'd291'], $plan['without']);
        $desk = static fn (array $seat): string => $seat['seat'];
        $this->assertEquals(array_map($desk, $full['seats']), array_map($desk, $plan['seats']));
    }

    #[Test]
    public function whatever_is_kept_by_hand_and_given_back_everybody_sits_at_a_desk_of_the_house_and_it_can_be_built(): void
    {
        foreach ([5, 7, 21, 34] as $seed) {
            mt_srand($seed * 7919);
            $departments = array_map(static fn (int $n, string $trade): array => ['id' => $n, 'trade' => $trade, 'open' => true, 'parent' => null], range(1, 5), ['finance', 'law', 'marketing', 'data', 'operations']);
            $who = [];
            $stands = null;

            for ($act = 0; $act < 45; $act++) {
                $before = $stands['seats'] ?? [];
                $marked = $stands !== null && mt_rand(0, 2) === 0;

                if ($marked) {
                    $floor = $stands['layout']['floors'][array_rand($stands['layout']['floors'])];
                    $room = $floor['rooms'][array_rand($floor['rooms'])]['id'];
                    [$scope, $id] = [['office', null], ['floor', $floor['id']], ['room', $room]][mt_rand(0, 2)];
                    [$stands['layout'], $problems] = LayoutBody::marked($stands['layout'], $scope, $id, (bool) mt_rand(0, 1));
                    $this->assertSame([], $problems);
                } else {
                    for ($come = mt_rand(1, 4); $come > 0; $come--) {
                        $who[] = new Occupant('d'.(count($who) + 1), mt_rand(1, 5));
                    }
                }

                $stands = LayoutPlanner::plan(new Needs($departments, $who, '2027-08-01'), $stands);
                $desks = [];

                foreach (array_merge(...array_column($stands['layout']['floors'], 'rooms')) as $room) {
                    $desks += array_fill_keys(Blueprint::desksIn($room['pieces']), $room['id']);
                }

                $this->assertCount(count($who), $stands['seats']);
                $this->assertCount(count($who), array_unique(array_column($stands['seats'], 'seat')));

                foreach ($stands['seats'] as $key => $seat) {
                    $this->assertSame($seat['room'], $desks[$seat['seat']] ?? null, "Seed {$seed}, act {$act}: {$key} sits at a desk that is not there.");

                    if (! $marked && isset($before[$key])) {
                        $this->assertSame($before[$key]['seat'], $seat['seat'], "Seed {$seed}, act {$act}: {$key} was moved without a reason.");
                    }
                }

                $this->assertSame([], LayoutRules::problems($stands['layout']), "Seed {$seed}, act {$act}.");
            }
        }
    }

    #[Test]
    public function a_room_kept_by_hand_stands_to_the_centimetre_while_the_office_grows(): void
    {
        $departments = array_map(static fn (int $n): array => ['id' => $n, 'trade' => 'finance', 'open' => true, 'parent' => null], range(1, 5));
        $needs = static fn (int $many): Needs => new Needs($departments, array_map(static fn (int $n): Occupant => new Occupant('d'.$n, 1 + $n % 5, Occupant::MEMBER), range(1, $many)), '2027-08-01');
        $stands = LayoutPlanner::plan($needs(12), null);
        $stands['layout']['floors'][0]['rooms'][0]['hand'] = true;
        $stands['layout']['floors'][0]['rooms'][0]['pieces'][] = ['id' => 'mine', 'kind' => 'picture', 'x' => ($room = $stands['layout']['floors'][0]['rooms'][0])['x'] + 0.6, 'z' => $room['z'] + 0.09];
        $kept = $stands['layout']['floors'][0]['rooms'][0];
        $measures = static fn (array $one): array => array_intersect_key($one, array_flip(['id', 'x', 'z', 'w', 'd', 'hand']));

        foreach ([20, 60, 140] as $many) {
            $stands = LayoutPlanner::plan($needs($many), $stands);
            $found = array_find($stands['layout']['floors'][0]['rooms'], static fn (array $one): bool => $one['id'] === $kept['id']);
            $this->assertEquals($measures($kept), $measures($found));
            // Everything stands where it was put. A desk may be added where it fits, and nothing else.
            $this->assertEquals($kept['pieces'], array_slice($found['pieces'], 0, count($kept['pieces'])));
            $this->assertSame([], array_diff(array_column(array_slice($found['pieces'], count($kept['pieces'])), 'kind'), ['desk']));
            $this->assertCount($many, $stands['seats']);
        }
    }
}
