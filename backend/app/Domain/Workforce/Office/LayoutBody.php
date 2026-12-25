<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/**
 * A layout as somebody wrote it, read into one that can be kept: every key known, every number and list bounded, names
 * text and nothing else. What a room is of (its set, its place on the floor, the measures of the house) is taken from
 * the layout it began from and never from what was sent. Whatever differs from there is by hand from then on.
 */
final class LayoutBody
{
    public const ROOMS = 20;

    public const PIECES = 120;

    /** Metres a house may have along each side. */
    public const LONG = 40;

    /** Names of an own thing begin otherwise than those the office gives itself. */
    private const ID = '/^[a-z][a-z0-9_-]{0,23}$/D';

    private const PIECE = '/^[a-z0-9][a-z0-9_.-]{0,55}$/D';

    /** What an answer carries beside it is taken back and not read. */
    private const TOLD = ['id', 'version', 'house', 'next', 'label', 'label_ar', 'named', 'set', 'slot', 'for', 'auto'];

    /** @var list<string> */
    private array $problems = [];

    /** @var array<string, array<string, mixed>> */
    private array $rooms = [];

    /**
     * @param  array<string, mixed>  $sent
     * @param  array<string, mixed>  $base  the layout it began from
     * @param  list<int>  $departments  that are open in the office
     * @return array{0: array<string, mixed>, 1: list<string>} the layout, and what cannot be read in it
     */
    public static function read(array $sent, array $base, array $departments): array
    {
        $read = new self;

        foreach ($base['floors'] as $floor) {
            $read->rooms += array_column($floor['rooms'], null, 'id');
        }

        $layout = $read->whole($sent, $base, $departments);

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

            if (preg_match(self::PIECE, $this->word($one['id'] ?? null)) !== 1) {
                $this->problems[] = 'id_cannot_be_read';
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

        $was = array_column($base['floors'], null, 'id');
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

        return array_filter(['hand' => $this->yes($sent['hand'] ?? ($base['hand'] ?? false)), 'character' => $character]) + ['house' => $house, 'next' => $base['next'], 'floors' => $floors];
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
            'id' => $id, 'width' => $this->number($sent['width'] ?? null, 6, self::LONG), 'depth' => $this->number($sent['depth'] ?? null, 6, self::LONG), 'cut' => $this->number($sent['cut'] ?? 0, 0, 4),
            'rooms' => array_map(fn (mixed $one): array => $this->room($one, $departments), $sent['rooms']), 'pieces' => $this->pieces($sent['pieces'] ?? []),
        ];
        $walls = static fn (array $one): array => [$one['width'], $one['depth'], $one['cut'] ?? 0, $one['pieces'] ?? [], array_map(static fn (array $room): array => array_intersect_key($room, ['id' => 0, 'x' => 0, 'z' => 0, 'w' => 0, 'd' => 0, 'cut' => 0, 'walls' => 0, 'doors' => 0]), $one['rooms'])];
        $changed = $before === null || $walls($before) != $walls($floor);

        return array_filter(['hand' => $changed || $this->yes($sent['hand'] ?? ($before['hand'] ?? false)), 'auto' => ! $changed && ($before['auto'] ?? false), 'names' => array_key_exists('names', $sent) ? $this->names($sent['names']) : ($before['names'] ?? null)]) + $floor;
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
            'cut' => isset($sent['cut']) ? $this->number($sent['cut'], 0, 4) : null, 'trade' => $sent['trade'] ?? null, 'walls' => $walls,
            'doors' => array_map(fn (mixed $one): array => $this->door($one), $doors), 'pieces' => $this->pieces($sent['pieces'] ?? []), 'finish' => $sent['finish'] ?? null, 'tint' => $sent['tint'] ?? null,
        ], static fn (mixed $one): bool => $one !== null);
        $dressed = static fn (array $one): array => array_intersect_key($one, ['kind' => 0, 'trade' => 0, 'pieces' => 0, 'finish' => 0, 'tint' => 0, 'x' => 0, 'z' => 0, 'w' => 0, 'd' => 0]);

        return array_filter([
            'set' => $before['set'] ?? null, 'slot' => $before['slot'] ?? null, 'department' => $department,
            'for' => match (true) {
                $department !== null => ($before['for'] ?? null) === 'own' && ($before['department'] ?? null) === $department ? 'own' : 'department',
                in_array($before['for'] ?? 'department', ['department', 'own'], true) => ['meeting' => 'meeting', 'lounge' => 'rest', 'reception' => 'welcome', 'shared' => 'shared'][$kind] ?? 'other',
                default => $before['for'],
            },
            'hand' => $before === null || $dressed($before) != $dressed($room) || $this->yes($sent['hand'] ?? ($before['hand'] ?? false)),
            'names' => array_key_exists('names', $sent) ? $this->names($sent['names']) : ($before['names'] ?? null),
        ], static fn (mixed $one): bool => $one !== null && $one !== false) + $room;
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
