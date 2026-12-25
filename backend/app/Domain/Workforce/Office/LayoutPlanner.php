<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/**
 * Who needs a place, and the house as it stands, give the house and the desks. A pure function: no clock, no chance,
 * no database; the same answer twice.
 *
 * Whoever is not concerned stays where they are. Somebody new, moved or promoted gets the desk they had, then a free
 * one of their department; then a room of it grows to the next set, then a further room is opened, near the others,
 * then a floor. Only when the house is full does somebody sit with another department.
 *
 * In a full house those who have a desk keep it, and whoever came last finds none.
 *
 * What is by hand (the office, a floor, a room) keeps its walls and furniture. A desk is added in such a room only
 * where it fits without moving anything, and whoever arranges is told.
 */
final class LayoutPlanner
{
    public const FLOORS = 12;

    public const PLACES = 300;

    /** After so many days an empty room is given back. */
    public const EMPTY_DAYS = 30;

    /** How many of a department there are before its lead has a room apart. */
    private const LED = 3;

    /** How many floors departments nobody works in yet may open. */
    private const AHEAD = 3;

    /** Departments that belong together sit side by side. */
    private const TOGETHER = ['direction' => 0, 'strategy' => 0, 'finance' => 1, 'law' => 1, 'commerce' => 2, 'marketing' => 2, 'products' => 2, 'operations' => 3, 'data' => 3, 'people' => 3, 'audit' => 4];

    /** @var array<int, array{id: int, trade: string, open: bool, parent: int|null}> */
    private array $departments = [];

    /** @var array<string, array{room: string, seat: string, department: int|null, as: string, hand: bool}> */
    private array $seats = [];

    /** @var array<string, string> whose desk is taken, by desk */
    private array $taken = [];

    /** @var array<string, Occupant> */
    private array $people = [];

    /** @var array<string, int> how many sit in a room */
    private array $inRoom = [];

    /** @var list<array{what: string, room: string|null, who: string|null}> */
    private array $told = [];

    private function __construct(private readonly Needs $needs, private readonly Blueprint $house)
    {
        foreach ($needs->departments as $one) {
            $this->departments[$one['id']] = $one;
        }

        $this->people = array_column(array_map(static fn (Occupant $one): array => [$one->key, $one], $needs->occupants), 1, 0);
    }

    /**
     * @param  array{layout: array<string, mixed>|null, seats?: array<string, array{room: string, seat: string, department: int|null, as: string, hand: bool}>, empty?: array<string, string>}|null  $asItStands
     * @return array{layout: array<string, mixed>, seats: array<string, array{room: string, seat: string, department: int|null, as: string, hand: bool}>, empty: array<string, string>, told: list<array{what: string, room: string|null, who: string|null}>, without: list<string>}
     */
    public static function plan(Needs $needs, ?array $asItStands): array
    {
        return (new self($needs, new Blueprint($asItStands['layout'] ?? null)))->settled($asItStands['seats'] ?? [], $asItStands['empty'] ?? []);
    }

    /**
     * @param  array<string, array{room: string, seat: string, department: int|null, as: string, hand: bool}>  $before
     * @param  array<string, string>  $empty
     * @return array<string, mixed>
     */
    private function settled(array $before, array $empty): array
    {
        $without = array_slice([...array_keys(array_intersect_key($this->people, $before)), ...array_keys(array_diff_key($this->people, $before))], self::PLACES);
        $everybody = array_values(array_diff_key($this->people, array_flip($without)));

        if ($without !== []) {
            $this->tell('too_many_for_a_house');
        }

        $this->house->meetFor(count($everybody));
        $this->handOverRooms($everybody, $before);
        $left = $this->keepSeats($everybody, $before);
        $this->backToTheirDesks($left);

        foreach ($this->inOrder($left) as $home => $together) {
            $without = [...$without, ...$this->seat((string) $home, $together)];
        }

        $empty = $this->giveBack($empty);
        $this->house->mend();

        foreach ($this->needs->departments as $one) {
            if ($one['open'] && $this->house->roomsOf('department:'.$one['id']) === [] && $this->house->roomsOf('own:'.$one['id']) === []) {
                $this->openRoom('department:'.$one['id'], 2, ahead: true);
            }
        }

        $this->house->mend();

        return ['layout' => $this->house->layout(), 'seats' => $this->seats, 'empty' => array_intersect_key($empty, array_flip($this->house->roomIds())), 'told' => $this->told, 'without' => $without];
    }

    /**
     * The room of a closed department goes to the one that took over everybody in it: they stay at their desks.
     *
     * @param  list<Occupant>  $everybody
     * @param  array<string, array<string, mixed>>  $before
     */
    private function handOverRooms(array $everybody, array $before): void
    {
        $goes = [];

        foreach ($everybody as $one) {
            if (isset($before[$one->key])) {
                $goes[$before[$one->key]['room']][$one->home()] = $one->department;
            }
        }

        foreach ($goes as $room => $to) {
            $of = $this->house->room((string) $room);
            $home = array_key_first($to);

            if (count($to) === 1 && $home !== 'shared' && $of !== null && $of['for'] === 'department' && ! ($this->departments[$of['department']]['open'] ?? false)
                && ($this->tradeOf($home) === 'audit') === ($of['trade'] === 'audit')) {
                $this->house->giveTo((string) $room, (int) $to[$home], $this->tradeOf($home));
            }
        }
    }

    /**
     * Whoever still belongs where they sit stays there.
     *
     * @param  list<Occupant>  $everybody
     * @param  array<string, array<string, mixed>>  $before
     * @return list<Occupant> who needs a desk
     */
    private function keepSeats(array $everybody, array $before): array
    {
        $left = [];
        $risen = [];

        foreach ($everybody as $one) {
            $had = $before[$one->key] ?? null;
            $room = $had === null ? null : $this->house->room($had['room']);

            if ($room === null || isset($this->taken[$had['seat']]) || ! $this->house->hasDesk($had['room'], $had['seat'])) {
                $left[] = $one;

                continue;
            }

            $same = $had['department'] === $one->department;
            $isHome = $room['for'] === 'own' ? $same && $this->wishes($one) : $this->isHome($room, $one);

            if (($same && ($had['as'] === $one->as || $had['hand'])) || $isHome) {
                $this->sit($one, $had['room'], $had['seat'], $had['hand']);

                if (! $had['hand'] && $room['for'] !== 'own' && $had['as'] !== $one->as) {
                    $risen[] = $one;
                }

                continue;
            }

            $left[] = $one;
        }

        // Whoever leads now goes into a room apart where there is one, and else stays.
        foreach ($risen as $one) {
            $desk = $this->wishes($one) ? $this->roomApart($one) : null;

            if ($desk !== null) {
                $this->rise($one);
                $this->sit($one, ...$desk);
            }
        }

        return $left;
    }

    /**
     * Whoever comes back gets the desk they had, if it is free and still of their department.
     *
     * @param  list<Occupant>  $left
     */
    private function backToTheirDesks(array &$left): void
    {
        $left = array_values(array_filter($left, function (Occupant $one): bool {
            $room = $one->before === null ? null : $this->house->roomOfDesk($one->before);

            if ($room === null || isset($this->taken[$one->before]) || ! ($room['for'] === 'own' ? $room['department'] === $one->department && $this->wishes($one) : $this->isHome($room, $one))) {
                return true;
            }

            $this->sit($one, $room['id'], $one->before);

            return false;
        }));
    }

    /**
     * By where they sit, departments that belong together one after the other, the shared room last.
     *
     * @param  list<Occupant>  $left
     * @return array<string, list<Occupant>>
     */
    private function inOrder(array $left): array
    {
        $place = array_flip(array_keys($this->departments));
        $together = [];

        foreach ($this->needs->departments as $one) {
            $together[self::TOGETHER[$one['trade']] ?? 3] ??= $place[$one['id']];
        }

        $homes = [];

        foreach ($left as $one) {
            $homes[$one->home()][] = $one;
        }

        $rank = function (string $home) use ($place, $together): array {
            $of = $this->departmentOf($home);

            return $of === null || ! isset($this->departments[$of]) ? [PHP_INT_MAX, 0] : [$together[self::TOGETHER[$this->departments[$of]['trade']] ?? 3], $place[$of]];
        };
        uksort($homes, static fn (string $a, string $b): int => $rank($a) <=> $rank($b));

        return $homes;
    }

    /**
     * @param  list<Occupant>  $people  of one home
     * @return list<string> who found no place in the whole house
     */
    private function seat(string $home, array $people): array
    {
        $apart = array_filter($people, $this->wishes(...));
        $rest = array_values(array_filter($people, fn (Occupant $one): bool => ! $this->wishes($one)));
        $without = $this->desks($home, $rest);

        foreach ($apart as $one) {
            $desk = $this->roomApart($one);

            if ($desk !== null) {
                $this->sit($one, ...$desk);
            } else {
                $without = [...$without, ...$this->desks($home, [$one])];
            }
        }

        return $without;
    }

    /**
     * @param  list<Occupant>  $people
     * @return list<string>
     */
    private function desks(string $home, array $people): array
    {
        while ($people !== []) {
            $desk = $this->freeDesk($this->house->roomsOf($home));

            if ($desk !== null) {
                $this->sit(array_shift($people), ...$desk);

                continue;
            }

            $many = count($people);

            if ($this->grow($this->house->roomsOf($home), $many) || $this->addDesk($home, $people[0]) || $this->openRoom($home, $many)) {
                continue;
            }

            // The house is full by the rule. Empty rooms go first, then somebody sits with others.
            $this->house->pressed = true;

            if ($this->clearEmpty() || $this->grow($this->house->roomsOf($home), $many) || $this->openRoom($home, $many)) {
                continue;
            }

            foreach ([['department', 'shared'], ['audit']] as $kinds) {
                $rooms = array_values(array_filter($this->house->roomIds(), fn (string $id): bool => $this->isOneOf($id, $kinds)));
                $desk = $this->freeDesk($rooms) ?? ($this->grow($rooms, $many) ? $this->freeDesk($rooms) : null);

                if ($desk !== null) {
                    $one = array_shift($people);
                    $this->sit($one, ...$desk);
                    $this->tell('sits_with_others', $desk[0], $one->key);

                    continue 2;
                }
            }

            $this->tell('no_place_left');

            return array_map(static fn (Occupant $one): string => $one->key, $people);
        }

        return [];
    }

    /**
     * @param  list<string>  $rooms
     * @return array{0: string, 1: string}|null room and desk
     */
    private function freeDesk(array $rooms): ?array
    {
        foreach ($rooms as $room) {
            $desks = $this->house->desks($room);

            if (($this->inRoom[$room] ?? 0) < count($desks) || $this->house->isByHand($room)) {
                foreach ($desks as $desk) {
                    if (! isset($this->taken[$desk])) {
                        return [$room, $desk];
                    }
                }
            }
        }

        return null;
    }

    /**
     * One of the rooms becomes the next set that has a desk for as many of them as the floor allows. Where somebody
     * sits at a desk that was added there, only when the house is full.
     *
     * @param  list<string>  $rooms
     */
    private function grow(array $rooms, int $many): bool
    {
        foreach ($rooms as $id) {
            $room = $this->house->room($id);

            if ($this->house->isByHand($id) || $room['set'] === null || (! $this->house->pressed && array_any($this->seats, fn (array $seat): bool => $seat['room'] === $id && $this->house->isAdded($id, $seat['seat'])))) {
                continue;
            }

            $sizes = array_filter(Catalogue::family($this->familyOf($room)), fn (int $desks, string $set): bool => $desks > max(Catalogue::set($room['set'])['for'], $this->inRoom[$id] ?? 0), ARRAY_FILTER_USE_BOTH);
            $wanted = ($this->inRoom[$id] ?? 0) + $many;
            $people = $this->peopleOn($id);

            // The smallest that holds all, then smaller ones, from the largest down.
            uasort($sizes, static fn (int $a, int $b): int => [$a < $wanted, $a < $wanted ? -$a : $a] <=> [$b < $wanted, $b < $wanted ? -$b : $b]);

            foreach ($sizes as $set => $desks) {
                if ($people + min($many, $desks - ($this->inRoom[$id] ?? 0)) <= $this->house->bound() && $this->house->turnInto($id, $set)) {
                    $this->stayWithin($id);

                    return true;
                }
            }
        }

        return false;
    }

    /** Whoever sat at a desk that is no longer in the room takes a free one of it. */
    private function stayWithin(string $room): void
    {
        foreach ($this->seats as $who => $seat) {
            if ($seat['room'] === $room && ! $this->house->hasDesk($room, $seat['seat'])) {
                $this->rise($one = $this->people[$who]);
                $this->sit($one, ...$this->freeDesk([$room]));
            }
        }
    }

    /** One more desk in a room of theirs that is kept by hand, where nothing has to move for it. */
    private function addDesk(string $home, Occupant $for): bool
    {
        foreach ($this->house->roomsOf($home) as $id) {
            if ($this->house->isByHand($id) && $this->house->addDesk($id)) {
                $this->tell('desk_added', $id, $for->key);

                return true;
            }
        }

        return false;
    }

    /** A further room for a home, on the floor of the others if there is a place, then near them, then on a new floor. */
    private function openRoom(string $home, int $many, bool $ahead = false): bool
    {
        $department = $this->departmentOf($home);
        $trade = $this->tradeOf($home);
        $family = $home === 'shared' ? 'shared' : ($trade === 'audit' ? 'audit' : 'dept');
        $sizes = $this->house->pressed ? array_reverse(array_values(array_unique(array_map(static fn (int $n): int => min($n, $many), [1, 2, 3, 4, 6, 8])))) : [min(8, $many)];
        $beside = array_any($this->house->roomsOf($home), $this->house->isByHand(...));

        for ($turn = 0; $turn < 2; $turn++) {
            foreach ($sizes as $size) {
                foreach ($this->floorsFor($home, $trade) as $floor) {
                    if ($this->peopleOnFloor($floor) + ($ahead ? 0 : $size) > $this->house->bound()) {
                        continue;
                    }

                    $id = $this->house->put($floor, $family, $size, ['trade' => $home === 'shared' ? 'direction' : $trade, 'for' => $home === 'shared' ? 'shared' : 'department', 'department' => $department]);

                    if ($id !== null) {
                        if ($beside) {
                            $this->tell('room_opened', $id);
                        }

                        return true;
                    }
                }
            }

            if ($turn === 1 || ($ahead && $this->house->floorCount() >= self::AHEAD) || ! $this->house->newFloor($trade === 'direction')) {
                return false;
            }
        }

        return false;
    }

    /**
     * A room of their own: one that is free, else one more on a floor their department is on ({@see Blueprint::putOwn}). For the
     * direction also a smaller one elsewhere on its floor.
     *
     * @return array{0: string, 1: string}|null
     */
    private function roomApart(Occupant $one): ?array
    {
        $home = 'own:'.$one->department;
        $desk = $this->freeDesk($this->house->roomsOf($home));

        if ($desk !== null) {
            return $desk;
        }

        $trade = $this->tradeOf($home);
        $isDirection = $trade === 'direction';
        $as = ['trade' => $trade, 'for' => 'own', 'department' => $one->department];
        $floors = $isDirection ? $this->floorsFor($home, $trade) : $this->house->floorsOf('department:'.$one->department);

        for ($turn = 0; $turn < 2; $turn++) {
            foreach ($floors as $floor) {
                if ($this->peopleOnFloor($floor) >= $this->house->bound()) {
                    continue;
                }

                $id = $this->house->putOwn($floor, $as, $isDirection && ! $this->house->pressed);

                if ($id !== null) {
                    return [$id, $this->house->desks($id)[0]];
                }
            }

            if ($turn === 1 || ! $isDirection || $this->house->roomsOf('department:'.$one->department) !== [] || ! $this->house->newFloor(true)) {
                return null;
            }

            $floors = $this->floorsFor($home, $trade);
        }

        return null;
    }

    /**
     * Floors a home may have a room on, the best first: where it is already, where those are it belongs with, the
     * others, and the floor of the direction last. The direction is on top.
     *
     * @return list<string>
     */
    private function floorsFor(string $home, string $trade): array
    {
        $floors = $this->house->floorIds();
        $top = array_key_last($floors);

        if ($trade === 'direction') {
            return [$floors[$top]];
        }

        $of = $this->departmentOf($home);
        $parent = $this->departments[$of]['parent'] ?? null;
        $rank = [];

        foreach ($floors as $n => $id) {
            $best = 3;

            foreach ($this->house->homesOn($id) as $there) {
                $other = $this->departmentOf($there);
                $best = min($best, match (true) {
                    $there === $home || $there === 'own:'.$of => 0,
                    $other !== null && ($other === $parent || ($this->departments[$other]['parent'] ?? null) === $of || ($parent !== null && ($this->departments[$other]['parent'] ?? null) === $parent)) => 1,
                    $other !== null && $home !== 'shared' && (self::TOGETHER[$this->tradeOf($there)] ?? 3) === (self::TOGETHER[$trade] ?? 3) => 2,
                    default => 3,
                });
            }

            $rank[$id] = [$n === $top && $best > 0 && $this->house->isDirectionOnTop() ? 1 : 0, $best, $n];
        }

        usort($floors, static fn (string $a, string $b): int => $rank[$a] <=> $rank[$b]);

        return $floors;
    }

    /**
     * Rooms that stood empty long enough go back, never the only one of an open department.
     *
     * @param  array<string, string>  $since
     * @return array<string, string> which are empty, and since when
     */
    private function giveBack(array $since): array
    {
        $empty = [];
        $today = $this->needs->today;

        foreach ($this->emptyRooms() as $id) {
            $empty[$id] = $since[$id] ?? $today;

            if (strtotime($today.' UTC') - strtotime($empty[$id].' UTC') >= self::EMPTY_DAYS * 86400 && $this->house->remove($id)) {
                unset($empty[$id]);
            }
        }

        return $empty;
    }

    private function clearEmpty(): bool
    {
        foreach ($this->emptyRooms(evenTheOnlyOne: true) as $id) {
            if ($this->house->remove($id)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function emptyRooms(bool $evenTheOnlyOne = false): array
    {
        return array_values(array_filter($this->house->roomIds(), function (string $id) use ($evenTheOnlyOne): bool {
            $room = $this->house->room($id);

            if (($this->inRoom[$id] ?? 0) > 0 || ! in_array($room['for'], ['department', 'own', 'shared'], true) || $this->house->isByHand($id)) {
                return false;
            }

            $isOnly = ($this->departments[$room['department'] ?? 0]['open'] ?? false) && count([...$this->house->roomsOf('department:'.$room['department']), ...$this->house->roomsOf('own:'.$room['department'])]) === 1;

            return $evenTheOnlyOne || ! $isOnly;
        }));
    }

    /** Whether somebody is to have a room apart. */
    private function wishes(Occupant $one): bool
    {
        if ($one->department === null || ! isset($this->departments[$one->department])) {
            return false;
        }

        return $one->as === Occupant::DIRECTION || (in_array($one->as, [Occupant::LEADS, Occupant::OFFICER], true)
            && ($this->tradeOf('own:'.$one->department) === 'direction' || $this->size($one->department) >= self::LED));
    }

    /** @var array<int, int>|null */
    private ?array $sizes = null;

    private function size(int $department): int
    {
        $this->sizes ??= array_count_values(array_filter(array_map(static fn (Occupant $one): ?int => $one->department, $this->needs->occupants), is_int(...)));

        return $this->sizes[$department] ?? 0;
    }

    /** @param  array<string, mixed>  $room */
    private function isHome(array $room, Occupant $one): bool
    {
        return $one->home() === ($room['for'] === 'shared' ? 'shared' : ($room['for'] === 'department' ? 'department:'.$room['department'] : ''));
    }

    /** @param  list<string>  $kinds */
    private function isOneOf(string $id, array $kinds): bool
    {
        $room = $this->house->room($id);

        return in_array($room['trade'] === 'audit' && $room['for'] === 'department' ? 'audit' : $room['for'], $kinds, true);
    }

    /** @param  array<string, mixed>  $room */
    private function familyOf(array $room): string
    {
        return preg_replace('/_\d+$/', '', (string) $room['set']);
    }

    private function departmentOf(string $home): ?int
    {
        return str_contains($home, ':') ? (int) substr($home, strpos($home, ':') + 1) : null;
    }

    private function tradeOf(string $home): string
    {
        return $home === 'shared' ? 'shared' : ($this->departments[$this->departmentOf($home)]['trade'] ?? 'people');
    }

    private function sit(Occupant $one, string $room, string $seat, bool $hand = false): void
    {
        $this->seats[$one->key] = ['room' => $room, 'seat' => $seat, 'department' => $one->department, 'as' => $one->as, 'hand' => $hand];
        $this->taken[$seat] = $one->key;
        $this->inRoom[$room] = ($this->inRoom[$room] ?? 0) + 1;
    }

    private function rise(Occupant $one): void
    {
        ['room' => $room, 'seat' => $seat] = $this->seats[$one->key];
        $this->inRoom[$room]--;
        unset($this->taken[$seat], $this->seats[$one->key]);
    }

    private function peopleOn(string $room): int
    {
        return $this->peopleOnFloor($this->house->floorOf($room));
    }

    private function peopleOnFloor(string $floor): int
    {
        return array_sum(array_intersect_key($this->inRoom, array_flip($this->house->roomsOn($floor))));
    }

    private function tell(string $what, ?string $room = null, ?string $who = null): void
    {
        $this->told[] = compact('what', 'room', 'who');
    }
}
