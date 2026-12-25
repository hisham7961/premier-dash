<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Staff\NothingDone;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceLayout;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSeat;
use Closure;

/**
 * Where a person arranges an office: a draft of their own that becomes the house when it is published, what is kept by
 * hand and what goes on by itself, who sits where, and the way back to an earlier version.
 *
 * Nobody overwrites anybody: whoever publishes or changes says which version they saw, and is told when somebody else
 * was quicker. What the office did by itself in between is no reason to stop; it is settled into what is published.
 * Moving a chair changes nothing of anybody's work.
 */
final readonly class LayoutDesk
{
    public function __construct(private Settlement $settlement, private OfficeTrail $trail) {}

    public static function mayArrange(User $by, WorkforceOffice $office): bool
    {
        return OfficesInReach::holdsFor($by, Permissions::WORKFORCE_DESIGN_OFFICE, $office);
    }

    /** The draft of this person, if they have one. */
    public function draftOf(WorkforceOffice $office, User $by): ?WorkforceLayout
    {
        return WorkforceLayout::query()->where('office_id', $office->id)->where('state', WorkforceLayout::DRAFT)->where('made_by', $by->id)->first();
    }

    /**
     * Begins a draft from a version, the current one if none is named. Whoever has one goes on with it.
     *
     * @return array{0: WorkforceLayout|null, 1: list<string>}
     */
    public function begin(WorkforceOffice $office, ?int $from, User $by): array
    {
        $draft = null;
        $problems = $this->arranging($office, $by, function (WorkforceLayout $current) use ($office, $from, $by, &$draft): array {
            $draft = $this->draftOf($office, $by);

            if ($draft !== null) {
                return $from !== null && $from !== $draft->from_number ? ['has_a_draft_already'] : [];
            }

            $base = $from === null ? $current : $this->version($office, $from);

            if ($base === null) {
                return ['version_is_not_there'];
            }

            $draft = WorkforceLayout::query()->create(['office_id' => $office->id, 'state' => WorkforceLayout::DRAFT, 'body' => $base->body, 'from_number' => $current->number, 'why' => 'arranged', 'made_by' => $by->id]);

            return [];
        });

        return [$problems === [] ? $draft : null, $problems];
    }

    /**
     * Writes the whole draft. What cannot be read is refused; what cannot be built is kept and told by {@see LayoutRules}.
     *
     * @param  array<string, mixed>  $sent
     * @return list<string>
     */
    public function write(WorkforceLayout $draft, array $sent, int $seen, User $by): array
    {
        $office = $draft->office()->with('members')->firstOrFail();

        return $this->arranging($office, $by, function () use ($draft, $office, $sent, $seen, $by): array {
            $now = $this->held($draft, $by);

            if ($now === null || $now->lock_version !== $seen) {
                return [$now === null ? 'draft_is_gone' : 'changed_meanwhile'];
            }

            [$body, $problems] = LayoutBody::read($sent, $now->body, WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->pluck('id')->map(intval(...))->all());

            if ($problems === []) {
                $now->update(['body' => $body, 'lock_version' => $now->lock_version + 1]);
                $draft->setRawAttributes($now->getAttributes(), true);
            }

            return $problems;
        });
    }

    /** @return list<string> */
    public function drop(WorkforceLayout $draft, int $seen, User $by): array
    {
        $office = $draft->office()->with('members')->firstOrFail();

        return $this->arranging($office, $by, function () use ($draft, $seen, $by): array {
            $now = $this->held($draft, $by);

            if ($now !== null && $now->lock_version !== $seen) {
                return ['changed_meanwhile'];
            }

            $now?->delete();

            return [];
        });
    }

    /**
     * The draft becomes the house, and everybody finds their place in it.
     *
     * @param  int|null  $known  the number of the last version this person has looked at, where somebody published since
     * @return list<string>
     */
    public function publish(WorkforceLayout $draft, int $seen, ?int $known, ?string $note, User $by): array
    {
        $office = $draft->office()->with('members')->firstOrFail();

        return $this->arranging($office, $by, function (WorkforceLayout $current) use ($draft, $office, $seen, $known, $note, $by): array {
            $now = $this->held($draft, $by);
            $problems = match (true) {
                $now === null => ['draft_is_gone'],
                $now->lock_version !== $seen => ['changed_meanwhile'],
                $this->somebodyWasQuicker($office, max((int) $now->from_number, (int) $known)) => ['another_was_published'],
                LayoutRules::pieces($now->body) !== [] => ['layout_cannot_be_built'],
                default => [],
            };

            if ($problems !== []) {
                return $problems;
            }

            $now->delete();

            return $this->holds($office, $current, $now->body, 'published', $by, ['from' => $now->from_number, 'note' => $note]);
        });
    }

    /**
     * Back to an earlier version, as a new one. People may have come or gone since, so it is settled anew.
     *
     * @return list<string>
     */
    public function goBack(WorkforceOffice $office, int $number, int $known, ?string $note, User $by): array
    {
        return $this->arranging($office, $by, function (WorkforceLayout $current) use ($office, $number, $known, $note, $by): array {
            $version = $this->version($office, $number);

            return match (true) {
                $version === null => ['version_is_not_there'],
                $version->state === WorkforceLayout::CURRENT => ['version_holds_already'],
                $this->somebodyWasQuicker($office, $known) => ['another_was_published'],
                default => $this->holds($office, $current, $version->body, 'gone_back', $by, ['from' => $number, 'note' => $note]),
            };
        });
    }

    /**
     * What is kept by hand, and what goes on by itself: the office, a floor or a room.
     *
     * @param  'office'|'floor'|'room'  $scope
     * @return list<string>
     */
    public function keep(WorkforceOffice $office, string $scope, ?string $id, bool $byHand, int $known, User $by): array
    {
        return $this->arranging($office, $by, function (WorkforceLayout $current) use ($office, $scope, $id, $byHand, $known, $by): array {
            if ($this->somebodyWasQuicker($office, $known)) {
                return ['another_was_published'];
            }

            [$body, $problems] = self::marked($current->body, $scope, $id, $byHand);

            return $problems !== [] || $body == $current->body ? $problems : $this->holds($office, $current, $body, $byHand ? 'kept_by_hand' : 'goes_by_itself', $by);
        });
    }

    /**
     * Stone, wood and accent of the building.
     *
     * @param  array<string, string>  $character
     * @return list<string>
     */
    public function build(WorkforceOffice $office, array $character, int $known, User $by): array
    {
        return $this->arranging($office, $by, function (WorkforceLayout $current) use ($office, $character, $known, $by): array {
            $body = ['character' => array_replace($current->body['character'] ?? [], $character)] + $current->body;

            return match (true) {
                LayoutBody::character($character) === null => ['character_not_known'],
                $this->somebodyWasQuicker($office, $known) => ['another_was_published'],
                $body == $current->body => [],
                default => $this->holds($office, $current, $body, 'character_changed', $by),
            };
        });
    }

    /**
     * Puts somebody at a desk that is free, or gives the choice back to the office: they stay where they sit and are
     * moved again when the registry asks for it.
     *
     * @param  string  $who  `d12` or `u7`
     * @param  string|null  $desk  null gives the choice back
     * @return list<string>
     */
    public function seat(WorkforceOffice $office, string $who, ?string $desk, User $by): array
    {
        return $this->arranging($office, $by, function (WorkforceLayout $current) use ($office, $who, $desk, $by): array {
            $seats = $this->taken($office);
            $to = $desk === null ? ($seats[$who] ?? null) : self::deskIn($current->body, $desk);
            $holder = array_find_key($seats, static fn (array $one): bool => $one['seat'] === $desk);
            $problems = array_keys(array_filter([
                'has_no_desk_here' => ! isset($seats[$who]),
                'desk_is_not_there' => $desk !== null && $to === null,
                'desk_is_taken' => $holder !== null && $holder !== $who,
            ]));

            if ($problems === []) {
                $this->settlement->settle($office, $desk === null ? 'desk_goes_by_itself' : 'put_by_hand', $by, put: [$who => ['hand' => $desk !== null] + $to]);
                $this->trail->write('workforce.seat.put', $office, $current, $by, ['who' => $who, 'seat' => $desk]);
            }

            return $problems;
        });
    }

    /** @return list<string> */
    public function exchange(WorkforceOffice $office, string $one, string $other, User $by): array
    {
        return $this->arranging($office, $by, function (WorkforceLayout $current) use ($office, $one, $other, $by): array {
            $seats = $this->taken($office);

            if (! isset($seats[$one], $seats[$other]) || $one === $other) {
                return [$one === $other ? 'name_two' : 'has_no_desk_here'];
            }

            $this->settlement->settle($office, 'exchanged', $by, put: [$one => ['hand' => true] + $seats[$other], $other => ['hand' => true] + $seats[$one]]);
            $this->trail->write('workforce.seat.exchanged', $office, $current, $by, ['who' => [$one, $other]]);

            return [];
        });
    }

    /**
     * What publishing would do to those who sit in the office now. Nothing is changed by asking.
     *
     * @return array{moves: list<string>, without: list<string>, told: list<array{what: string, room: string|null, who: string|null}>} whose room changes, and who would find none
     */
    public function wouldMove(WorkforceLayout $draft, WorkforceOffice $office): array
    {
        return $this->settlement->alone($office, function () use ($draft, $office): array {
            $seats = $this->taken($office);
            $rows = WorkforceSeat::query()->where('office_id', $office->id)->get()->keyBy(static fn (WorkforceSeat $one): string => $one->key());
            $plan = LayoutPlanner::plan($this->settlement->needs($office, $rows), ['layout' => $draft->body, 'seats' => $seats]);

            return [
                'moves' => array_values(array_filter(array_keys($plan['seats']), static fn (string $who): bool => isset($seats[$who]) && $seats[$who]['room'] !== $plan['seats'][$who]['room'])),
                'without' => $plan['without'], 'told' => $plan['told'],
            ];
        });
    }

    /** A version that held or holds, by its number. */
    public function version(WorkforceOffice $office, int $number): ?WorkforceLayout
    {
        return $number > 2_147_483_647 ? null : WorkforceLayout::query()->where('office_id', $office->id)->where('number', $number)->first();
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array{from?: int|null, note?: string|null}  $with
     * @return list<string>
     */
    private function holds(WorkforceOffice $office, WorkforceLayout $current, array $body, string $why, User $by, array $with = []): array
    {
        // Rooms the office opened in between keep their numbers for themselves.
        $body['next'] = ['room' => max($body['next']['room'], $current->body['next']['room']), 'floor' => max($body['next']['floor'], $current->body['next']['floor'])];
        $made = $this->settlement->settle($office, $why, $by, $body, with: $with);

        if (LayoutRules::problems($made->body) !== []) {
            return ['layout_cannot_be_built'];
        }

        $this->trail->write('workforce.layout.changed', $office, $made, $by, ['why' => $why, 'number' => $made->number, 'from' => $current->number]);

        return [];
    }

    /** Whether a person made a version after the last one that was seen. What the office does by itself does not count. */
    private function somebodyWasQuicker(WorkforceOffice $office, int $seen): bool
    {
        return WorkforceLayout::query()->where('office_id', $office->id)->where('number', '>', $seen)->whereNotNull('made_by')->exists();
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function marked(array $body, string $scope, ?string $id, bool $byHand): array
    {
        $mark = static fn (array $one): array => $byHand ? ['hand' => true] + $one : array_diff_key($one, ['hand' => 0]);
        // What was built by hand has no set and no place of its own, so the office cannot lay it.
        $isOfTheOffice = static fn (array $room): bool => ($room['set'] ?? null) !== null && ($room['slot'] ?? null) !== null;

        if ($scope === 'office') {
            return [$mark($body), []];
        }

        foreach ($body['floors'] as $n => $floor) {
            if ($scope === 'floor' && $floor['id'] === $id) {
                if (! $byHand && ! array_all($floor['rooms'], $isOfTheOffice)) {
                    return [$body, ['has_a_room_of_ones_own']];
                }

                $body['floors'][$n] = $mark($floor);
                // The walls are laid anew, so that they are those of the rule again.
                $body['floors'][$n]['rooms'] = $byHand ? $floor['rooms'] : array_map(static fn (array $room): array => $room + (($room['hand'] ?? false) ? [] : ['relay' => true]), $floor['rooms']);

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

    /** @return array<string, array{room: string, seat: string, department: int|null, as: string, hand: bool}> who sits where now */
    private function taken(WorkforceOffice $office): array
    {
        return WorkforceSeat::query()->where('office_id', $office->id)->whereNull('left_at')->orderBy('id')->get()->mapWithKeys(static fn (WorkforceSeat $one): array => [
            $one->key() => ['room' => $one->room, 'seat' => $one->seat, 'department' => $one->department_id, 'as' => $one->sits_as, 'hand' => $one->by_hand],
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{room: string, seat: string}|null
     */
    private static function deskIn(array $body, string $desk): ?array
    {
        foreach ($body['floors'] as $floor) {
            foreach ($floor['rooms'] as $room) {
                if (in_array($desk, Blueprint::desksIn($room['pieces'] ?? []), true)) {
                    return ['room' => $room['id'], 'seat' => $desk];
                }
            }
        }

        return null;
    }

    private function held(WorkforceLayout $draft, User $by): ?WorkforceLayout
    {
        return WorkforceLayout::query()->where('state', WorkforceLayout::DRAFT)->where('made_by', $by->id)->lockForUpdate()->find($draft->id);
    }

    /**
     * One act on the house, held against every other one of this office.
     *
     * @param  Closure(WorkforceLayout): list<string>  $act  given the version that holds
     * @return list<string>
     */
    private function arranging(WorkforceOffice $office, User $by, Closure $act): array
    {
        if (! self::mayArrange($by, $office)) {
            return ['not_permitted'];
        }

        try {
            $this->settlement->alone($office, function () use ($office, $act): void {
                $problems = $act($this->settlement->current($office) ?? $this->settlement->settle($office, 'made_up'));

                if ($problems !== []) {
                    throw new NothingDone($problems);
                }
            });
        } catch (NothingDone $stopped) {
            return $stopped->problems;
        }

        return [];
    }
}
