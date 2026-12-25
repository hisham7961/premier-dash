<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/**
 * A layout as somebody wrote it, read into one that can be kept: every key known, every number and list bounded, names
 * text and nothing else. What a room is of (its set, its place on the floor, the measures of the house) is taken from
 * the layout it began from and never from what was sent; so whatever was there can be taken out and put back. Whatever
 * is changed is by hand from then on, until it is given back: then it is laid at once as the office would lay it.
 */
final class LayoutBody
{
    public const ROOMS = 20;

    public const PIECES = 120;

    /** Metres a house may have along each side. */
    public const LONG = 40;

    /** Metres a corner of a house or a room may be cut. */
    public const CUT = 4;

    /** Names of an own thing begin otherwise than those the office gives itself. */
    private const ID = '/^[a-z][a-z0-9_-]{0,23}$/D';

    private const PIECE = '/^[a-z0-9][a-z0-9_.-]{0,55}$/D';

    /** What an answer carries beside it is taken back and not read. */
    private const TOLD = ['id', 'version', 'house', 'next', 'label', 'label_ar', 'named', 'set', 'slot', 'for', 'auto'];

    /** @var list<string> */
    private array $problems = [];

    /** @var array<string, array<string, mixed>> */
    private array $rooms = [];

    /** @var array<string, array<string, mixed>> rooms and floors of the version it began from, by their ids */
    private array $began = [];

    /** @var array<string, true> pieces that may have a number of the office, because they had it before */
    private array $pieces = [];

    /** @var list<array{0: 'office'|'floor'|'room', 1: string|null}> what is given back to the office, the rooms first */
    private array $back = [];

    /**
     * @param  array<string, mixed>  $sent
     * @param  array<string, mixed>  $base  the layout as it was written last
     * @param  list<int>  $departments  that are open in the office
     * @param  array<string, mixed>|null  $began  the version the draft began from, where that is another one
     * @return array{0: array<string, mixed>, 1: list<string>} the layout, and what cannot be read in it
     */
    public static function read(array $sent, array $base, array $departments, ?array $began = null): array
    {
        $read = new self;

        foreach ([...$base['floors'], ...$began['floors'] ?? []] as $floor) {
            $read->rooms += array_column($floor['rooms'], null, 'id');
            $read->pieces += array_fill_keys(array_column(array_merge($floor['pieces'] ?? [], ...array_map(static fn (array $room): array => $room['pieces'] ?? [], $floor['rooms'])), 'id'), true);
        }

        foreach (($began ?? $base)['floors'] as $floor) {
            $read->began += [$floor['id'] => $floor] + array_column($floor['rooms'], null, 'id');
        }

        $layout = $read->givenBack($read->whole($sent, $base, $departments));

        return [$read->problems === [] ? $layout : $base, array_values(array_unique($read->problems))];
    }

    /**
     * What tells a building from others.
     *
     * @param  array<string, mixed>  $sent
     * @return array<string, string>|null null where a word of it is not known
     */
    public static function character(array $sent): ?array
    {
        foreach ($sent as $key => $one) {
            if (! in_array($one, Catalogue::CHARACTER[$key] ?? [], true)) {
                return null;
            }
        }

        return $sent;
    }

    /**
     * A layout with the mark set or taken away. What is given back is laid anew by its set ({@see Blueprint}), so that
     * the walls and the furniture are those of the rule again.
     *
     * @param  array<string, mixed>  $body
     * @param  'office'|'floor'|'room'  $scope
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public static function marked(array $body, string $scope, ?string $id, bool $byHand): array
    {
        $mark = static fn (array $one): array => $byHand ? ['hand' => true] + $one : array_diff_key($one, ['hand' => 0]);
        // What was built by hand has no set and no place of its own, so the office cannot lay it.
        $isOfTheOffice = static fn (array $room): bool => ($room['set'] ?? null) !== null && ($room['slot'] ?? null) !== null;

        $laidAnew = static fn (array $floor): array => ['rooms' => array_map(static fn (array $room): array => $room + (($room['hand'] ?? false) ? [] : ['relay' => true]), $floor['rooms'])] + $floor;

        if ($scope === 'office') {
            // From now on the mark is about the floors there are now, also those the office opened under it.
            $floors = array_map(static fn (array $floor): array => array_diff_key($floor, ['auto' => 0]), $body['floors']);

            return [['floors' => $byHand ? $floors : array_map(static fn (array $floor): array => ($floor['hand'] ?? false) ? $floor : $laidAnew($floor), $floors)] + $mark($body), []];
        }

        foreach ($body['floors'] as $n => $floor) {
            if ($scope === 'floor' && $floor['id'] === $id) {
                if (! $byHand && ! array_all($floor['rooms'], $isOfTheOffice)) {
                    return [$body, ['has_a_room_of_ones_own']];
                }

                $body['floors'][$n] = $byHand ? $mark($floor) : $laidAnew($mark($floor));

                return [$body, []];
            }

            foreach ($scope === 'room' ? $floor['rooms'] : [] as $m => $room) {
                if ($room['id'] === $id) {
                    if (! $byHand && ! $isOfTheOffice($room)) {
                        return [$body, ['is_a_room_of_ones_own']];
                    }

                    $body['floors'][$n]['rooms'][$m] = $mark($room) + (! $byHand && ($room['hand'] ?? false) ? ['relay' => true] : []);

                    return [$body, []];
                }
            }
        }

        return [$body, [$scope === 'floor' ? 'floor_is_not_there' : 'room_is_not_there']];
    }

    /** A name somebody typed: one line of text, or null where it is none. */
    public static function name(mixed $name, int $long = 80): ?string
    {
        $name = is_string($name) && mb_check_encoding($name, 'UTF-8') ? trim((string) preg_replace('/\s+/u', ' ', $name)) : '';

        return $name === '' || mb_strlen($name) > $long || preg_match('/[\p{Cc}\p{Cf}]/u', $name) === 1 ? null : $name;
    }

    /**
     * Pieces of furniture, each with its kind, its middle and its turn.
     *
     * @return list<array<string, mixed>>
     */
    private function pieces(mixed $sent): array
    {
        if (! is_array($sent) || ! array_is_list($sent) || count($sent) > self::PIECES) {
            $this->problems[] = 'too_much_in_a_room';

            return [];
        }

        return array_map(function (mixed $one): array {
            $one = $this->known($one, ['id', 'kind', 'x', 'z', 'turn', 'tint']);
            $turn = $this->number($one['turn'] ?? 0, -360, 360);

            if (preg_match(self::PIECE, $id = $this->word($one['id'] ?? null)) !== 1) {
                $this->problems[] = 'id_cannot_be_read';
            } elseif (! isset($this->pieces[$id]) && preg_match('/^[rf]\d+\./', $id) === 1) {
                // The office gives it to a piece of a room or floor it lays later.
                $this->problems[] = 'id_is_the_offices_own';
            }

            if (! isset(Catalogue::furniture()[$this->word($one['kind'] ?? null)]) || (isset($one['tint']) && ! in_array($one['tint'], Catalogue::TINTS, true))) {
                $this->problems[] = 'kind_not_known';
            }

            return ['id' => $one['id'] ?? '', 'kind' => $one['kind'] ?? '', 'x' => $this->number($one['x'] ?? null, -1, self::LONG), 'z' => $this->number($one['z'] ?? null, -1, self::LONG)]
                + ($turn == 0 ? [] : ['turn' => $turn]) + (isset($one['tint']) ? ['tint' => $one['tint']] : []);
        }, $sent);
    }

    /**
     * @param  array<string, mixed>  $sent
     * @param  array<string, mixed>  $base
     * @param  list<int>  $departments
     * @return array<string, mixed>
     */
    private function whole(array $sent, array $base, array $departments): array
    {
        $sent = $this->known($sent, ['floors', 'character', 'hand']);
        $floors = $sent['floors'] ?? null;

        if (! is_array($floors) || ! array_is_list($floors) || $floors === [] || count($floors) > LayoutPlanner::FLOORS) {
            $this->problems[] = 'floors_not_counted';

            return $base;
        }

        $was = array_column($base['floors'], null, 'id') + array_filter($this->began, static fn (array $one): bool => isset($one['rooms']));
        $character = array_key_exists('character', $sent) && is_array($sent['character']) ? self::character($sent['character']) : ($base['character'] ?? []);

        if ($character === null) {
            $this->problems[] = 'character_not_known';
        }

        $floors = array_map(fn (mixed $one): array => $this->floor($one, $was, $departments), $floors);
        $outlines = array_unique(array_map(static fn (array $one): string => json_encode([$one['width'], $one['depth'], $one['cut']]), $floors));

        if (count($outlines) > 1) {
            $this->problems[] = 'floors_differ';
        }

        if ($this->problems !== []) {
            return $base;
        }

        $house = ['width' => $floors[0]['width'], 'depth' => $floors[0]['depth']] + $base['house'];

        if ($house['width'] != $base['house']['width']) {
            $house['side'] = HouseRule::cm(max(0, min($house['side'], ($house['width'] - Catalogue::set($house['lantern'])['w']) / 2 - Catalogue::house()['way'])));
        }

        $hand = $this->yes($sent['hand'] ?? ($base['hand'] ?? false));

        if (! $hand && ($base['hand'] ?? false)) {
            $this->back[] = ['office', null];
        }

        return array_filter(['hand' => $hand || ($base['hand'] ?? false), 'character' => $character]) + ['house' => $house, 'next' => $base['next'], 'floors' => $floors];
    }

    /**
     * @param  array<string, array<string, mixed>>  $was
     * @param  list<int>  $departments
     * @return array<string, mixed>
     */
    private function floor(mixed $sent, array $was, array $departments): array
    {
        $sent = $this->known($sent, ['id', 'width', 'depth', 'cut', 'rooms', 'pieces', 'hand', 'names']);
        $id = $this->id($sent['id'] ?? null, isset($was[$this->word($sent['id'] ?? null)]));
        $before = $was[$id] ?? null;

        if (! is_array($sent['rooms'] ?? null) || ! array_is_list($sent['rooms']) || count($sent['rooms']) > self::ROOMS) {
            $this->problems[] = 'too_many_rooms';
            $sent['rooms'] = [];
        }

        $floor = [
            'id' => $id, 'width' => $this->number($sent['width'] ?? null, 6, self::LONG), 'depth' => $this->number($sent['depth'] ?? null, 6, self::LONG), 'cut' => $this->number($sent['cut'] ?? 0, 0, self::CUT),
            'rooms' => array_map(fn (mixed $one): array => $this->room($one, $departments), $sent['rooms']), 'pieces' => $this->pieces($sent['pieces'] ?? []),
        ];
        $walls = static fn (array $one): array => [$one['width'], $one['depth'], $one['cut'] ?? 0, $one['pieces'] ?? [], array_map(static fn (array $room): array => array_intersect_key($room, ['id' => 0, 'x' => 0, 'z' => 0, 'w' => 0, 'd' => 0, 'cut' => 0, 'walls' => 0, 'doors' => 0]), $one['rooms'])];
        $changed = $before === null || $walls($before) != $walls($floor);
        $isAsItBegan = isset($this->began[$id]['rooms']) && $walls($this->began[$id]) == $walls($floor);

        return array_filter(['hand' => $this->isByHand('floor', $id, $changed && ! $isAsItBegan, $sent['hand'] ?? null, ($isAsItBegan ? $this->began[$id] : $before)['hand'] ?? false), 'auto' => ! $changed && ($before['auto'] ?? false), 'names' => array_key_exists('names', $sent) ? $this->names($sent['names']) : ($before['names'] ?? null)]) + $floor;
    }

    /**
     * @param  list<int>  $departments
     * @return array<string, mixed>
     */
    private function room(mixed $sent, array $departments): array
    {
        $sent = $this->known($sent, ['id', 'kind', 'x', 'z', 'w', 'd', 'cut', 'trade', 'walls', 'doors', 'pieces', 'finish', 'tint', 'department', 'hand', 'names']);
        $before = $this->rooms[$this->word($sent['id'] ?? null)] ?? null;
        $kind = $this->word($sent['kind'] ?? null);
        $department = $sent['department'] ?? null;

        foreach ([[$kind, Catalogue::ROOM_KINDS], [$sent['trade'] ?? null, [null, ...array_keys(Catalogue::trades())]], [$sent['finish'] ?? null, [null, ...Catalogue::FINISHES]], [$sent['tint'] ?? null, [null, ...Catalogue::TINTS]]] as [$one, $known]) {
            if (! in_array($one, $known, true)) {
                $this->problems[] = 'kind_not_known';
            }
        }

        if ($department !== null && (! is_int($department) || ! in_array($department, [...$departments, $before['department'] ?? 0], true))) {
            $this->problems[] = 'department_is_not_here';
        }

        $walls = is_array($sent['walls'] ?? []) ? $sent['walls'] ?? [] : ['?' => '?'];

        if (array_diff(array_keys($walls), Catalogue::SIDES) !== [] || array_any($walls, static fn (mixed $one): bool => ! in_array($one, Catalogue::WALL_KINDS, true))) {
            $this->problems[] = 'walls_not_known';
        }

        $doors = $sent['doors'] ?? [];

        if (! is_array($doors) || ! array_is_list($doors) || count($doors) > 6) {
            $this->problems[] = 'doors_not_known';
            $doors = [];
        }

        $room = array_filter([
            'id' => $this->id($sent['id'] ?? null, $before !== null), 'kind' => $kind,
            'x' => $this->number($sent['x'] ?? null, 0, self::LONG), 'z' => $this->number($sent['z'] ?? null, 0, self::LONG), 'w' => $this->number($sent['w'] ?? null, 1, self::LONG), 'd' => $this->number($sent['d'] ?? null, 1, self::LONG),
            'cut' => isset($sent['cut']) ? $this->number($sent['cut'], 0, self::CUT) : null, 'trade' => $sent['trade'] ?? null, 'walls' => $walls,
            'doors' => array_map(fn (mixed $one): array => $this->door($one), $doors), 'pieces' => $this->pieces($sent['pieces'] ?? []), 'finish' => $sent['finish'] ?? null, 'tint' => $sent['tint'] ?? null,
        ], static fn (mixed $one): bool => $one !== null);
        $dressed = static fn (array $one): array => array_intersect_key($one, ['kind' => 0, 'trade' => 0, 'pieces' => 0, 'finish' => 0, 'tint' => 0, 'x' => 0, 'z' => 0, 'w' => 0, 'd' => 0]);

        $began = $this->began[$room['id']] ?? null;
        $isAsItBegan = $began !== null && ! isset($began['rooms']) && $dressed($began) == $dressed($room);

        return array_filter([
            'set' => $before['set'] ?? null, 'slot' => $before['slot'] ?? null, 'department' => $department,
            'for' => match (true) {
                $department !== null => ($before['for'] ?? null) === 'own' && ($before['department'] ?? null) === $department ? 'own' : 'department',
                in_array($before['for'] ?? 'department', ['department', 'own'], true) => ['meeting' => 'meeting', 'lounge' => 'rest', 'reception' => 'welcome', 'shared' => 'shared'][$kind] ?? 'other',
                default => $before['for'],
            },
            'hand' => $this->isByHand('room', $room['id'], ! $isAsItBegan && ($before === null || $dressed($before) != $dressed($room)), $sent['hand'] ?? null, ($isAsItBegan ? $began : $before)['hand'] ?? false),
            'names' => array_key_exists('names', $sent) ? $this->names($sent['names']) : ($before['names'] ?? null),
        ], static fn (mixed $one): bool => $one !== null && $one !== false) + $room;
    }

    /**
     * @param  'floor'|'room'  $scope
     * @param  mixed  $sent  the mark as it was sent, null where none was
     */
    private function isByHand(string $scope, string $id, bool $changed, mixed $sent, bool $was): bool
    {
        $wanted = $this->yes($sent ?? $was);

        if (! $changed && $was && ! $wanted) {
            $scope === 'room' ? array_unshift($this->back, [$scope, $id]) : $this->back[] = [$scope, $id];
        }

        return $changed || $was || $wanted;
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array<string, mixed>
     */
    private function givenBack(array $layout): array
    {
        if ($this->problems !== [] || $this->back === []) {
            return $layout;
        }

        foreach ($this->back as [$scope, $id]) {
            [$layout, $problems] = self::marked($layout, $scope, $id, false);
            $this->problems = [...$this->problems, ...$problems];
        }

        if ($this->problems !== []) {
            return $layout;
        }

        $house = new Blueprint($layout);
        $house->mend();

        return $house->layout();
    }

    /** @return array<string, mixed> */
    private function door(mixed $sent): array
    {
        $sent = $this->known($sent, ['side', 'at', 'width', 'leaf']);

        if (! in_array($sent['side'] ?? null, Catalogue::SIDES, true)) {
            $this->problems[] = 'doors_not_known';
        }

        return ['side' => $sent['side'] ?? 's', 'at' => $this->number($sent['at'] ?? null, 0, self::LONG), 'width' => $this->number($sent['width'] ?? null, 0.5, 6)] + (isset($sent['leaf']) ? ['leaf' => $this->yes($sent['leaf'])] : []);
    }

    /** @return array{en: string, ar: string}|null */
    private function names(mixed $sent): ?array
    {
        if ($sent === null) {
            return null;
        }

        $sent = $this->known($sent, ['en', 'ar']);
        [$en, $ar] = [self::name($sent['en'] ?? null), self::name($sent['ar'] ?? null)];

        if (($en ?? $ar) === null || ($en === null && ($sent['en'] ?? '') !== '') || ($ar === null && ($sent['ar'] ?? '') !== '')) {
            $this->problems[] = 'name_cannot_be_read';

            return null;
        }

        return ['en' => $en ?? $ar, 'ar' => $ar ?? $en];
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function known(mixed $sent, array $keys): array
    {
        if (! is_array($sent) || array_diff(array_map(strval(...), array_keys($sent)), $keys, self::TOLD) !== []) {
            $this->problems[] = 'word_not_known';

            return [];
        }

        return $sent;
    }

    private function id(mixed $id, bool $isKnown): string
    {
        $id = $this->word($id);

        if (! $isKnown && preg_match(self::ID, $id) !== 1) {
            $this->problems[] = 'id_cannot_be_read';
        } elseif (! $isKnown && preg_match('/^[rf]\d+$/D', $id) === 1) {
            $this->problems[] = 'id_is_the_offices_own';
        }

        return $id;
    }

    private function word(mixed $word): string
    {
        return is_string($word) ? $word : '';
    }

    private function yes(mixed $yes): bool
    {
        if (! is_bool($yes)) {
            $this->problems[] = 'word_not_known';
        }

        return $yes === true;
    }

    private function number(mixed $n, float|int $from, float|int $to): float|int
    {
        if ((! is_int($n) && ! is_float($n)) || ! is_finite($n) || $n < $from || $n > $to) {
            $this->problems[] = 'measure_out_of_bounds';

            return $from;
        }

        return HouseRule::cm($n);
    }
}
