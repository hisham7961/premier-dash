<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceRoomSet;
use Illuminate\Support\Facades\DB;

/**
 * Rooms an office keeps to use them again. What is kept is walls and furniture by their place in the room. A copy for
 * another office is just that: it says nothing of where it came from, and gets a name there.
 */
final readonly class RoomSetDesk
{
    public const MOST = 60;

    public function __construct(private Settlement $settlement, private OfficeContext $offices, private OfficeTrail $trail) {}

    /**
     * @param  array{en: string|null, ar: string|null}  $names
     * @return array{0: WorkforceRoomSet|null, 1: list<string>}
     */
    public function keep(WorkforceOffice $office, string $room, array $names, User $by): array
    {
        $current = $this->settlement->current($office);
        $found = $current === null ? null : array_find(array_merge(...array_column($current->body['floors'], 'rooms')), static fn (array $one): bool => $one['id'] === $room);

        return $found === null ? [null, ['room_is_not_there']] : $this->write($office, $found['kind'], self::furniture($found), $names, $by);
    }

    /**
     * @param  array{en: string|null, ar: string|null}  $names
     * @return list<string>
     */
    public function rename(WorkforceRoomSet $set, array $names, User $by): array
    {
        $office = $set->office()->with('members')->firstOrFail();
        [$en, $ar] = self::names($names);
        $problems = $this->wrong($office, $en, $by);

        if ($problems === [] && ($set->name_en !== $en || $set->name_ar !== $ar)) {
            $set->update(['name_en' => $en, 'name_ar' => $ar]);
            $this->trail->write('workforce.room_set.changed', $office, $set, $by, ['changed' => ['name']]);
        }

        return $problems;
    }

    /** @return list<string> */
    public function remove(WorkforceRoomSet $set, User $by): array
    {
        $office = $set->office()->with('members')->firstOrFail();

        if (! LayoutDesk::mayArrange($by, $office)) {
            return ['not_permitted'];
        }

        if ($set->archived_at === null) {
            $set->update(['archived_at' => now()]);
            $this->trail->write('workforce.room_set.removed', $office, $set, $by);
        }

        return [];
    }

    /**
     * The furniture of a set for another office that this person may arrange. The name is given anew: the old one may
     * say something about the office it comes from.
     *
     * @param  array{en: string|null, ar: string|null}  $names
     * @return array{0: WorkforceRoomSet|null, 1: list<string>}
     */
    public function copy(WorkforceRoomSet $set, int $to, array $names, User $by): array
    {
        try {
            return $this->offices->within($to, $by, fn (WorkforceOffice $office): array => $this->write($office, $set->kind, $set->body, $names, $by));
        } catch (OfficeIsClosed) {
            return [null, ['office_is_not_there']];
        }
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array{en: string|null, ar: string|null}  $names
     * @return array{0: WorkforceRoomSet|null, 1: list<string>}
     */
    private function write(WorkforceOffice $office, string $kind, array $body, array $names, User $by): array
    {
        [$en, $ar] = self::names($names);
        $problems = $this->wrong($office, $en, $by);

        if ($problems === [] && WorkforceRoomSet::query()->where('office_id', $office->id)->whereNull('archived_at')->count() >= self::MOST) {
            $problems = ['too_many_room_sets'];
        }

        return $problems !== [] ? [null, $problems] : [DB::transaction(function () use ($office, $kind, $body, $en, $ar, $by): WorkforceRoomSet {
            $set = WorkforceRoomSet::query()->create(['office_id' => $office->id, 'name_en' => $en, 'name_ar' => $ar, 'kind' => $kind, 'body' => $body, 'made_by' => $by->id]);
            $this->trail->write('workforce.room_set.kept', $office, $set, $by);

            return $set;
        }), []];
    }

    /** @return list<string> */
    private function wrong(WorkforceOffice $office, ?string $name, User $by): array
    {
        return array_keys(array_filter(['not_permitted' => ! LayoutDesk::mayArrange($by, $office), 'name_cannot_be_read' => $name === null]));
    }

    /**
     * @param  array{en: string|null, ar: string|null}  $names
     * @return array{0: string|null, 1: string|null}
     */
    private static function names(array $names): array
    {
        [$en, $ar] = [LayoutBody::name($names['en'] ?? null), LayoutBody::name($names['ar'] ?? null)];

        return [$en ?? $ar, $ar ?? $en];
    }

    /**
     * What stands in a room, by its place in it. No department, no name, no person and no number of the office.
     *
     * @param  array<string, mixed>  $room
     * @return array<string, mixed>
     */
    private static function furniture(array $room): array
    {
        $n = 0;

        return array_intersect_key($room, ['w' => 0, 'd' => 0, 'cut' => 0, 'trade' => 0, 'walls' => 0, 'doors' => 0, 'finish' => 0, 'tint' => 0]) + [
            'pieces' => array_map(static function (array $one) use ($room, &$n): array {
                return ['key' => 'p'.(++$n), 'kind' => $one['kind'], 'x' => HouseRule::cm($one['x'] - $room['x']), 'z' => HouseRule::cm($one['z'] - $room['z'])] + array_intersect_key($one, ['turn' => 0, 'tint' => 0]);
            }, $room['pieces'] ?? []),
        ];
    }
}
