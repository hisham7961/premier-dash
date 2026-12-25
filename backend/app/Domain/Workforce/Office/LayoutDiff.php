<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/** What is different between two versions of a house, by floors and rooms, counted from what stands in each. */
final class LayoutDiff
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{floors: array{added: list<string>, removed: list<string>}, rooms: list<array<string, mixed>>, building: list<string>}
     */
    public static function between(array $before, array $after): array
    {
        [$from, $to] = [self::rooms($before), self::rooms($after)];
        $floors = static fn (array $one): array => array_column($one['floors'], 'id');
        $rooms = [];

        foreach ($from + $to as $id => $any) {
            [$a, $b] = [$from[$id] ?? null, $to[$id] ?? null];
            $changes = match (true) {
                $a === null => ['added'],
                $b === null => ['removed'],
                default => array_keys(array_filter([
                    'moved' => $a['floor'] !== $b['floor'] || [$a['x'], $a['z']] != [$b['x'], $b['z']],
                    'resized' => [$a['w'], $a['d']] != [$b['w'], $b['d']],
                    'grown' => ($a['set'] ?? null) !== ($b['set'] ?? null),
                    'furnished' => self::pieces($a) != self::pieces($b),
                    'renamed' => ($a['names'] ?? null) != ($b['names'] ?? null),
                    'of_another_department' => ($a['department'] ?? null) !== ($b['department'] ?? null),
                    'mode' => ($a['hand'] ?? false) !== ($b['hand'] ?? false),
                ])),
            };

            if ($changes !== []) {
                $rooms[] = ['room' => (string) $id, 'floor' => ($b ?? $a)['floor'], 'changes' => $changes, 'desks' => ['from' => self::desks($a), 'to' => self::desks($b)], 'pieces' => ['from' => count($a['pieces'] ?? []), 'to' => count($b['pieces'] ?? [])]];
            }
        }

        return [
            'floors' => ['added' => array_values(array_diff($floors($after), $floors($before))), 'removed' => array_values(array_diff($floors($before), $floors($after)))],
            'rooms' => $rooms,
            'building' => array_keys(array_filter([
                'character' => ($before['character'] ?? []) != ($after['character'] ?? []),
                'measures' => $before['house'] != $after['house'],
                'mode' => ($before['hand'] ?? false) !== ($after['hand'] ?? false),
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array<string, array<string, mixed>>
     */
    private static function rooms(array $layout): array
    {
        $rooms = [];

        foreach ($layout['floors'] as $floor) {
            foreach ($floor['rooms'] as $room) {
                $rooms[$room['id']] = ['floor' => $floor['id']] + $room;
            }
        }

        return $rooms;
    }

    /** @param  array<string, mixed>|null  $room */
    private static function desks(?array $room): int
    {
        return count(Blueprint::desksIn($room['pieces'] ?? []));
    }

    /**
     * Each piece by its place in the room, so that a room that only stands elsewhere has the same furniture.
     *
     * @param  array<string, mixed>  $room
     * @return array<string, list<mixed>>
     */
    private static function pieces(array $room): array
    {
        $pieces = [];

        foreach ($room['pieces'] ?? [] as $one) {
            $pieces[$one['id']] = [$one['kind'], HouseRule::cm($one['x'] - $room['x']), HouseRule::cm($one['z'] - $room['z']), $one['turn'] ?? 0, $one['tint'] ?? null];
        }

        ksort($pieces);

        return $pieces;
    }
}
