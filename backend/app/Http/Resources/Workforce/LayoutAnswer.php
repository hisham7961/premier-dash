<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Workforce\Contracts\Seats as SeatsContract;
use App\Domain\Workforce\Office\Blueprint;
use App\Domain\Workforce\Office\Catalogue;
use App\Domain\Workforce\Office\LayoutBody;
use App\Domain\Workforce\Office\LayoutDesk;
use App\Domain\Workforce\Office\LayoutPlanner;
use App\Domain\Workforce\Office\LayoutRules;
use App\Domain\Workforce\Office\RoomSetDesk;
use App\Domain\Workforce\Office\Seats;
use App\Domain\Workforce\Staff\Looks;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceLayout;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use App\Models\WorkforceRoomSet;

/** The house of an office as a page and the phone draw it. Whoever sits there is named as in every other answer of the center. */
final readonly class LayoutAnswer
{
    public const WORDS = 'workforce_provision';

    public function __construct(private SeatsContract $desks, private Seats $seats, private LayoutDesk $desk) {}

    /**
     * The house that holds, and who sits where in it.
     *
     * @return array<string, mixed>
     */
    public function whole(WorkforceOffice $office, User $reader): array
    {
        $arranges = LayoutDesk::mayArrange($reader, $office);
        $house = $this->desks->of($office);
        $current = $house['version'] ?? null;
        $sitting = $this->sitting($office, $house['seats'] ?? []);

        return [
            'layout' => $house['layout'] ?? null, 'seats' => array_values($sitting), 'version' => $current instanceof WorkforceLayout ? self::version($current) : null,
            'empty_rooms' => $arranges && $current instanceof WorkforceLayout ? $this->empty($current, $house['layout']) : [],
            'told' => $arranges && $current instanceof WorkforceLayout ? $this->told($current->told, $house['layout'], $sitting) : [],
            'draft' => $arranges && ($draft = $this->desk->draftOf($office, $reader)) !== null ? ['lock_version' => $draft->lock_version, 'from' => $draft->from_number, 'updated_at' => $draft->updated_at?->toIso8601String()] : null,
            'may' => ['arrange' => $arranges],
        ];
    }

    /**
     * A draft with what cannot be built in it, piece by piece, and what publishing would do to those who sit here.
     *
     * @return array<string, mixed>
     */
    public function draft(WorkforceLayout $draft, WorkforceOffice $office): array
    {
        $problems = LayoutRules::pieces($draft->body);
        $since = WorkforceLayout::query()->where('office_id', $office->id)->where('number', '>', (int) $draft->seen_number)->whereNotNull('made_by')->with('maker')->orderByDesc('number')->first();
        $layout = $this->seats->named($draft, $office);
        $would = $problems === [] ? $this->desk->wouldMove($draft, $office) : null;
        $who = $would === null ? [] : $this->who($office, array_merge($would['moves'], $would['without'], array_filter(array_column($would['told'], 'who'))));

        return [
            'layout' => $layout, 'lock_version' => $draft->lock_version, 'from' => $draft->from_number, 'updated_at' => $draft->updated_at?->toIso8601String(),
            'problems' => array_map(static fn (array $one): array => ['code' => $one['code'], 'on' => $one['on'], 'id' => $one['id'], 'other' => $one['other'], 'text' => (string) __(self::WORDS.'.rules.'.$one['code'], locale: 'en'), 'text_ar' => (string) __(self::WORDS.'.rules.'.$one['code'], locale: 'ar')], $problems),
            // Null while it cannot be built.
            'would' => $would === null ? null : [
                'move' => self::named($would['moves'], $who), 'without_a_desk' => self::named($would['without'], $who), 'told' => $this->told($would['told'], $layout, $who),
            ],
            'published_since' => $since === null ? null : self::version($since),
        ];
    }

    /** @return array<string, mixed> one version, without what stands in it */
    public static function version(WorkforceLayout $one): array
    {
        $rooms = array_merge(...array_column($one->body['floors'], 'rooms'));

        return [
            'number' => $one->number, 'holds' => $one->state === WorkforceLayout::CURRENT, 'from' => $one->from_number, 'why' => $one->why,
            'text' => (string) __(self::WORDS.'.why.'.$one->why, locale: 'en'), 'text_ar' => (string) __(self::WORDS.'.why.'.$one->why, locale: 'ar'), 'note' => $one->note,
            // Nobody: the office did it by itself.
            'made_by' => StaffAnswer::person($one->maker), 'at' => $one->published_at?->toIso8601String(),
            'floors' => count($one->body['floors']), 'rooms' => count($rooms), 'desks' => array_sum(array_map(static fn (array $room): int => count(Blueprint::desksIn($room['pieces'] ?? [])), $rooms)),
        ];
    }

    /** @return array<string, mixed> an earlier version whole, with the names its rooms have today */
    public function before(WorkforceLayout $one, WorkforceOffice $office): array
    {
        return ['version' => self::version($one), 'layout' => $this->seats->named($one, $office)];
    }

    /** @return array<string, mixed> */
    public static function roomSet(WorkforceRoomSet $one): array
    {
        return [
            'id' => (int) $one->id, 'name' => $one->name_en, 'name_ar' => $one->name_ar, 'kind' => $one->kind, 'w' => $one->body['w'], 'd' => $one->body['d'],
            'desks' => count(Blueprint::desksIn(array_map(static fn (array $piece): array => ['id' => $piece['key']] + $piece, $one->body['pieces']))),
            'room' => $one->body, 'made_by' => StaffAnswer::person($one->maker), 'created_at' => $one->created_at?->toIso8601String(),
        ];
    }

    /**
     * What a house can be made of, by the names a person reads, and the bounds the server holds.
     *
     * @return array<string, mixed>
     */
    public static function choices(): array
    {
        $named = static fn (string $list, array $keys): array => array_map(static fn (string $key): array => ['key' => $key, 'label' => (string) __(self::WORDS.".{$list}.{$key}", locale: 'en'), 'label_ar' => (string) __(self::WORDS.".{$list}.{$key}", locale: 'ar')], $keys);
        $cast = Catalogue::cast();

        return [
            'furniture' => $named('furniture', array_values(array_filter(array_keys(Catalogue::furniture()), static fn (string $one): bool => $one[0] !== '_'))),
            'rooms' => $named('rooms', Catalogue::ROOM_KINDS), 'walls' => $named('walls', Catalogue::WALL_KINDS), 'finishes' => $named('finishes', Catalogue::FINISHES), 'tints' => $named('tints', Catalogue::TINTS),
            'character' => array_map(static fn (string $what): array => $named('character', array_map(static fn (string $one): string => $what.'_'.$one, Catalogue::CHARACTER[$what])), array_combine(array_keys(Catalogue::CHARACTER), array_keys(Catalogue::CHARACTER))),
            'looks' => ['cast' => array_map(static fn (string $key): array => ['key' => $key, 'shape' => $cast['cast'][$key]['shape'], 'usual' => $cast['cast'][$key]['usual']], array_keys($cast['cast'])), 'cloths' => $named('cloths', $cast['cloths']), 'accents' => $named('accents', $cast['accents'])],
            'most' => ['floors' => LayoutPlanner::FLOORS, 'places' => LayoutPlanner::PLACES, 'rooms_on_a_floor' => LayoutBody::ROOMS, 'pieces_in_a_room' => LayoutBody::PIECES, 'metres' => LayoutBody::LONG, 'cut' => LayoutBody::CUT, 'room_sets' => RoomSetDesk::MOST],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $seats
     * @return array<string, array<string, mixed>> by who sits there
     */
    private function sitting(WorkforceOffice $office, array $seats): array
    {
        $keys = array_map(static fn (array $one): string => $one['deployment'] === null ? 'u'.$one['person'] : 'd'.$one['deployment'], $seats);
        $who = $this->who($office, $keys);
        $sitting = [];

        foreach ($seats as $n => $seat) {
            $sitting[$keys[$n]] = ['key' => $keys[$n]] + $seat + ['who' => $who[$keys[$n]]['who'] ?? null, 'look' => $who[$keys[$n]]['look'] ?? null, 'look_chosen' => $who[$keys[$n]]['chosen'] ?? false, 'state' => $who[$keys[$n]]['state'] ?? null];
        }

        return $sitting;
    }

    /**
     * @param  list<string>  $keys  `d12` and `u7`
     * @return array<string, array{who: array<string, mixed>|null, look: array<string, string>, chosen: bool, state: string|null}>
     */
    private function who(WorkforceOffice $office, array $keys): array
    {
        $ids = static fn (string $kind): array => array_values(array_map(static fn (string $one): int => (int) substr($one, 1), array_filter($keys, static fn (string $one): bool => $one[0] === $kind)));
        $who = [];

        foreach (WorkforceDeployment::query()->where('office_id', $office->id)->whereKey($ids('d'))->with('employee')->get() as $one) {
            $look = $one->employee?->look ?? [];
            $who['d'.$one->id] = ['who' => StaffAnswer::employee($one), 'look' => $look !== [] ? $look : Looks::besides((int) $one->employee_id, [], []), 'chosen' => $look !== [], 'state' => $one->state];
        }

        foreach (WorkforcePerson::query()->where('office_id', $office->id)->whereKey($ids('u'))->with('user')->get() as $one) {
            $who['u'.$one->id] = ['who' => array_replace(StaffAnswer::person($one->user) ?? [], ['title' => $one->title_en, 'title_ar' => $one->title_ar]), 'state' => null] + Looks::ofAPerson($one);
        }

        return $who;
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, array<string, mixed>>  $who
     * @return list<array<string, mixed>>
     */
    private static function named(array $keys, array $who): array
    {
        return array_map(static fn (string $key): array => ['key' => $key, 'who' => $who[$key]['who'] ?? null], $keys);
    }

    /**
     * What whoever arranges should know, in a sentence. Somebody who left since is not named any more.
     *
     * @param  list<array<string, mixed>>  $told
     * @param  array<string, mixed>  $layout
     * @param  array<string, array<string, mixed>>  $who
     * @return list<array<string, mixed>>
     */
    private function told(array $told, array $layout, array $who): array
    {
        $rooms = array_column(array_merge(...array_column($layout['floors'], 'rooms')), null, 'id');
        $say = static fn (array $one, string $locale, string $label, string $name): string => (string) __(self::WORDS.'.told.'.$one['what'], [
            'room' => $rooms[$one['room'] ?? ''][$label] ?? __(self::WORDS.'.a_room', locale: $locale), 'who' => $who[$one['who'] ?? '']['who'][$name] ?? __(self::WORDS.'.somebody', locale: $locale),
        ], $locale);

        return array_map(static fn (array $one): array => $one + ['at' => null, 'text' => $say($one, 'en', 'label', 'name'), 'text_ar' => $say($one, 'ar', 'label_ar', 'name_ar')], array_reverse($told));
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return list<array{room: string, label: string|null, label_ar: string|null, since: string, until: string}> rooms nobody sits in, and when each is given back
     */
    private function empty(WorkforceLayout $current, array $layout): array
    {
        $rooms = array_column(array_merge(...array_column($layout['floors'], 'rooms')), null, 'id');

        return array_map(static fn (string $room, string $since): array => [
            'room' => $room, 'label' => $rooms[$room]['label'] ?? null, 'label_ar' => $rooms[$room]['label_ar'] ?? null, 'since' => $since, 'until' => date('Y-m-d', (int) strtotime($since.' +'.LayoutPlanner::EMPTY_DAYS.' days')),
        ], array_keys($current->empty), array_values($current->empty));
    }
}
