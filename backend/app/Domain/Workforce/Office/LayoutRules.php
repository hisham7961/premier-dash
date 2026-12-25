<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/**
 * What can be built, said by the same law as `problemsOfLayout` of `resources/js/office/plan.js`, line for line. Both
 * are held to one file of cases (`tests/fixtures/office-layouts.json`). Where a thing stands is never corrected here.
 */
final class LayoutRules
{
    /** A centimetre is not a fault. */
    private const NEAR = 0.011;

    /** The radius somebody needs to pass. */
    private const BODY = 0.26;

    /** How finely the floor is asked whether one can walk there. */
    private const STEP = 0.15;

    private const THICK = ['solid' => 0.12, 'glass' => 0.06, 'half' => 0.1];

    /** From the corner nearest the origin, on along the back. */
    private const CORNERS = [[-1, -1], [1, -1], [1, 1], [-1, 1]];

    /** Half as wide as a chair stands on the floor, less what nobody sees; and the places with a chair of their own. */
    private const CHAIR = 0.24;

    private const ON_LEGS = ['work', 'meet', 'visit'];

    /** The two piers of stone beside an entrance. */
    private const PIER = ['w' => 0.9, 'd' => 0.75];

    /** @var list<array{code: string, on: string, id: string, other: string|null, line: string}> */
    private array $found = [];

    /** @var array<string, true> */
    private array $ids = [];

    /**
     * @param  array<string, mixed>  $layout
     * @return list<string> one line for each thing that is wrong; empty for a house that can be built
     */
    public static function problems(array $layout): array
    {
        return array_column(self::pieces($layout), 'line');
    }

    /**
     * The same, told by the thing it is about.
     *
     * @param  array<string, mixed>  $layout
     * @return list<array{code: string, on: string, id: string, other: string|null, line: string}>
     */
    public static function pieces(array $layout): array
    {
        $rules = new self;

        foreach ($layout['floors'] ?? [] as $floor) {
            $rules->built($floor);
        }

        if ($rules->found === []) {
            $rules->walked($layout['floors'] ?? []);
        }

        return $rules->found;
    }

    /** What stands on what, and in which wall. @param  array<string, mixed>  $floor */
    private function built(array $floor): void
    {
        $this->once($floor['id'], 'floor');

        foreach ($floor['rooms'] as $r) {
            $this->once($r['id'], 'room');

            if (! in_array($r['kind'], Catalogue::ROOM_KINDS, true)) {
                $this->say('kind_not_known', 'room', $r['id'], "room {$r['id']}: kind {$r['kind']}");
            }

            if ($r['x'] < -self::NEAR || $r['z'] < -self::NEAR || $r['x'] + $r['w'] > $floor['width'] + self::NEAR || $r['z'] + $r['d'] > $floor['depth'] + self::NEAR) {
                $this->say('outside_its_floor', 'room', $r['id'], "room {$r['id']}: outside its floor");
            }

            foreach ($floor['rooms'] as $o) {
                if (strcmp($o['id'], $r['id']) > 0 && min($r['x'] + $r['w'], $o['x'] + $o['w']) - max($r['x'], $o['x']) > self::NEAR && min($r['z'] + $r['d'], $o['z'] + $o['d']) - max($r['z'], $o['z']) > self::NEAR) {
                    $this->say('one_on_the_other', 'room', $r['id'], "rooms {$r['id']} and {$o['id']}: one on the other", $o['id']);
                }
            }

            $doors = $r['doors'] ?? [];

            foreach ($doors as $door) {
                $long = $door['side'] === 'n' || $door['side'] === 's' ? $r['w'] : $r['d'];

                if (! in_array($door['side'], Catalogue::SIDES, true) || -self::NEAR > $door['at'] - $door['width'] / 2 || $long + self::NEAR < $door['at'] + $door['width'] / 2) {
                    $this->say('door_beside_its_wall', 'room', $r['id'], "room {$r['id']}: a door beside its wall");
                }

                if ($door['width'] < 2 * self::BODY + 0.2) {
                    $this->say('door_too_narrow', 'room', $r['id'], "room {$r['id']}: a door nobody fits through");
                }
            }

            if ($doors === [] && array_all(Catalogue::SIDES, static fn (string $side): bool => self::wallOf($r, $side) !== 'open')) {
                $this->say('no_way_in', 'room', $r['id'], "room {$r['id']}: no way in");
            }

            // Two cut corners of one side do not meet.
            if (isset($r['cut']) && ! ($r['cut'] >= 0 && $r['cut'] <= min($r['w'], $r['d']) / 2)) {
                $this->say('cut_not_possible', 'room', $r['id'], "room {$r['id']}: a cut of ".json_encode($r['cut']));
            }
        }

        if (isset($floor['cut']) && ! ($floor['cut'] >= 0 && $floor['cut'] <= 4)) {
            $this->say('cut_not_possible', 'floor', $floor['id'], "floor {$floor['id']}: a cut of ".json_encode($floor['cut']));
        }

        $solid = [];
        $outline = ($floor['cut'] ?? 0) ? self::outline(0, 0, $floor['width'], $floor['depth'], $floor['cut']) : null;

        foreach (self::allPieces($floor) as [$piece, $room]) {
            $this->once($piece['id'], 'piece');
            $kind = Catalogue::furniture()[$piece['kind']] ?? null;

            if ($kind === null) {
                $this->say('kind_not_known', 'piece', $piece['id'], "piece {$piece['id']}: kind {$piece['kind']}");

                continue;
            }

            $at = self::footprint($piece, $kind);
            $in = $room === null ? [0, 0, $floor['width'], $floor['depth']] : [$room['x'], $room['z'], $room['x'] + $room['w'], $room['z'] + $room['d']];
            $way = $kind['way'] ?? false;

            if (! $way && ($at[0] < $in[0] - self::NEAR || $at[1] < $in[1] - self::NEAR || $at[2] > $in[2] + self::NEAR || $at[3] > $in[3] + self::NEAR)) {
                $this->say('through_a_wall', 'piece', $piece['id'], "piece {$piece['id']}: through a wall");
            }

            $frames = array_filter([($room['cut'] ?? 0) ? self::outline($room['x'], $room['z'], $room['w'], $room['d'], $room['cut']) : null, $outline]);

            if (! $way && array_any($frames, static fn (array $frame): bool => array_any([[$at[0], $at[1]], [$at[2], $at[1]], [$at[2], $at[3]], [$at[0], $at[3]]], static fn (array $p): bool => ! self::within($frame, $p[0], $p[1], -self::NEAR * 2)))) {
                $this->say('through_a_cut_corner', 'piece', $piece['id'], "piece {$piece['id']}: through a cut corner");
            }

            if (! $kind['solid']) {
                continue;
            }

            if (self::isSquare($piece['turn'] ?? 0)) {
                $on = array_find($solid, static fn (array $o): bool => min($o[2], $at[2]) - max($o[0], $at[0]) > self::NEAR && min($o[3], $at[3]) - max($o[1], $at[1]) > self::NEAR);

                if ($on !== null) {
                    $this->say('one_on_the_other', 'piece', $piece['id'], "pieces {$on[4]} and {$piece['id']}: one on the other", $on[4]);
                }
            }

            $solid[] = [...$at, $piece['id']];
        }
    }

    /** Whether everybody can sit down everywhere and come there. @param  list<array<string, mixed>>  $floors */
    private function walked(array $floors): void
    {
        $read = [];

        foreach ($floors as $floor) {
            $read[] = $this->read($floor);
        }

        foreach ($read as $floor) {
            foreach ($floor['seats'] as $seat) {
                if ($seat['approach'] === []) {
                    $this->say('no_spot_beside_it', 'seat', $seat['id'], "seat {$seat['id']}: no spot beside it to sit down from");
                }
            }
        }

        foreach ($read as $floor) {
            $chairs = array_values(array_filter($floor['seats'], static fn (array $seat): bool => ! in_array($seat['kind'], ['lift', 'entry'], true)));
            $count = count($chairs);

            for ($a = 0; $a < $count; $a++) {
                for ($b = $a + 1; $b < $count; $b++) {
                    if (abs($chairs[$a]['x'] - $chairs[$b]['x']) < 0.6 && hypot($chairs[$a]['x'] - $chairs[$b]['x'], $chairs[$a]['z'] - $chairs[$b]['z']) < 0.6) {
                        $this->say('one_on_the_other', 'seat', $chairs[$a]['id'], "seats {$chairs[$a]['id']} and {$chairs[$b]['id']}: one on the other", $chairs[$b]['id']);
                    }
                }
            }
        }

        foreach ($read as $floor) {
            foreach ($floor['seats'] as $seat) {
                foreach (in_array($seat['kind'], self::ON_LEGS, true) ? $floor['solid'] : [] as $piece) {
                    if ($seat['piece'] !== $piece['id'] && self::beside($seat, $piece) < self::CHAIR) {
                        $this->say('one_on_the_other', 'seat', $seat['id'], "seat {$seat['id']} and piece {$piece['id']}: one on the other", $piece['id']);
                    }
                }
            }
        }

        foreach ($read as $floor) {
            foreach (self::unreached($floor) as $seat) {
                $this->say('no_way_to_it', 'seat', $seat, "seat {$seat}: no way to it from the entrance or the lift");
            }
        }

        $has = static fn (array $floor, array $kinds): bool => array_any($floor['seats'], static fn (array $seat): bool => in_array($seat['kind'], $kinds, true));

        if (count($read) > 1) {
            foreach ($read as $floor) {
                if (! $has($floor, ['lift'])) {
                    $this->say('no_lift', 'floor', $floor['id'], "floor {$floor['id']}: no lift");
                }
            }
        }

        if ($read !== [] && ! $has($read[0], ['lift', 'entry'])) {
            $this->say('no_entrance', 'floor', $read[0]['id'], 'no entrance and no lift on the ground floor');
        }
    }

    /**
     * A floor as somebody walks on it: what is in the way, and every place with the free spots beside it.
     *
     * @param  array<string, mixed>  $floor
     * @return array{id: string, width: float|int, depth: float|int, blocks: list<array<int|string, mixed>>, solid: list<array<string, mixed>>, seats: list<array<string, mixed>>}
     */
    private function read(array $floor): array
    {
        $furniture = Catalogue::furniture();
        $blocks = self::cutBlocks($floor);
        $pieces = [];
        $solid = [];

        foreach (self::allPieces($floor) as [$piece]) {
            $kind = $furniture[$piece['kind']];
            $pieces[] = $piece;

            if ($kind['solid']) {
                $solid[] = $piece;
                $blocks = [...$blocks, ...self::blocksOf($piece, $kind)];
            }

            if ($piece['kind'] === 'entrance') {
                $blocks = [...$blocks, ...self::piers($piece)];
            }
        }

        foreach (self::walls($floor) as [$x1, $z1, $x2, $z2, $thick]) {
            $blocks[] = [min($x1, $x2) - $thick / 2, min($z1, $z2) - $thick / 2, max($x1, $x2) + $thick / 2, max($z1, $z2) + $thick / 2, null];
        }

        $read = ['id' => $floor['id'], 'width' => $floor['width'], 'depth' => $floor['depth'], 'blocks' => $blocks, 'solid' => $solid, 'seats' => []];

        foreach ($pieces as $piece) {
            foreach ($furniture[$piece['kind']]['seats'] as $seat) {
                [$x, $z] = self::turned($seat['x'], $seat['z'], $piece['turn'] ?? 0);
                $own = ['id' => $piece['id'].':'.$seat['key'], 'piece' => $piece['id'], 'kind' => $seat['kind'], 'x' => HouseRule::cm($piece['x'] + $x), 'z' => HouseRule::cm($piece['z'] + $z), 'turn' => fmod(fmod(($piece['turn'] ?? 0) + $seat['turn'], 360) + 360, 360)];
                $read['seats'][] = $own + ['approach' => self::approaches($read, $own, $piece['id'])];
            }
        }

        return $read;
    }

    /**
     * @param  array<string, mixed>  $floor
     * @param  array<string, mixed>  $seat
     * @return list<array{0: float, 1: float}>
     */
    private static function approaches(array $floor, array $seat, string $piece): array
    {
        if ($seat['kind'] === 'stand' || $seat['kind'] === 'entry') {
            return [[$seat['x'], $seat['z']]];
        }

        // A sofa and a lift are entered from the front; a chair at a table from beside it, from behind, then from a little further out.
        $from = match ($seat['kind']) {
            'lift' => [[0, 1.3]],
            'rest' => [[0, 0.7], [0, 0.85], [0.3, 0.72], [-0.3, 0.72], [0.8, 0.62], [-0.8, 0.62]],
            default => [[0.62, -0.05], [-0.62, -0.05], [0, -0.7], [0.75, 0.35], [-0.75, 0.35], [0.8, -0.6], [-0.8, -0.6]],
        };
        $spots = [];

        foreach ($from as [$x, $z]) {
            [$dx, $dz] = self::turned($x, $z, $seat['turn']);
            $spot = [HouseRule::cm($seat['x'] + $dx), HouseRule::cm($seat['z'] + $dz)];

            if (self::isFree($floor, $spot[0], $spot[1], $seat['kind'] === 'lift' ? $piece : null)) {
                $spots[] = $spot;
            }
        }

        return $spots;
    }

    /** @param  array<string, mixed>  $floor */
    private static function isFree(array $floor, float|int $x, float|int $z, ?string $except = null): bool
    {
        $r = self::BODY;

        if ($x < $r || $z < $r || $x > $floor['width'] - $r || $z > $floor['depth'] - $r) {
            return false;
        }

        foreach ($floor['blocks'] as $b) {
            if ($x > $b[0] - $r && $x < $b[2] + $r && $z > $b[1] - $r && $z < $b[3] + $r && ($except === null || $b[4] !== $except)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Places nobody can walk to from the entrance or the lift. The floor is marked once for each thing that stands on
     * it, and then walked over.
     *
     * @param  array<string, mixed>  $floor
     * @return list<string>
     */
    private static function unreached(array $floor): array
    {
        $step = self::STEP;
        $r = self::BODY;
        $from = array_merge(...array_map(static fn (array $seat): array => $seat['approach'], array_values(array_filter($floor['seats'], static fn (array $seat): bool => in_array($seat['kind'], ['lift', 'entry'], true)))));

        if ($from === []) {
            return [];
        }

        $cols = (int) floor($floor['width'] / $step) + 1;
        $rows = (int) floor($floor['depth'] / $step) + 2;
        $shut = array_fill(0, $cols * $rows, false);

        foreach ($floor['blocks'] as $b) {
            for ($row = max(0, (int) floor(($b[1] - $r) / $step)), $end = min($rows - 1, (int) ceil(($b[3] + $r) / $step)); $row <= $end; $row++) {
                $z = $row * $step;

                if ($z > $b[1] - $r && $z < $b[3] + $r) {
                    for ($col = max(0, (int) floor(($b[0] - $r) / $step)), $last = min($cols - 1, (int) ceil(($b[2] + $r) / $step)); $col <= $last; $col++) {
                        if ($col * $step > $b[0] - $r && $col * $step < $b[2] + $r) {
                            $shut[$row * $cols + $col] = true;
                        }
                    }
                }
            }
        }

        $cell = static fn (float|int $x, float|int $z): int => (int) floor($z / $step + 0.5) * $cols + (int) floor($x / $step + 0.5);
        $known = [];
        $open = [];

        foreach ($from as [$x, $z]) {
            $open[] = $n = $cell($x, $z);
            $known[$n] = true;
        }

        while (($n = array_pop($open)) !== null) {
            foreach ([$n + 1, $n - 1, $n + $cols, $n - $cols] as $next) {
                if (isset($known[$next])) {
                    continue;
                }

                $x = ($next % $cols) * $step;
                $z = floor($next / $cols) * $step;
                $known[$next] = $next >= 0 && $x >= $r && $z >= $r && $x <= $floor['width'] - $r && $z <= $floor['depth'] - $r && ! ($shut[$next] ?? true);

                if ($known[$next]) {
                    $open[] = $next;
                }
            }
        }

        $near = static fn (array $p): bool => array_any([[0, 0], [$step, 0], [-$step, 0], [0, $step], [0, -$step]], static fn (array $o): bool => $known[$cell($p[0] + $o[0], $p[1] + $o[1])] ?? false);

        return array_column(array_values(array_filter($floor['seats'], static fn (array $seat): bool => $seat['approach'] !== [] && ! array_any($seat['approach'], $near))), 'id');
    }

    /**
     * The walls as they stand: the sides of the rooms, cut where they meet, joined to one wall each and opened by the
     * doors, and those across the cut corners.
     *
     * @param  array<string, mixed>  $floor
     * @return list<array{0: float, 1: float, 2: float, 3: float, 4: float}> from, to, and how thick
     */
    private static function walls(array $floor): array
    {
        $cm = HouseRule::cm(...);
        $cut = $floor['cut'] ?? 0;
        $lines = [];
        $doors = [];

        foreach ($floor['rooms'] as $r) {
            $own = $r['cut'] ?? 0;
            $span = static function (float|int $from, float|int $to, float|int $at, float|int $long, float|int $deep) use ($cut, $own): array {
                $off = $cut ? max(0, $cut - $at, $cut - ($deep - $at)) : 0;

                return [max($from + $own, $off), min($to - $own, $long - $off)];
            };

            foreach ([
                ['x', $r['z'], $span($r['x'], $r['x'] + $r['w'], $r['z'], $floor['width'], $floor['depth']), 'n'],
                ['x', $r['z'] + $r['d'], $span($r['x'], $r['x'] + $r['w'], $r['z'] + $r['d'], $floor['width'], $floor['depth']), 's'],
                ['z', $r['x'], $span($r['z'], $r['z'] + $r['d'], $r['x'], $floor['depth'], $floor['width']), 'w'],
                ['z', $r['x'] + $r['w'], $span($r['z'], $r['z'] + $r['d'], $r['x'] + $r['w'], $floor['depth'], $floor['width']), 'e'],
            ] as [$axis, $at, [$from, $to], $side]) {
                $key = $axis.'|'.json_encode($cm($at));
                $lines[$key] ??= ['axis' => $axis, 'at' => $cm($at), 'parts' => []];
                $lines[$key]['parts'][] = [$cm($from), $cm($to), array_search(self::wallOf($r, $side), Catalogue::WALL_KINDS, true)];
            }

            foreach ($r['doors'] ?? [] as $door) {
                $along = $door['side'] === 'n' || $door['side'] === 's';
                $middle = ($along ? $r['x'] : $r['z']) + $door['at'];
                $doors[] = [$along ? 'x' : 'z', $cm(match ($door['side']) {
                    'n' => $r['z'], 's' => $r['z'] + $r['d'], 'w' => $r['x'], default => $r['x'] + $r['w'],
                }), $cm($middle - $door['width'] / 2), $cm($middle + $door['width'] / 2)];
            }
        }

        $walls = [];

        foreach ($lines as ['axis' => $axis, 'at' => $at, 'parts' => $parts]) {
            $openings = array_values(array_filter($doors, static fn (array $d): bool => $d[0] === $axis && $d[1] === $at));
            $ends = array_unique([...array_merge(...array_map(static fn (array $p): array => [$p[0], $p[1]], $parts)), ...array_merge([], ...array_map(static fn (array $d): array => [$d[2], $d[3]], $openings))], SORT_NUMERIC);
            sort($ends);

            for ($i = 0; $i + 1 < count($ends); $i++) {
                $middle = ($ends[$i] + $ends[$i + 1]) / 2;
                $here = array_filter($parts, static fn (array $p): bool => $p[0] <= $middle && $p[1] >= $middle);

                if ($here === [] || array_any($openings, static fn (array $d): bool => $d[2] <= $middle && $d[3] >= $middle)) {
                    continue;
                }

                $kind = Catalogue::WALL_KINDS[max(array_column($here, 2))];

                if ($kind !== 'open') {
                    $walls[] = $axis === 'x' ? [$ends[$i], $at, $ends[$i + 1], $at, self::THICK[$kind]] : [$at, $ends[$i], $at, $ends[$i + 1], self::THICK[$kind]];
                }
            }
        }

        return $walls;
    }

    /**
     * What nobody can stand on because a corner is cut: small squares along a slanted wall inside, and all that lies
     * outside the house.
     *
     * @param  array<string, mixed>  $floor
     * @return list<array{0: float, 1: float, 2: float, 3: float, 4: string}>
     */
    private static function cutBlocks(array $floor): array
    {
        $cm = HouseRule::cm(...);
        $step = 0.2;
        $out = [];

        foreach ($floor['rooms'] as $r) {
            foreach (($r['cut'] ?? 0) ? self::CORNERS : [] as [$sx, $sz]) {
                if (self::wallOf($r, $sx < 0 ? 'w' : 'e') === 'open') {
                    continue;
                }

                [$cx, $cz] = [$sx < 0 ? $r['x'] : $r['x'] + $r['w'], $sz < 0 ? $r['z'] : $r['z'] + $r['d']];
                $line = [[$cx - $sx * $r['cut'], $cz], [$cx, $cz - $sz * $r['cut']]];
                [$a, $b] = $line[0][0] < $line[1][0] ? $line : [$line[1], $line[0]];
                [$x1, $z1, $x2, $z2] = [$cm($a[0]), $cm($a[1]), $cm($b[0]), $cm($b[1])];
                $n = (int) ceil(hypot($x2 - $x1, $z2 - $z1) / $step);

                for ($k = 0; $k <= $n; $k++) {
                    [$x, $z] = [$x1 + (($x2 - $x1) * $k) / $n, $z1 + (($z2 - $z1) * $k) / $n];
                    $out[] = [$cm($x - $step / 2), $cm($z - $step / 2), $cm($x + $step / 2), $cm($z + $step / 2), $r['id']];
                }
            }
        }

        $cut = $floor['cut'] ?? 0;

        foreach ($cut ? self::CORNERS : [] as [$sx, $sz]) {
            for ($row = 0; $row * $step < $cut; $row++) {
                $long = $cut - $row * $step;
                [$z1, $z2] = $sz < 0 ? [$row * $step, ($row + 1) * $step] : [$floor['depth'] - ($row + 1) * $step, $floor['depth'] - $row * $step];
                $out[] = [$cm($sx < 0 ? 0 : $floor['width'] - $long), $cm($z1), $cm($sx < 0 ? $long : $floor['width']), $cm($z2), $floor['id'].'/cut'];
            }
        }

        return $out;
    }

    /**
     * The floor a piece takes: one box, and of a round table a few, so that one can walk and sit where its corners
     * would be.
     *
     * @param  array<string, mixed>  $piece
     * @param  array<string, mixed>  $kind
     * @return list<array{0: float, 1: float, 2: float, 3: float, 4: string}>
     */
    private static function blocksOf(array $piece, array $kind): array
    {
        $all = [...self::footprint($piece, $kind), $piece['id']];

        if (! ($kind['round'] ?? false) || ! self::isSquare($piece['turn'] ?? 0)) {
            return [$all];
        }

        [$mx, $mz, $w, $d] = [($all[0] + $all[2]) / 2, ($all[1] + $all[3]) / 2, $all[2] - $all[0], $all[3] - $all[1]];
        $power = $w === $d ? 2 : 2.6;

        return array_map(static function (int $n) use ($mx, $mz, $w, $d, $power, $piece): array {
            $half = ($d / 2) * (1 - abs(($n - 4) / 4.5) ** $power) ** (1 / $power);

            return [$mx + (($n - 4.5) / 9) * $w, $mz - $half, $mx + (($n - 3.5) / 9) * $w, $mz + $half, $piece['id']];
        }, range(0, 8));
    }

    /**
     * How far a place lies from the nearest edge of a piece, however that is turned; 0 on it.
     *
     * @param  array<string, mixed>  $seat
     * @param  array<string, mixed>  $piece
     */
    private static function beside(array $seat, array $piece): float
    {
        [$x, $z] = self::turned($seat['x'] - $piece['x'], $seat['z'] - $piece['z'], -($piece['turn'] ?? 0));
        $boxes = self::blocksOf(['id' => $piece['id'], 'x' => 0, 'z' => 0], Catalogue::furniture()[$piece['kind']]);

        return min(array_map(static fn (array $b): float => hypot(max($b[0] - $x, 0, $x - $b[2]), max($b[1] - $z, 0, $z - $b[3])), $boxes));
    }

    /**
     * @param  array<string, mixed>  $entrance
     * @return list<array{0: float, 1: float, 2: float, 3: float, 4: string}>
     */
    private static function piers(array $entrance): array
    {
        $turn = $entrance['turn'] ?? 0;
        $wide = Catalogue::furniture()['entrance']['w'];
        [$w, $d] = abs((int) floor($turn / 90 + 0.5)) % 2 === 0 ? [self::PIER['w'], self::PIER['d']] : [self::PIER['d'], self::PIER['w']];

        return array_map(static function (int $side) use ($entrance, $turn, $wide, $w, $d): array {
            [$x, $z] = self::turned($side * ($wide / 2 + self::PIER['w'] / 2), 0.1, $turn);

            return [HouseRule::cm($entrance['x'] + $x - $w / 2), HouseRule::cm($entrance['z'] + $z - $d / 2), HouseRule::cm($entrance['x'] + $x + $w / 2), HouseRule::cm($entrance['z'] + $z + $d / 2), $entrance['id']];
        }, [-1, 1]);
    }

    /**
     * @param  array<string, mixed>  $piece
     * @param  array<string, mixed>  $kind
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private static function footprint(array $piece, array $kind): array
    {
        [$c, $s] = [abs(cos(self::rad($piece['turn'] ?? 0))), abs(sin(self::rad($piece['turn'] ?? 0)))];
        [$w, $d] = [$kind['w'] * $c + $kind['d'] * $s, $kind['w'] * $s + $kind['d'] * $c];

        return [$piece['x'] - $w / 2, $piece['z'] - $d / 2, $piece['x'] + $w / 2, $piece['z'] + $d / 2];
    }

    /** @return array{0: float, 1: float} a point turned with its piece */
    private static function turned(float|int $x, float|int $z, float|int $turn): array
    {
        [$c, $s] = [cos(self::rad($turn)), sin(self::rad($turn))];

        return [$x * $c + $z * $s, $z * $c - $x * $s];
    }

    private static function rad(float|int $degrees): float
    {
        return ($degrees * M_PI) / 180;
    }

    private static function isSquare(float|int $turn): bool
    {
        return fmod($turn, 90) == 0;
    }

    /**
     * A rectangle whose corners are cut at 45 degrees, as points, going round from the back on the left.
     *
     * @return list<array{0: float, 1: float}>
     */
    private static function outline(float|int $x, float|int $z, float|int $w, float|int $d, float|int $cut): array
    {
        $points = [[$x, $z], [$x + $w, $z], [$x + $w, $z + $d], [$x, $z + $d]];

        foreach (self::CORNERS as [$sx, $sz]) {
            [$cx, $cz] = [$sx < 0 ? $x : $x + $w, $sz < 0 ? $z : $z + $d];
            $keep = static fn (array $p): float|int => $sx * ($cx - $p[0]) + $sz * ($cz - $p[1]) - $cut;
            $out = [];

            foreach ($points as $n => $p) {
                $q = $points[($n + 1) % count($points)];
                [$a, $b] = [$keep($p), $keep($q)];

                if ($a >= 0) {
                    $out[] = $p;
                }

                if ($a * $b < 0) {
                    $out[] = [$p[0] + (($q[0] - $p[0]) * $a) / ($a - $b), $p[1] + (($q[1] - $p[1]) * $a) / ($a - $b)];
                }
            }

            $points = $out;
        }

        return $points;
    }

    /** @param  list<array{0: float, 1: float}>  $outline */
    private static function within(array $outline, float|int $x, float|int $z, float $rim): bool
    {
        foreach ($outline as $n => $p) {
            $q = $outline[($n + 1) % count($outline)];
            $long = hypot($q[0] - $p[0], $q[1] - $p[1]);

            if ($long >= 1e-6 && (($q[0] - $p[0]) * ($z - $p[1]) - ($q[1] - $p[1]) * ($x - $p[0])) / $long < $rim - 1e-6) {
                return false;
            }
        }

        return true;
    }

    /** What the walls of a room are when nothing is said. @param  array<string, mixed>  $room */
    private static function wallOf(array $room, string $side): string
    {
        return $room['walls'][$side] ?? ['open' => 'glass', 'corridor' => 'open', 'reception' => 'open', 'lounge' => 'half'][$room['kind']] ?? 'solid';
    }

    /**
     * @param  array<string, mixed>  $floor
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>|null}> every piece with the room it is of
     */
    private static function allPieces(array $floor): array
    {
        $all = [];

        foreach ($floor['rooms'] as $room) {
            foreach ($room['pieces'] ?? [] as $piece) {
                $all[] = [$piece, $room];
            }
        }

        foreach ($floor['pieces'] ?? [] as $piece) {
            $all[] = [$piece, null];
        }

        return $all;
    }

    private function once(string $id, string $what): void
    {
        if (isset($this->ids[$id])) {
            $this->say('twice', $what, $id, "{$what} {$id}: twice");
        }

        $this->ids[$id] = true;
    }

    private function say(string $code, string $on, string $id, string $line, ?string $other = null): void
    {
        $this->found[] = compact('code', 'on', 'id', 'other', 'line');
    }
}
