<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Office;

use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Office\Blueprint;
use App\Domain\Workforce\Office\LayoutBody;
use App\Domain\Workforce\Office\LayoutPlanner;
use App\Domain\Workforce\Office\LayoutRules;
use App\Domain\Workforce\Office\Needs;
use App\Domain\Workforce\Office\Occupant;
use App\Models\WorkforceDeployment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/**
 * Offices nobody has thought of. Three hundred made-up lives of an office, each from its own number and so the same at
 * every run: 263 with nobody to 30 people, 30 with up to 90, 7 with up to 300; twelve steps each, eight for the largest.
 * Between two steps lie one to forty days, so that rooms and floors that stood empty are given back. A step hires, lets
 * go, moves or promotes some, empties the house, closes a department or opens one, keeps the office, a floor or a room by
 * hand and gives it back, moves furniture by hand, or puts a chosen desk aside for somebody. After every step the whole
 * house is looked at, and at the end of each life the engine that draws looks at it too:
 * `resources/js/office/lives.test.mjs` walks through houses like these.
 */
final class AnyOfficeInAnyOrderTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private const TRADES = ['direction', 'finance', 'law', 'marketing', 'people', 'audit', 'data', 'operations', 'commerce'];

    /** @var array<string, int> what was tried, and how often */
    private array $tried = [];

    #[Test]
    public function after_every_step_everybody_has_one_place_that_can_be_reached_and_what_was_put_by_hand_stands(): void
    {
        $last = [];

        for ($life = 1; $life <= 300; $life++) {
            $last[] = $this->live($life, match (true) {
                $life % 40 === 0 => 300,
                $life % 8 === 0 => 90,
                default => 30,
            });
        }

        $this->assertSame([], array_filter($this->saidByTheEngine($last)), 'The engine finds a fault where the server finds none.');

        // Everything was tried, and not once only.
        foreach (['hire', 'let_go', 'move', 'promote', 'everybody_leaves', 'close', 'open', 'keep', 'give_back', 'furniture', 'desk', 'floor_more', 'floor_less', 'nobody', 'more_than_200'] as $what) {
            $this->assertGreaterThanOrEqual(5, $this->tried[$what] ?? 0, "{$what} was hardly tried: ".json_encode($this->tried));
        }
    }

    #[Test]
    public function the_house_of_a_group_and_those_of_its_companies_live_beside_each_other(): void
    {
        $this->openTheOffices();
        $random = new Randomizer(new Mt19937(2712));
        $offices = [$this->groupOffice, $this->oursOffice, $this->theirsOffice];
        $there = [[], [], []];

        for ($step = 0; $step < 36; $step++) {
            $n = $step % 3;
            $before = $this->pastTheDoors(fn (): array => array_map($this->seatsOf(...), $offices));

            if ($there[$n] !== [] && $random->getInt(0, 3) === 0) {
                $gone = array_splice($there[$n], $random->getInt(0, count($there[$n]) - 1), 1)[0];
                $this->pastTheDoors(function () use ($gone, $offices, $n): void {
                    $gone->forceFill(['state' => WorkforceDeployment::RETIRED])->save();
                    app(Seats::class)->settle($offices[$n], 'somebody_left');
                });
            } else {
                $there[$n][] = $this->employ($offices[$n]);
                $this->pastTheDoors(fn () => app(Seats::class)->settle($offices[$n], 'somebody_came'));
            }

            foreach ($offices as $k => $office) {
                $house = $this->pastTheDoors(fn (): array => app(Seats::class)->of($office));
                $this->assertEqualsCanonicalizing(array_map(static fn (WorkforceDeployment $one): int => $one->id, $there[$k]), array_column($house['seats'], 'deployment'), "Step {$step}, office {$k}.");
                $this->assertCount(count($there[$k]), array_unique(array_column($house['seats'], 'seat')));
                $this->assertSame([], LayoutRules::problems($house['layout']));

                if ($k !== $n) {
                    $this->assertEquals($before[$k], $this->pastTheDoors(fn (): array => $this->seatsOf($office)), 'What happens in one house moves nobody in another.');
                }
            }
        }

        $this->assertGreaterThan(9, array_sum(array_map(count(...), $there)));
    }

    /** @return array<int, string> */
    private function seatsOf(mixed $office): array
    {
        return array_column(app(Seats::class)->of($office)['seats'], 'seat', 'deployment');
    }

    /** @return array<string, mixed> the layout at the end */
    private function live(int $life, int $most): array
    {
        $random = new Randomizer(new Mt19937($life));
        $chance = static fn (int $of): bool => $random->getInt(1, $of) === 1;
        $one = static fn (array $of): mixed => $of[$random->pickArrayKeys($of, 1)[0]];
        $departments = array_map(static fn (string $trade, int $n): array => ['id' => $n + 1, 'trade' => $trade, 'open' => $n < 4, 'parent' => null], self::TRADES, array_keys(self::TRADES));
        /** @var array<string, array{0: int|null, 1: string}> $who */
        $who = [];
        $next = 0;
        $stands = null;
        $day = '2027-08-01';

        for ($step = 0; $step < ($most === 300 ? 8 : 12); $step++) {
            $at = "Life {$life}, step {$step}";
            $open = array_column(array_filter($departments, static fn (array $d): bool => $d['open']), 'id');
            // Whoever may sit elsewhere after this step: those it is about. Null: a room was given back, and all may.
            $concerned = [];
            $what = $step === 0 ? 'hire' : $one(['hire', 'hire', 'let_go', 'let_go', 'move', 'promote', 'close', 'open', 'keep', 'keep', 'give_back', 'furniture', 'furniture', 'desk', ...($chance(8) ? ['everybody_leaves'] : [])]);
            $some = static fn (int $part): array => $who === [] ? [] : (array) $random->pickArrayKeys($who, $random->getInt(1, max(1, intdiv(count($who), $part))));

            switch ($what) {
                case 'hire':
                    for ($come = $random->getInt($step === 0 ? 0 : 1, max(1, intdiv($most, $step === 0 ? 1 : 4))); $come > 0 && count($who) < $most; $come--) {
                        $who['d'.(++$next)] = $chance(20) ? [null, Occupant::SHARED] : [$one($open), $one([...array_fill(0, 12, Occupant::MEMBER), Occupant::LEADS, Occupant::OFFICER])];
                    }
                    break;
                case 'let_go':
                    $who = array_diff_key($who, array_flip($some(3)));
                    break;
                case 'everybody_leaves':
                    $who = [];
                    break;
                case 'move':
                    foreach ($concerned = $some(4) as $key) {
                        $who[$key] = [$one($open), $who[$key][1] === Occupant::SHARED ? Occupant::MEMBER : $who[$key][1]];
                    }
                    break;
                case 'promote':
                    foreach ($concerned = $some(8) as $key) {
                        $who[$key][1] = $who[$key][0] === null ? Occupant::SHARED : $one([Occupant::LEADS, Occupant::OFFICER, Occupant::DIRECTION, Occupant::AUDITOR]);
                    }
                    break;
                case 'close':
                    if (count($open) < 2) {
                        break;
                    }
                    $departments[($closed = $one($open)) - 1]['open'] = false;
                    $left = array_values(array_diff($open, [$closed]));
                    $concerned = array_keys(array_filter($who, static fn (array $sits): bool => $sits[0] === $closed));
                    foreach ($concerned as $key) {
                        $who[$key][0] = $one($left);
                    }
                    break;
                case 'open':
                    $departments[$random->getInt(0, 8)]['open'] = true;
                    break;
                case 'keep':
                case 'give_back':
                    $floor = $one($stands['layout']['floors']);
                    [$scope, $id] = $one([['office', null], ['floor', $floor['id']], ['room', $one($floor['rooms'])['id']], ['room', $one($floor['rooms'])['id']]]);
                    [$stands['layout'], $problems] = LayoutBody::marked($stands['layout'], $scope, $id, $what === 'keep');
                    $this->assertSame([], $problems, $at);
                    $concerned = $what === 'keep' ? [] : null;
                    break;
                case 'furniture':
                    $stands['layout'] = $this->pushed($stands['layout'], $random) ?? $stands['layout'];
                    break;
                case 'desk':
                    if ($who !== []) {
                        $stands['seats'][$random->pickArrayKeys($who, 1)[0]]['hand'] = true;
                    }
                    break;
            }

            $this->tried[$what] = ($this->tried[$what] ?? 0) + 1;
            $before = $stands;
            $needs = new Needs($departments, array_map(static fn (string $key, array $sits): Occupant => new Occupant($key, $sits[0], $sits[1]), array_keys($who), $who), $day = date('Y-m-d', strtotime($day.' +'.$random->getInt(1, 40).' days')));
            $stands = LayoutPlanner::plan($needs, $stands);
            $this->look($at.' ('.$what.')', array_keys($who), $before, $stands, $concerned);
            $this->tried['nobody'] = ($this->tried['nobody'] ?? 0) + (int) ($who === []);
            $this->tried['more_than_200'] = ($this->tried['more_than_200'] ?? 0) + (int) (count($who) > 200);

            if ($before !== null) {
                $floors = count($stands['layout']['floors']) <=> count($before['layout']['floors']);
                $this->tried['floor_more'] = ($this->tried['floor_more'] ?? 0) + (int) ($floors > 0);
                $this->tried['floor_less'] = ($this->tried['floor_less'] ?? 0) + (int) ($floors < 0);
            }
        }

        // Asked twice for the same, it says the same: from the same house before, and from the one that came of it.
        foreach ([$before, $stands] as $from) {
            $again = LayoutPlanner::plan($needs, $from);
            $this->assertEquals([$stands['layout'], $stands['seats']], [$again['layout'], $again['seats']], "Life {$life}: not the same answer twice.");
        }

        return $stands['layout'];
    }

    /**
     * @param  list<string>  $who
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $now
     * @param  list<string>|null  $concerned
     */
    private function look(string $at, array $who, ?array $before, array $now, ?array $concerned): void
    {
        // Nobody is there who was not given; whoever finds no desk is named, and only in a house that is full.
        $this->assertEqualsCanonicalizing($who, [...array_keys($now['seats']), ...$now['without']], $at);

        if ($now['without'] !== []) {
            $this->assertContains('too_many_for_a_house', array_column($now['told'], 'what'), $at);
        }

        // Nothing stands in a wall or in anything else, and every place is reached on foot from the entrance or the lift.
        $this->assertSame([], LayoutRules::problems($now['layout']), $at);

        // One desk each, and no desk twice.
        $desks = $rooms = [];

        foreach (array_merge(...array_column($now['layout']['floors'], 'rooms')) as $room) {
            $rooms[$room['id']] = $room;
            $desks += array_fill_keys(Blueprint::desksIn($room['pieces']), $room['id']);
        }

        $this->assertCount(count($now['seats']), array_unique(array_column($now['seats'], 'seat')), $at);

        foreach ($now['seats'] as $key => $seat) {
            $this->assertSame($seat['room'], $desks[$seat['seat']] ?? null, "{$at}: {$key} sits at a desk that is not there.");

            if ($concerned !== null && isset($before['seats'][$key]['seat']) && ! in_array($key, $concerned, true)) {
                $this->assertSame($before['seats'][$key]['seat'], $seat['seat'], "{$at}: {$key} was moved without a reason.");
            }
        }

        // What is kept by hand stands to the centimetre with all that was in it; only a desk may have been added.
        foreach ($before['layout']['floors'] ?? [] as $floor) {
            foreach ($floor['rooms'] as $room) {
                // A floor the office opened for itself in a house that is kept by hand is still laid by the office.
                if (! (($room['hand'] ?? false) || ($floor['hand'] ?? false) || (($before['layout']['hand'] ?? false) && ! ($floor['auto'] ?? false)))) {
                    continue;
                }

                $this->assertArrayHasKey($room['id'], $rooms, "{$at}: a room kept by hand is gone.");
                $same = static fn (array $one): array => array_intersect_key($one, array_flip(['x', 'z', 'w', 'd', 'doors', 'walls']));
                $this->assertEquals($same($room), $same($rooms[$room['id']]), "{$at}: a room kept by hand has moved.");
                $this->assertEquals($room['pieces'], array_slice($rooms[$room['id']]['pieces'], 0, count($room['pieces'])), "{$at}: something moved in a room kept by hand.");
                $this->assertSame([], array_diff(array_column(array_slice($rooms[$room['id']]['pieces'], count($room['pieces'])), 'kind'), ['desk']), $at);
            }
        }
    }

    /**
     * Something in a room is pushed as a hand does it, and the room is kept: only where the law allows it, as when a draft is published.
     *
     * @param  array<string, mixed>  $layout
     * @return array<string, mixed>|null
     */
    private function pushed(array $layout, Randomizer $random): ?array
    {
        for ($try = 0; $try < 6; $try++) {
            $f = $random->getInt(0, count($layout['floors']) - 1);
            $r = $random->getInt(0, count($layout['floors'][$f]['rooms']) - 1);
            $p = $random->getInt(0, max(0, count($layout['floors'][$f]['rooms'][$r]['pieces']) - 1));

            if (! isset($layout['floors'][$f]['rooms'][$r]['pieces'][$p])) {
                continue;
            }

            $next = $layout;
            $next['floors'][$f]['rooms'][$r]['pieces'][$p]['x'] = round($next['floors'][$f]['rooms'][$r]['pieces'][$p]['x'] + $random->getInt(-6, 6) / 10, 2);
            $next['floors'][$f]['rooms'][$r]['pieces'][$p]['z'] = round($next['floors'][$f]['rooms'][$r]['pieces'][$p]['z'] + $random->getInt(-6, 6) / 10, 2);
            $next['floors'][$f]['rooms'][$r]['hand'] = true;

            if (LayoutRules::problems($next) === []) {
                return $next;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $layouts
     * @return list<list<string>>
     */
    private function saidByTheEngine(array $layouts): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'lives');
        file_put_contents($file, json_encode($layouts, JSON_THROW_ON_ERROR));
        $script = 'import {readFileSync} from "node:fs"; import {problemsOfLayout} from '.json_encode('file://'.resource_path('js/office/plan.js')).'; console.log(JSON.stringify(JSON.parse(readFileSync(process.argv[1],"utf8")).map((l) => problemsOfLayout(l))));';
        $said = shell_exec('node --input-type=module -e '.escapeshellarg($script).' '.escapeshellarg($file));
        unlink($file);

        return json_decode((string) $said, true, flags: JSON_THROW_ON_ERROR);
    }
}
