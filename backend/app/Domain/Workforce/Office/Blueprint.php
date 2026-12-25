<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/**
 * A house while it is planned: which room of which set stands in which place of which floor. It lets happen only what
 * can be laid by {@see HouseRule}, and writes the whole layout at the end.
 *
 * What is kept by hand is taken over as it stands. A floor with something of that kind keeps its walls: its rooms
 * change only within them, and only a place beside the lantern or at the front that is empty is filled, where what is
 * laid there stands in nobody's way. As long as one floor keeps its walls, the whole house keeps its measures.
 */
final class Blueprint
{
    /** So many people a floor has before the next begins, and at most when the house is full. */
    private const CROWDED = 34;

    /** A set wider than this belongs in the back row. */
    private const WING = 6.4;

    /** Rooms people have desks in. */
    private const DESKS_IN = ['department', 'own', 'shared', 'other'];

    /** Whether there is no place left by the rule, so that more is allowed. */
    public bool $pressed = false;

    private bool $hand;

    private string $lantern;

    /** @var array{lantern: string, width: float, depth: float, side: float}|null the measures of a house that keeps its own */
    private ?array $kept = null;

    /** @var list<array{id: string, hand: bool, auto: bool, slots: array<string, string>, back: list<string>, others: list<string>, stands: array<string, mixed>|null}> */
    private array $floors = [];

    /** @var array<string, array{id: string, set: string|null, trade: string|null, for: string, department: int|null, hand: bool, names: array<string, string>|null, relay: bool, stands: array<string, mixed>|null}> */
    private array $rooms = [];

    /** @var array{room: int, floor: int} */
    private array $next = ['room' => 1, 'floor' => 1];

    /** @var array<string, mixed> */
    private array $character;

    /** @var array<string, list<string>> */
    private array $desks = [];

    /** @param  array<string, mixed>|null  $layout  as this class wrote it, or somebody arranged it */
    public function __construct(?array $layout)
    {
        $this->hand = $layout['hand'] ?? false;
        $this->character = $layout['character'] ?? [];
        $this->lantern = $layout['house']['lantern'] ?? 'lantern_6';
        $this->next = $layout['next'] ?? $this->next;

        foreach ($layout['floors'] ?? [] as $floor) {
            $own = ['id' => $floor['id'], 'hand' => $floor['hand'] ?? false, 'auto' => $floor['auto'] ?? false, 'slots' => [], 'back' => [], 'others' => [], 'stands' => $floor];

            foreach ($floor['rooms'] as $room) {
                $slot = $room['slot'] ?? null;
                $this->rooms[$room['id']] = [
                    'id' => $room['id'], 'set' => $room['set'] ?? null, 'trade' => $room['trade'] ?? null, 'for' => $room['for'] ?? 'other', 'department' => $room['department'] ?? null,
                    'hand' => $room['hand'] ?? false, 'names' => $room['names'] ?? null,
                    // One that was given back to the office is laid anew.
                    'relay' => $room['relay'] ?? false, 'stands' => $room,
                ];

                if ($slot === 'back') {
                    $own['back'][] = $room['id'];
                } elseif (in_array($slot, HouseRule::WINGS, true) && ! isset($own['slots'][$slot])) {
                    $own['slots'][$slot] = $room['id'];
                } else {
                    $own['others'][] = $room['id'];
                }
            }

            $this->floors[] = $own;
        }

        if ($this->floors === []) {
            $this->addFloor(0);
        } elseif (array_any(array_keys($this->floors), $this->keepsItsWalls(...))) {
            $this->kept = $layout['house'];
        }
    }

    /** The lantern for so many people. It grows with the house and does not shrink. */
    public function meetFor(int $people): void
    {
        $sets = ['lantern_6', 'lantern_10', 'lantern_14'];
        $wanted = max(array_search($this->lantern, $sets, true), $people <= 8 ? 0 : ($people <= 30 ? 1 : 2));

        if ($this->kept === null) {
            for ($before = $this->lantern; $sets[$wanted] !== $before; $wanted--) {
                $this->lantern = $sets[$wanted];

                if ($this->stands()) {
                    return;
                }
            }

            $this->lantern = $before;
        }
    }

    public function bound(): int
    {
        return $this->pressed ? self::CROWDED : Catalogue::house()['people'];
    }

    /** @return array<string, mixed>|null */
    public function room(string $id): ?array
    {
        return $this->rooms[$id] ?? null;
    }

    /** @return list<string> */
    public function roomIds(): array
    {
        return array_map(strval(...), array_keys($this->rooms));
    }

    /** @return list<string> the rooms of a department, a room apart in it, or the shared ones */
    public function roomsOf(string $home): array
    {
        return array_values(array_filter($this->roomIds(), fn (string $id): bool => self::home($this->rooms[$id]) === $home));
    }

    /** @return list<string> */
    public function homesOn(string $floor): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $id): ?string => self::home($this->rooms[$id]), $this->roomsOn($floor)))));
    }

    /** @return list<string> */
    public function floorIds(): array
    {
        return array_column($this->floors, 'id');
    }

    public function floorCount(): int
    {
        return count($this->floors);
    }

    /** @return list<string> the floors somebody has a room on */
    public function floorsOf(string $home): array
    {
        return array_values(array_filter($this->floorIds(), fn (string $id): bool => in_array($home, $this->homesOn($id), true)));
    }

    /** @return list<string> */
    public function roomsOn(string $floor): array
    {
        $own = $this->floors[$this->index($floor)];

        return [...$own['back'], ...array_values($own['slots']), ...$own['others']];
    }

    public function floorOf(string $room): string
    {
        return (string) array_find($this->floorIds(), fn (string $floor): bool => in_array($room, $this->roomsOn($floor), true));
    }

    /** Whether nobody but a person changes this room. */
    public function isByHand(string $room): bool
    {
        return $this->rooms[$room]['hand'] || $this->isFloorByHand($this->index($this->floorOf($room)));
    }

    public function isDirectionOnTop(): bool
    {
        $top = $this->floors[array_key_last($this->floors)];

        return count($this->floors) > 1 && array_any($this->roomsOn($top['id']), fn (string $id): bool => $this->isOfTheDirection($id));
    }

    /** @return list<string> the desks of a room, in their order */
    public function desks(string $id): array
    {
        $room = $this->rooms[$id];

        if (! in_array($room['for'], self::DESKS_IN, true)) {
            return [];
        }

        return $this->desks[$id] ??= self::desksIn($this->pieces($id));
    }

    /** Whether somebody can go on sitting there: also at a desk they were put at by hand, such as that of the reception. */
    public function hasDesk(string $room, string $desk): bool
    {
        return in_array($desk, $this->desks($room), true) || in_array($desk, self::desksIn($this->pieces($room)), true);
    }

    /** Whether a desk was added to those of the set of its room, so that it goes when the room becomes another set. */
    public function isAdded(string $room, string $desk): bool
    {
        return ! in_array($desk, self::desksIn($this->ofItsSet($room)), true);
    }

    /** @return array<string, mixed>|null */
    public function roomOfDesk(string $desk): ?array
    {
        return array_find($this->rooms, fn (array $room): bool => in_array($desk, $this->desks($room['id']), true));
    }

    /** The room is that of another department from now on. Its desks stay as they are. */
    public function giveTo(string $id, int $department, string $trade): void
    {
        $this->rooms[$id] = ['department' => $department, 'trade' => $trade, 'names' => null] + $this->rooms[$id];
        unset($this->desks[$id]);
    }

    public function turnInto(string $id, string $set): bool
    {
        $before = $this->rooms[$id];
        $n = $this->index($this->floorOf($id));
        $slot = array_search($id, $this->floors[$n]['slots'], true);

        if ($this->isByHand($id) || ($slot === false && ! in_array($id, $this->floors[$n]['back'], true))) {
            return false;
        }

        if ($this->keepsItsWalls($n) && $before['stands'] !== null && (Catalogue::set($set)['w'] > $before['stands']['w'] + 0.001 || Catalogue::set($set)['d'] > $before['stands']['d'] + 0.001)) {
            return false;
        }

        $this->rooms[$id]['set'] = $set;

        if (! $this->stands() || ! $this->isInNobodysWay($n)) {
            $this->rooms[$id] = $before;

            return false;
        }

        unset($this->desks[$id]);

        return true;
    }

    /**
     * A new room for so many, in the first place of the floor where its smallest set can stand.
     *
     * @param  array{trade: string, for: string, department: int|null}  $as
     */
    public function put(string $floor, string $family, int $many, array $as): ?string
    {
        $set = Catalogue::setFor($family, $many);
        $isWide = Catalogue::set($set)['w'] > self::WING;
        $n = $this->index($floor);
        $back = count($this->floors[$n]['back']);
        // From the street one sees who works at the front: above the ground those places are filled first. Audit sits further inside.
        $ways = match (true) {
            $family === 'audit' && $back > 1 => $n === 0 ? ['left', 'east', 'west', 'back'] : ['east', 'west', 'back', 'left', 'right'],
            $n === 0 => ['back', 'west', 'east', 'left'],
            $back === 0 => ['back', 'left', 'right', 'west', 'east'],
            default => ['left', 'right', 'back', 'west', 'east'],
        };

        foreach ($ways as $slot) {
            $isAtTheSide = $slot !== 'back' && $isWide;

            if ((! $isAtTheSide || ($this->pressed && in_array($slot, ['west', 'east'], true))) && ($id = $this->putAt($floor, $slot, $set, $as)) !== null) {
                return $id;
            }
        }

        return null;
    }

    /**
     * A room for one. On the ground floor at the front left, or a smaller one elsewhere; above it beside the lantern, and
     * at the front only where no other place is left.
     *
     * @param  array{trade: string, for: string, department: int|null}  $as
     */
    public function putOwn(string $floor, array $as, bool $evenElsewhere): ?string
    {
        $elsewhere = $evenElsewhere ? ['east' => 'executive_small', 'back' => 'executive_small', 'west' => 'executive_small'] : [];
        $ways = $this->index($floor) === 0 ? ['left' => 'executive'] + $elsewhere : ['east' => 'executive_small', 'west' => 'executive_small'] + $elsewhere + ['left' => 'executive'];

        foreach ($ways as $slot => $set) {
            if (($id = $this->putAt($floor, $slot, $set, $as)) !== null) {
                return $id;
            }
        }

        return null;
    }

    /**
     * One more floor: below that of the direction, or on top for it. Where there was one floor, the direction goes up
     * with its rooms as they are.
     */
    public function newFloor(bool $forTheDirection): bool
    {
        if (count($this->floors) >= LayoutPlanner::FLOORS) {
            return false;
        }

        $was = count($this->floors);
        $this->addFloor($this->isDirectionOnTop() && ! $forTheDirection ? $was - 1 : $was);

        if ($was === 1 && ! $this->keepsItsWalls(0)) {
            foreach (array_filter($this->roomsOn($this->floors[0]['id']), $this->isOfTheDirection(...)) as $id) {
                $this->carryUp($id);
            }
        }

        return true;
    }

    public function remove(string $id): bool
    {
        $n = $this->index($this->floorOf($id));

        // What the walls of a floor are made of stays where they are kept, and a floor never loses its last room.
        if ($this->isByHand($id) || ($this->keepsItsWalls($n) && in_array($id, $this->floors[$n]['back'], true)) || ($n === 0 && $this->floors[0]['back'] === [$id] && array_diff_key($this->floors[0]['slots'], ['right' => 0]) === [])) {
            return false;
        }

        $this->take($id);
        unset($this->rooms[$id], $this->desks[$id]);

        return true;
    }

    /** A desk more in a room that is kept by hand, where it stands in nobody's way. */
    public function addDesk(string $id): bool
    {
        $room = $this->rooms[$id]['stands'];
        $n = $this->index($this->floorOf($id));
        $floor = $this->floors[$n]['stands'];

        if ($room === null || $floor === null) {
            return false;
        }

        $was = count(LayoutRules::problems(['floors' => [$floor]]));
        $key = 1;

        while (array_any($room['pieces'], static fn (array $p): bool => $p['id'] === $id.'.n'.$key)) {
            $key++;
        }

        $at = array_search($id, array_column($floor['rooms'], 'id'), true);

        for ($tries = 0, $spots = $this->spots($room); $tries < 24 && $spots->valid(); $spots->next(), $tries++) {
            $more = ['pieces' => [...$room['pieces'], ['id' => $id.'.n'.$key, 'kind' => 'desk'] + $spots->current()]] + $room;
            $tried = $floor;
            $tried['rooms'][$at] = $more;

            if (count(LayoutRules::problems(['floors' => [$tried]])) <= $was) {
                $this->rooms[$id]['stands'] = $more;
                $this->floors[$n]['stands'] = $tried;
                unset($this->desks[$id]);

                return true;
            }
        }

        return false;
    }

    /** Before it is laid: each floor has two rooms at the back where the lift needs them, and none is without a room. */
    public function mend(): void
    {
        foreach (array_reverse($this->floorIds()) as $floor) {
            $n = $this->index($floor);

            if ($this->keepsItsWalls($n)) {
                continue;
            }

            while (($back = count($this->floors[$n]['back'])) === 0 || ($back === 1 && isset($this->floors[$n]['slots']['west']))) {
                $slot = array_find(['west', 'east', 'left', 'right'], fn (string $one): bool => isset($this->floors[$n]['slots'][$one]) && in_array($this->rooms[$this->floors[$n]['slots'][$one]]['for'], self::DESKS_IN, true));

                if ($slot === null) {
                    break;
                }

                $id = $this->floors[$n]['slots'][$slot];
                unset($this->floors[$n]['slots'][$slot]);
                $this->floors[$n]['back'][] = $id;

                if ($this->rooms[$id]['set'] === 'executive') {
                    $this->rooms[$id]['set'] = 'executive_small';
                    unset($this->desks[$id]);
                }
            }

            if ($this->floors[$n]['back'] !== []) {
                continue;
            }

            if ($n > 0) {
                foreach ($this->roomsOn($floor) as $id) {
                    unset($this->rooms[$id], $this->desks[$id]);
                }

                array_splice($this->floors, $n, 1);
            } else {
                $this->putAt($floor, 'back', 'shared_2', ['trade' => 'direction', 'for' => 'shared', 'department' => null]);
            }
        }
    }

    /** @return array<string, mixed> the layout as the engine takes it, each room with what it is for */
    public function layout(): array
    {
        $measures = $this->kept ?? HouseRule::measures($this->lantern, $this->spec());

        return array_filter(['hand' => $this->hand, 'character' => $this->character], static fn (mixed $one): bool => (bool) $one) + [
            'house' => $measures, 'next' => $this->next,
            'floors' => array_map(fn (int $n): array => array_filter(['hand' => $this->floors[$n]['hand'], 'auto' => $this->floors[$n]['auto'], 'names' => $this->floors[$n]['stands']['names'] ?? null])
                + ($this->keepsItsWalls($n) ? $this->asItStands($n, $measures) : $this->named(HouseRule::floor($this->specOf($n), $n === 0, $measures))), array_keys($this->floors)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $pieces
     * @return list<string>
     */
    public static function desksIn(array $pieces): array
    {
        $desks = [];

        foreach ($pieces as $piece) {
            foreach (Catalogue::furniture()[$piece['kind']]['seats'] ?? [] as $seat) {
                if ($seat['kind'] === 'work') {
                    $desks[] = $piece['id'].':'.$seat['key'];
                }
            }
        }

        return $desks;
    }

    /** @param  array<string, mixed>  $room */
    private static function home(array $room): ?string
    {
        return match ($room['for']) {
            'department' => 'department:'.$room['department'],
            'own' => 'own:'.$room['department'],
            'shared' => 'shared',
            'other' => $room['department'] === null ? null : 'department:'.$room['department'],
            default => null,
        };
    }

    /** @param  array{trade: string|null, for: string, department: int|null}  $as */
    private function putAt(string $floor, string $slot, string $set, array $as): ?string
    {
        $n = $this->index($floor);
        $own = $this->floors[$n];
        $there = $own['slots'][$slot] ?? null;
        // A lounge is there only as long as no room with desks needs its place.
        $gives = $slot === 'right' && $n > 0 && $there !== null && $this->rooms[$there]['for'] === 'rest' && ! $this->rooms[$there]['hand'];

        if ($this->isFloorByHand($n) || match ($slot) {
            'back' => count($own['back']) >= 4 || $this->keepsItsWalls($n),
            'west' => $there !== null || count($own['back']) < 2,
            'right' => $n === 0 || ($there !== null && (! $gives || $this->keepsItsWalls($n))),
            default => $there !== null,
        }) {
            return null;
        }

        $id = 'r'.$this->next['room'];
        $this->rooms[$id] = ['id' => $id, 'set' => $set] + $as + ['hand' => false, 'names' => null, 'relay' => false, 'stands' => null];

        if ($slot === 'back') {
            $this->floors[$n]['back'][] = $id;
        } else {
            $this->floors[$n]['slots'][$slot] = $id;
        }

        if (! $this->stands() || ! $this->isInNobodysWay($n)) {
            $this->floors[$n] = $own;
            unset($this->rooms[$id]);

            return null;
        }

        if ($gives) {
            unset($this->rooms[$there]);
        }

        $this->next['room']++;

        return $id;
    }

    private function addFloor(int $at): void
    {
        $id = 'f'.$this->next['floor']++;
        $rest = 'r'.$this->next['room']++;
        $this->rooms[$rest] = ['id' => $rest, 'set' => $at === 0 ? 'reception' : 'lounge', 'trade' => null, 'for' => $at === 0 ? 'welcome' : 'rest', 'department' => null, 'hand' => false, 'names' => null, 'relay' => false, 'stands' => null];
        array_splice($this->floors, $at, 0, [['id' => $id, 'hand' => false, 'auto' => $this->hand, 'slots' => ['right' => $rest], 'back' => [], 'others' => [], 'stands' => null]]);
    }

    private function carryUp(string $id): void
    {
        $from = $this->floors[0];
        $slot = array_search($id, $from['slots'], true);
        $this->take($id);
        $up = array_key_last($this->floors);

        if ($slot === false || ($slot === 'west' && count($this->floors[$up]['back']) < 2) || isset($this->floors[$up]['slots'][$slot])) {
            $this->floors[$up]['back'][] = $id;
        } else {
            $this->floors[$up]['slots'][$slot] = $id;
        }

        if (! $this->stands()) {
            $this->floors[0] = $from;
            $this->floors[$up]['back'] = array_values(array_diff($this->floors[$up]['back'], [$id]));
            $this->floors[$up]['slots'] = array_diff($this->floors[$up]['slots'], [$id]);
        }
    }

    private function take(string $id): void
    {
        foreach ($this->floors as $n => $floor) {
            $this->floors[$n]['back'] = array_values(array_diff($floor['back'], [$id]));
            $this->floors[$n]['slots'] = array_diff($floor['slots'], [$id]);
            $this->floors[$n]['others'] = array_values(array_diff($floor['others'], [$id]));
        }
    }

    private function isOfTheDirection(string $id): bool
    {
        $room = $this->rooms[$id];

        return $room['trade'] === 'direction' && in_array($room['for'], ['department', 'own'], true);
    }

    private function index(string $floor): int
    {
        return (int) array_search($floor, $this->floorIds(), true);
    }

    private function isFloorByHand(int $n): bool
    {
        return $this->floors[$n]['hand'] || ($this->hand && ! $this->floors[$n]['auto']);
    }

    /** Also with a room the office has no place for: it would be gone if the floor were laid by the rule. */
    private function keepsItsWalls(int $n): bool
    {
        $floor = $this->floors[$n];

        return $this->isFloorByHand($n) || ($floor['stands'] !== null && (array_any([...$floor['back'], ...$floor['slots'], ...$floor['others']], fn (string $id): bool => $this->rooms[$id]['hand'])
            || array_any($floor['others'], fn (string $id): bool => ($this->rooms[$id]['stands']['slot'] ?? null) !== 'heart')));
    }

    /** Whether the furniture of a room is left as it stands, and is not laid by its set. */
    private function isLeftAsItStands(string $id): bool
    {
        $room = $this->rooms[$id];

        return $room['stands'] !== null && $this->keepsItsWalls($this->index($this->floorOf($id)))
            && ($room['set'] === null || $this->isByHand($id) || (! $room['relay'] && $room['set'] === ($room['stands']['set'] ?? null) && $room['trade'] === ($room['stands']['trade'] ?? null)));
    }

    /** @return list<array<string, mixed>> what stands in a room once the house is laid, as far as somebody can sit there */
    private function pieces(string $id): array
    {
        return $this->isLeftAsItStands($id) ? $this->rooms[$id]['stands']['pieces'] ?? [] : $this->ofItsSet($id);
    }

    /** @return list<array<string, mixed>> */
    private function ofItsSet(string $id): array
    {
        $set = $this->rooms[$id]['set'];

        return $set === null ? [] : array_map(static fn (array $p): array => ['id' => $id.'.'.$p['key']] + $p, Catalogue::set($set)['pieces']);
    }

    /** Whether a floor that keeps its walls can still be built with what was planned on it. */
    private function isInNobodysWay(int $n): bool
    {
        if (! $this->keepsItsWalls($n)) {
            return true;
        }

        $problems = LayoutRules::problems(['floors' => [$this->asItStands($n, $this->kept)]]);

        // Most are laid well, so what was wrong before is only asked where something is.
        return $problems === [] || array_diff($problems, LayoutRules::problems(['floors' => [$this->floors[$n]['stands']]])) === [];
    }

    /** Whether the house can be laid as it is planned now. */
    private function stands(): bool
    {
        if ($this->kept === null) {
            return HouseRule::measures($this->lantern, $this->spec())['width'] <= Catalogue::house()['widest'];
        }

        return array_all(array_keys($this->floors), function (int $n): bool {
            $spec = $this->specOf($n);

            return HouseRule::fits([$this->keepsItsWalls($n) ? ['back' => []] + $spec : $spec], $this->kept);
        });
    }

    /** @return list<array<string, mixed>> */
    private function spec(): array
    {
        return array_map($this->specOf(...), array_keys($this->floors));
    }

    /** @return array<string, mixed> */
    private function specOf(int $n): array
    {
        $floor = $this->floors[$n];
        $of = fn (string $id): array => array_filter(['id' => $id, 'set' => $this->rooms[$id]['set'], 'trade' => $this->rooms[$id]['trade']]);

        if ($this->keepsItsWalls($n)) {
            // Rooms somebody built by hand are of no set; only new ones have to fit.
            return ['id' => $floor['id'], 'back' => []] + array_map($of, array_filter($floor['slots'], fn (string $id): bool => $this->rooms[$id]['stands'] === null));
        }

        return ['id' => $floor['id'], 'back' => array_map($of, $floor['back'])] + array_map($of, $floor['slots']);
    }

    /**
     * A floor that keeps its walls: what is by hand to the centimetre, the others within the walls they have.
     *
     * @param  array{lantern: string, width: float, depth: float, side: float}  $measures
     * @return array<string, mixed>
     */
    private function asItStands(int $n, array $measures): array
    {
        $floor = $this->floors[$n]['stands'];
        $outline = ['width' => $floor['width'], 'depth' => $floor['depth'], 'cut' => $floor['cut'] ?? 0];
        $rooms = [];
        $there = $this->roomsOn($floor['id']);

        foreach ($floor['rooms'] as $stood) {
            $room = $this->rooms[$stood['id']] ?? null;

            if ($room === null || ! in_array($stood['id'], $there, true)) {
                continue;
            }

            $stood = $room['stands'];

            if (! $this->isLeftAsItStands($stood['id'])) {
                $slot = $stood['slot'] ?? 'back';
                $mirrored = $slot === 'back' ? $stood['x'] + $stood['w'] / 2 > $outline['width'] / 2 : in_array($slot, ['east', 'right'], true) && Catalogue::set($room['set'])['walls']['w'] !== 'open';
                $stood = HouseRule::room(array_filter(['id' => $room['id'], 'set' => $room['set'], 'trade' => $room['trade']]), array_intersect_key($stood, ['x' => 0, 'z' => 0, 'w' => 0, 'd' => 0]), $outline, $mirrored, $stood['doors'][0] ?? null) + ['slot' => $slot];
            }

            $rooms[] = $stood;
        }

        foreach ($this->floors[$n]['slots'] as $slot => $id) {
            if ($this->rooms[$id]['stands'] === null) {
                $rooms[] = HouseRule::wing(array_filter(['id' => $id, 'set' => $this->rooms[$id]['set'], 'trade' => $this->rooms[$id]['trade']]), $slot, $measures);
            }
        }

        return $this->named(['rooms' => $rooms] + array_diff_key($floor, ['hand' => 0, 'auto' => 0, 'names' => 0]));
    }

    /**
     * Beside the shape of each room, what it is for.
     *
     * @param  array<string, mixed>  $floor
     * @return array<string, mixed>
     */
    private function named(array $floor): array
    {
        $floor['rooms'] = array_map(function (array $room): array {
            $own = $this->rooms[$room['id']] ?? ['for' => 'meeting', 'department' => null, 'hand' => false, 'names' => null];
            $own['set'] = $own['for'] === 'meeting' && ($room['slot'] ?? null) === 'heart' && ! $own['hand'] ? ($this->kept['lantern'] ?? $this->lantern) : $own['set'];

            return array_filter(['set' => $own['set'], 'for' => $own['for'], 'department' => $own['department'], 'hand' => $own['hand'], 'names' => $own['names']], static fn (mixed $one): bool => $one !== null && $one !== false)
                + array_diff_key($room, ['set' => 0, 'for' => 0, 'department' => 0, 'hand' => 0, 'names' => 0, 'relay' => 0]);
        }, $floor['rooms']);

        return $floor;
    }

    /**
     * Places in a room where a desk with its chair would stand on nothing else, half a step apart.
     *
     * @param  array<string, mixed>  $room
     * @return \Generator<int, array{x: float, z: float, turn?: int}>
     */
    private function spots(array $room): \Generator
    {
        $solid = [];

        foreach ($room['pieces'] as $piece) {
            $kind = Catalogue::furniture()[$piece['kind']] ?? null;

            if ($kind !== null && $kind['solid']) {
                $long = max($kind['w'], $kind['d']) / 2;
                [$w, $d] = match (abs($piece['turn'] ?? 0) % 180) {
                    0 => [$kind['w'] / 2, $kind['d'] / 2], 90 => [$kind['d'] / 2, $kind['w'] / 2], default => [$long, $long],
                };
                $solid[] = [$piece['x'] - $w, $piece['z'] - $d, $piece['x'] + $w, $piece['z'] + $d];
            }
        }

        // The desk, and behind it the chair with somebody on it: 1.6 wide, 0.4 to the front and 1.35 to the back.
        foreach ([0 => [0.8, 1.35, 0.8, 0.4], 180 => [0.8, 0.4, 0.8, 1.35], 90 => [1.35, 0.8, 0.4, 0.8], 270 => [0.4, 0.8, 1.35, 0.8]] as $turn => [$west, $north, $east, $south]) {
            for ($z = $room['z'] + $north + 0.1; $z + $south + 0.1 <= $room['z'] + $room['d']; $z += 0.25) {
                for ($x = $room['x'] + $west + 0.1; $x + $east + 0.1 <= $room['x'] + $room['w']; $x += 0.25) {
                    if (! array_any($solid, static fn (array $s): bool => $x - $west < $s[2] && $x + $east > $s[0] && $z - $north < $s[3] && $z + $south > $s[1])) {
                        yield ['x' => HouseRule::cm($x), 'z' => HouseRule::cm($z)] + ($turn === 0 ? [] : ['turn' => $turn]);
                    }
                }
            }
        }
    }
}
