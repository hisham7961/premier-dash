<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/**
 * Where in the house somebody is drawn now: at their desk, at the table of a meeting, or before the wall of the
 * reviews. Of one house and one moment; each place is given once.
 */
final class OfficePlaces
{
    /** @var array<string, array{floor: string, room: string, seat: string, by_hand: bool}> the desks, by `d12` and by `p7` for a colleague */
    private array $desks = [];

    /** @var array<string, string> the floor of each room */
    private array $floors = [];

    /** @var array<string, list<string>> the places at the tables of each room, in the order they are filled */
    private array $tables = [];

    /** @var list<array{room: string, piece: string, seats: list<string>}> the walls of the reviews, that of the audit first */
    private array $walls = [];

    /** @var array<string, true> */
    private array $taken = [];

    /** @param  array{layout: array<string, mixed>, seats: list<array<string, mixed>>}|null  $house  as `Seats::of` gives it */
    public function __construct(?array $house)
    {
        $furniture = Catalogue::furniture();
        $walls = [];

        foreach ($house['layout']['floors'] ?? [] as $floor) {
            foreach ($floor['rooms'] as $room) {
                $this->floors[$room['id']] = $floor['id'];
                $tables = [];

                foreach ($room['pieces'] ?? [] as $piece) {
                    $order = $furniture[$piece['kind']]['order'] ?? null;

                    if ($order !== null) {
                        $tables[] = array_map(static fn (string $key): string => $piece['id'].':'.$key, $order);
                    } elseif ($piece['kind'] === 'review_wall') {
                        $walls[$room['kind'] === 'audit' ? 0 : 1][] = ['room' => $room['id'], 'piece' => $piece['id'], 'seats' => array_map(static fn (array $seat): string => $piece['id'].':'.$seat['key'], $furniture['review_wall']['seats'])];
                    }
                }

                // Of several tables the one with most places comes first, as `tableOf` of the engine has it.
                usort($tables, static fn (array $a, array $b): int => count($b) <=> count($a));
                $this->tables[$room['id']] = array_merge(...$tables);
            }
        }

        ksort($walls);
        $this->walls = array_merge(...$walls);

        foreach ($house['seats'] ?? [] as $one) {
            if (isset($this->floors[$one['room']])) {
                $this->desks[$one['deployment'] === null ? 'p'.$one['person'] : 'd'.$one['deployment']] = ['floor' => $this->floors[$one['room']], 'room' => $one['room'], 'seat' => $one['seat'], 'by_hand' => (bool) ($one['by_hand'] ?? false)];
            }
        }
    }

    /** @return array{floor: string, room: string, seat: string, by_hand: bool}|null */
    public function desk(string $key): ?array
    {
        return $this->desks[$key] ?? null;
    }

    /** @return array{room: string, seat: string}|null the next free place at the table of a room */
    public function atTheTable(?string $room): ?array
    {
        return $room === null ? null : $this->next($room, $this->tables[$room] ?? []);
    }

    /** @return array{room: string, seat: string}|null */
    public function atTheWall(): ?array
    {
        foreach ($this->walls as $wall) {
            if (($found = $this->next($wall['room'], $wall['seats'])) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** The wall on which the looks that wait are hung. */
    public function wall(): ?string
    {
        return $this->walls[0]['piece'] ?? null;
    }

    /** @return array<string, string> */
    public function floors(): array
    {
        return $this->floors;
    }

    /**
     * @param  list<string>  $seats
     * @return array{room: string, seat: string}|null
     */
    private function next(string $room, array $seats): ?array
    {
        $seat = array_find($seats, fn (string $one): bool => ! isset($this->taken[$one]));

        if ($seat === null) {
            return null;
        }

        $this->taken[$seat] = true;

        return ['room' => $room, 'seat' => $seat];
    }
}
