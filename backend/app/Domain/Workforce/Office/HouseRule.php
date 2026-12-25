<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/**
 * How a house is laid out of sets of rooms: the rule of `resources/js/office/README.md` ("How a floor is laid"), the
 * same as `layHouse` of `samples.js`, to the centimetre. A pure function: no clock, no chance, no database.
 *
 * A floor is `{id, back: [rooms from the left], west, east, left, right}`, a room `{id, set, trade}`. The measures of a
 * house (`width`, `depth`, `side`: how wide the wings are) come from its rooms, or are given where they are to stay.
 */
final class HouseRule
{
    /** How far a room at a back corner reaches past the wing before it: there its door is. */
    private const PAST = 1.3;

    /** How deep the rooms at the front are at least. */
    private const FRONT = 5.9;

    public const WINGS = ['west', 'east', 'left', 'right'];

    public static function cm(float|int $n): float
    {
        return floor($n * 100 + 0.5) / 100;
    }

    /**
     * What a house of these floors measures. It may be wider than is allowed: whoever asks looks at `width`.
     *
     * @param  list<array<string, mixed>>  $floors
     * @return array{lantern: string, width: float, depth: float, side: float}
     */
    public static function measures(string $lantern, array $floors): array
    {
        $house = Catalogue::house();
        $heart = Catalogue::set($lantern);
        $wing = 0;

        foreach ($floors as $floor) {
            foreach (self::WINGS as $slot) {
                if (isset($floor[$slot])) {
                    $wing = max($wing, Catalogue::set($floor[$slot]['set'])['w']);
                }
            }
        }

        $width = self::cm(max($heart['w'] + 2 * ($house['way'] + $wing), ...array_map(static fn (array $floor): float => self::long($floor, $wing), $floors)));
        $side = ($width - $heart['w']) / 2 - $house['way'];

        // What is left over makes the wings wider, as far as the back leaves room for it, and then the ways.
        while ($side > $wing && array_any($floors, static fn (array $floor): bool => self::long($floor, $side) > $width + 0.001)) {
            $side = max($wing, $side - 0.05);
        }

        return [
            'lantern' => $lantern, 'width' => $width, 'side' => self::cm($side),
            'depth' => self::cm(max($house['back'] + $house['way'] + $heart['d'] + $house['front'], $house['back'] + $house['wing'] + self::FRONT)),
        ];
    }

    /**
     * Whether floors can be laid in a house that keeps its measures.
     *
     * @param  list<array<string, mixed>>  $floors
     * @param  array{lantern: string, width: float, depth: float, side: float}  $measures
     */
    public static function fits(array $floors, array $measures): bool
    {
        return array_all($floors, static fn (array $floor): bool => self::long($floor, $measures['side']) <= $measures['width'] + 0.001
            && array_all(self::WINGS, static fn (string $slot): bool => ! isset($floor[$slot]) || Catalogue::set($floor[$slot]['set'])['w'] <= $measures['side'] + 0.001));
    }

    /**
     * @param  array<string, mixed>  $floor
     * @param  array{lantern: string, width: float, depth: float, side: float}  $measures
     * @return array<string, mixed> the floor as the engine takes it
     */
    public static function floor(array $floor, bool $ground, array $measures): array
    {
        $house = Catalogue::house();
        ['width' => $width, 'depth' => $depth, 'side' => $side, 'lantern' => $lantern] = $measures;
        $outline = ['width' => $width, 'depth' => $depth, 'cut' => $house['cut']];
        $heart = Catalogue::set($lantern);
        $backs = self::backs($floor, $side);
        $count = count($backs);
        $spare = $count === 0 ? 0 : ($width - self::long($floor, $side)) / $count;
        $x = 0;
        $bay = 0;
        $rooms = [];

        foreach ($floor['back'] as $n => $room) {
            $w = self::cm($backs[$n] + $spare);

            if ($n === $count - 1) {
                $bay = $x + $house['bay'] / 2;
                $x = self::cm($width - $w);
            }

            $mirrored = $x + $w / 2 > $width / 2;
            // The door is where the way is, not where the wing touches.
            $from = max($x, $side) - $x;
            $to = min($x + $w, $width - $side) - $x;
            $rooms[] = self::room($room, ['x' => $x, 'z' => 0, 'w' => $w, 'd' => $house['back']], $outline, $mirrored, ['side' => 's', 'at' => self::cm($mirrored && $n > 0 ? $from + 0.75 : $to - 0.75), 'width' => 1]) + ['slot' => 'back'];
            $x = self::cm($x + $w);
        }

        foreach (self::WINGS as $slot) {
            if (isset($floor[$slot])) {
                $rooms[] = self::wing($floor[$slot], $slot, $measures);
            }
        }

        $at = ['x' => self::cm(($width - $heart['w']) / 2), 'z' => self::cm($house['back'] + $house['way']), 'w' => $heart['w'], 'd' => $heart['d']];
        $rooms[] = self::room(['id' => $floor['id'].'.m', 'set' => $lantern], $at, $outline, false, ['side' => 's', 'at' => $heart['w'] / 2, 'width' => 1.2]) + ['slot' => 'heart'];

        return ['id' => $floor['id']] + $outline + ['rooms' => $rooms, 'pieces' => self::between($floor['id'], $ground, $measures, $at, self::cm($bay))];
    }

    /**
     * A room beside the lantern or at the front.
     *
     * @param  array<string, mixed>  $room
     * @param  array{lantern: string, width: float, depth: float, side: float}  $measures
     * @return array<string, mixed>
     */
    public static function wing(array $room, string $slot, array $measures): array
    {
        $house = Catalogue::house();
        $right = in_array($slot, ['east', 'right'], true);
        $behind = in_array($slot, ['west', 'east'], true);
        $d = self::cm($behind ? $house['wing'] : $measures['depth'] - $house['back'] - $house['wing']);
        $at = ['x' => $right ? self::cm($measures['width'] - $measures['side']) : 0, 'z' => $behind ? $house['back'] : $house['back'] + $house['wing'], 'w' => self::cm($measures['side']), 'd' => $d];
        $set = Catalogue::set($room['set']);

        return self::room($room, $at, ['width' => $measures['width'], 'depth' => $measures['depth'], 'cut' => $house['cut']], $right && $set['walls']['w'] !== 'open',
            $set['door'] !== null ? ['side' => $right ? 'w' : 'e', 'at' => self::cm($d - 0.85), 'width' => 1] : null) + ['slot' => $slot];
    }

    /**
     * One room by its set: `mirrored` where it stands on the right, so that its door is towards the middle.
     *
     * @param  array<string, mixed>  $room
     * @param  array{x: float|int, z: float|int, w: float|int, d: float|int}  $at
     * @param  array{width: float|int, depth: float|int, cut: float|int}  $floor
     * @param  array{side: string, at: float|int, width: float|int}|null  $door
     * @return array<string, mixed>
     */
    public static function room(array $room, array $at, array $floor, bool $mirrored, ?array $door): array
    {
        $furniture = Catalogue::furniture();
        $own = Catalogue::set($room['set']);
        $habits = Catalogue::trades()[$room['trade'] ?? 'direction'];
        [$west, $east] = $mirrored ? ['e', 'w'] : ['w', 'e'];
        $side = $mirrored ? -1 : 1;
        $pieces = [];

        foreach ([...$own['pieces'], ...($own['kind'] === 'open' && $at['d'] >= $own['d'] + 0.9 ? Catalogue::house()['deep'] : [])] as $p) {
            $kind = str_starts_with($p['kind'], '@') ? $habits[substr($p['kind'], 1)] : $p['kind'];
            ['w' => $w, 'd' => $d] = $furniture[$kind];
            $x = isset($p['c']) ? $at['w'] / 2 + $p['c'] * $side : (isset($p[$west]) ? $p[$west] : $at['w'] - $p[$east]);
            $turn = ((($p['turn'] ?? 0) * $side) % 360 + 360) % 360;
            [$px, $pz] = [$at['x'] + $x, $at['z'] + (isset($furniture[$kind]['wall']) ? 0.06 + $d / 2 : ($p['n'] ?? $at['d'] - $p['s']))];
            // What hangs or stands at the back goes along the wall until it is clear of the cut corner of the house.
            [$half, $deep] = $turn % 180 === 90 ? [$d / 2, $w / 2] : [$w / 2, $d / 2];

            foreach ([-1, 1] as $end) {
                foreach ([-1, 1] as $back) {
                    $over = $floor['cut'] + 0.05 - ($end < 0 ? $px - $half : $floor['width'] - $px - $half) - ($back < 0 ? $pz - $deep : $floor['depth'] - $pz - $deep);
                    $px -= $over > 0 ? $end * $over : 0;
                }
            }

            $pieces[] = ['id' => $room['id'].'.'.$p['key'], 'kind' => $kind, 'x' => self::cm($px), 'z' => self::cm($pz)] + ($turn === 0 ? [] : ['turn' => $turn]);
        }

        $walls = $own['walls'];

        return array_filter([
            'id' => $room['id'], 'kind' => $own['kind'], ...$at, 'cut' => $own['cut'] ?? null, 'trade' => $room['trade'] ?? null,
            'walls' => $mirrored ? ['w' => $walls['e'], 'e' => $walls['w']] + $walls : $walls, 'doors' => $door === null ? [] : [$door], 'pieces' => self::hung($pieces, $at, $floor),
            'finish' => $own['finish'] ?? 'oak', 'tint' => $own['tint'] ?? $habits['tint'],
        ], static fn (mixed $one): bool => $one !== null);
    }

    /**
     * What hangs on the back wall takes the nearest free stretch of it: not behind a shelf, not over another thing. A
     * lamp that finds none is left out.
     *
     * @param  list<array<string, mixed>>  $pieces
     * @param  array{x: float|int, z: float|int, w: float|int, d: float|int}  $at
     * @param  array{width: float|int, depth: float|int, cut: float|int}  $floor
     * @return list<array<string, mixed>>
     */
    private static function hung(array $pieces, array $at, array $floor): array
    {
        $furniture = Catalogue::furniture();
        $hangs = array_filter($pieces, static fn (array $p): bool => isset($furniture[$p['kind']]['wall']));

        if ($hangs === []) {
            return $pieces;
        }

        $taken = [];

        foreach ($pieces as $p) {
            $f = $furniture[$p['kind']];

            if (! isset($f['wall']) && ! isset($f['crown']) && $f['h'] > 1.2 && $p['z'] - $at['z'] - $f['d'] / 2 < 0.35) {
                $taken[] = [$p['x'] - $f['w'] / 2, $p['x'] + $f['w'] / 2];
            }
        }

        $outside = $at['z'] < 0.1;
        $cut = $outside ? $floor['cut'] : 0;
        $from = max($at['x'] + 0.12, $cut + 0.1);
        $to = min($at['x'] + $at['w'] - 0.12, $floor['width'] - $cut - 0.1);
        $lamps = [];
        $found = [];
        usort($hangs, static fn (array $a, array $b): int => $furniture[$b['kind']]['w'] <=> $furniture[$a['kind']]['w']);

        foreach ($hangs as $p) {
            $half = $furniture[$p['kind']]['w'] / 2;
            $lamp = $p['kind'] === 'wall_lamp';

            if ($lamp && $lamps !== [] && $at['w'] < 5) {
                continue; // one is enough on a short wall
            }

            [$best, $most] = [null, 0];

            for ($n = 0; $n < 160; $n++) {
                $step = ($n % 2 === 1 ? 1 : -1) * intdiv($n + 1, 2) * 0.05;
                $x = $p['x'] + $step;

                if ($x - $half < $from || $x + $half > $to) {
                    continue;
                }

                foreach ($taken as [$a, $b]) {
                    if (! ($x + $half + 0.12 <= $a || $x - $half - 0.12 >= $b)) {
                        continue 2;
                    }
                }

                if ($lamp && array_any($lamps, static fn (float $o): bool => abs($o - $x) <= 1.6)) {
                    continue;
                }

                if (! $outside) {
                    $best = $step;

                    break;
                }

                // In the outer wall a window wants the longest stretch: things hang close together there.
                $left = self::left([...$taken, [$x - $half, $x + $half]], $from, $to) - abs($step) * 0.05;

                if ($best === null || $left > $most) {
                    [$best, $most] = [$step, $left];
                }
            }

            if ($best === null) {
                continue;
            }

            $x = self::cm($p['x'] + $best);
            $taken[] = [$x - $half, $x + $half];
            $found[$p['id']] = $x;

            if ($lamp) {
                $lamps[] = $x;
            }
        }

        $out = [];

        foreach ($pieces as $p) {
            if (isset($found[$p['id']])) {
                $out[] = ['x' => $found[$p['id']]] + $p;
            } elseif (! isset($furniture[$p['kind']]['wall'])) {
                $out[] = $p;
            }
        }

        return $out;
    }

    /** @param  list<array{0: float, 1: float}>  $all */
    private static function left(array $all, float $from, float $to): float
    {
        usort($all, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $all[] = [$to, $to];
        [$end, $most] = [$from, 0];

        foreach ($all as [$a, $b]) {
            $most = max($most, $a - $end);
            $end = max($end, $b);
        }

        return min($most, 2.9);
    }

    /**
     * What stands in no room: the lift, the entrance with its trees or a sofa above it, and a plant at each cut corner
     * of the lantern.
     *
     * @param  array{lantern: string, width: float, depth: float, side: float}  $measures
     * @param  array{x: float, z: float, w: float|int, d: float|int}  $at
     * @return list<array<string, mixed>>
     */
    private static function between(string $id, bool $ground, array $measures, array $at, float $bay): array
    {
        $nook = 0.42;
        $pieces = [];

        foreach ([-1, 1] as $i) {
            foreach ([-1, 1] as $k) {
                $pieces[] = ['id' => $id.'.g'.($i + 2).($k + 2), 'kind' => 'plant_tall', 'x' => self::cm($at['x'] + $at['w'] / 2 + $i * ($at['w'] / 2 - $nook)), 'z' => self::cm($at['z'] + $at['d'] / 2 + $k * ($at['d'] / 2 - $nook))];
            }
        }

        $pieces[] = ['id' => $id.'.lift', 'kind' => 'lift', 'x' => $bay, 'z' => 0.95];
        $middle = self::cm($measures['width'] / 2);
        $piece = static fn (string $key, string $kind, float $x, float $back, int $turn = 0): array => ['id' => $id.'.'.$key, 'kind' => $kind, 'x' => self::cm($middle + $x), 'z' => self::cm($measures['depth'] - $back)] + ($turn === 0 ? [] : ['turn' => $turn]);

        if ($ground) {
            return [...$pieces, $piece('in', 'entrance', 0, 0.1, 180), $piece('p1', 'plant_tall', -2.55, 0.6), $piece('p3', 'plant_tall', 2.55, 0.6),
                ...($middle - $measures['side'] < 5.5 ? [] : [$piece('a1', 'armchair', -3.55, 0.75, 180), $piece('a3', 'armchair', 3.55, 0.75, 180)])];
        }

        return [...$pieces, $piece('s1', 'sofa', 0, 0.65, 180), $piece('t1', 'side_table', -1.35, 0.55), $piece('p1', 'plant_tall', -2.6, 0.6), $piece('t3', 'side_table', 1.35, 0.55), $piece('p3', 'plant_tall', 2.6, 0.6)];
    }

    /**
     * @param  array<string, mixed>  $floor
     * @return list<float|int>
     */
    private static function backs(array $floor, float|int $side): array
    {
        $last = count($floor['back']) - 1;

        return array_map(static fn (array $room, int $n): float|int => max(Catalogue::set($room['set'])['w'], $n === 0 || $n === $last ? $side + self::PAST : 0), $floor['back'], array_keys($floor['back']));
    }

    /** @param  array<string, mixed>  $floor */
    private static function long(array $floor, float|int $side): float
    {
        return array_reduce(self::backs($floor, $side), static fn (float $a, float|int $b): float => $a + $b, Catalogue::house()['bay'] * 1.0);
    }
}
