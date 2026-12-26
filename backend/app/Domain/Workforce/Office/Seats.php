<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Workforce\Contracts\Seats as Contract;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceLayout;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSeat;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Where everybody sits. What changes the registry calls {@see settle()} in its own transaction; it works behind a
 * savepoint, so that an employee is at work also when the house could not follow. What failed is made up by whoever
 * looks next, and by the command of the minute.
 */
final readonly class Seats implements Contract
{
    /** What failed, or holds more people than a house can, is not planned anew by each reader but once in so many seconds. */
    private const AGAIN = 60;

    public function __construct(private Settlement $settlement, private OfficeContext $offices) {}

    public function settle(WorkforceOffice $office, string $why): void
    {
        try {
            $this->settlement->alone($office, fn (): WorkforceLayout => $this->settlement->settle($office, $why));
        } catch (Throwable $failed) {
            report($failed);
            // Behind a savepoint of its own, so that what called goes on also where this cannot be written.
            rescue(fn () => DB::transaction(fn () => $this->settlement->remember($office)));
        }
    }

    public function of(WorkforceOffice $office): ?array
    {
        $this->makeUpFor($office);
        $current = $this->settlement->current($office);

        return $current === null ? null : ['layout' => $this->named($current, $office), 'seats' => $this->seats($office, $current->body), 'version' => $current];
    }

    /**
     * Makes up what failed, takes in whoever begins today and gives back rooms that stood empty: for the command of
     * the minute, office by office.
     *
     * @return int how many offices were behind
     */
    public function makeUp(int $atMost = 25): int
    {
        return $this->offices->upkeep(function () use ($atMost): int {
            $done = 0;

            foreach (WorkforceOffice::query()->where('state', '<>', WorkforceOffice::OFF)->with('members')->orderBy('id')->lazyById(100) as $office) {
                if ($done < $atMost && $this->makeUpFor($office)) {
                    $done++;
                }
            }

            return $done;
        });
    }

    /** @return bool whether it was behind and is tried again */
    private function makeUpFor(WorkforceOffice $office): bool
    {
        if (! $this->settlement->isBehind($office) || ! Cache::add('workforce.seats.made_up.'.$office->id, true, self::AGAIN)) {
            return false;
        }

        $this->settle($office, 'made_up');

        return true;
    }

    /**
     * A layout with the names of its floors and rooms, in both languages. A room is called after its department, as
     * that is called today, unless somebody gave it a name;
     * `named` says of each whether somebody did.
     *
     * @return array<string, mixed>
     */
    public function named(WorkforceLayout $layout, WorkforceOffice $office): array
    {
        $body = $layout->body;
        $departments = WorkforceDepartment::query()->where('office_id', $office->id)->get(['id', 'name_en', 'name_ar', 'key'])->keyBy('id');

        foreach ($body['floors'] as $n => $floor) {
            $body['floors'][$n] = self::called($floor['names'] ?? self::words($n === 0 ? 'ground' : 'floor', ['number' => $n])) + ['named' => isset($floor['names'])] + array_diff_key($floor, ['names' => 0]);

            foreach ($floor['rooms'] as $m => $room) {
                $department = $departments[$room['department'] ?? 0] ?? null;
                $names = $room['names'] ?? match (true) {
                    // The direction has the room of its leaders beside the one of its other desks, and two rooms of one name are none.
                    ($room['for'] ?? null) === 'own' && $department?->key === 'direction' => self::words('rooms.own_of_direction'),
                    ($room['for'] ?? null) === 'own' && $department !== null => ['en' => __('workforce_provision.rooms.own_of', ['department' => $department->name_en], 'en'), 'ar' => __('workforce_provision.rooms.own_of', ['department' => $department->name_ar], 'ar')],
                    $department !== null => ['en' => $department->name_en, 'ar' => $department->name_ar],
                    default => self::words('rooms.'.(in_array($room['kind'], ['meeting', 'board', 'reception', 'lounge', 'shared', 'audit', 'corridor', 'executive'], true) ? $room['kind'] : 'open')),
                };
                $body['floors'][$n]['rooms'][$m] = self::called($names) + ['named' => isset($room['names'])] + array_diff_key($room, ['names' => 0]);
            }
        }

        return ['id' => 'o'.$office->id, 'version' => (int) ($layout->number ?? 0)] + $body;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private function seats(WorkforceOffice $office, array $body): array
    {
        $floors = [];

        foreach ($body['floors'] as $floor) {
            $floors += array_fill_keys(array_column($floor['rooms'], 'id'), $floor['id']);
        }

        // As the database has them: a house of three hundred desks is read again for everybody who looks at it.
        return WorkforceSeat::query()->where('office_id', $office->id)->whereNull('left_at')->orderBy('id')->toBase()->get(['deployment_id', 'person_id', 'room', 'seat', 'by_hand', 'since'])->map(static fn (object $one): array => [
            'deployment' => $one->deployment_id === null ? null : (int) $one->deployment_id, 'person' => $one->person_id === null ? null : (int) $one->person_id, 'floor' => $floors[$one->room] ?? null,
            'room' => $one->room, 'seat' => $one->seat, 'by_hand' => (bool) $one->by_hand, 'since' => (new DateTimeImmutable($one->since))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ])->values()->all();
    }

    /**
     * @param  array<string, int>  $with
     * @return array{en: string, ar: string}
     */
    private static function words(string $key, array $with = []): array
    {
        return ['en' => (string) __('workforce_provision.'.$key, $with, 'en'), 'ar' => (string) __('workforce_provision.'.$key, $with, 'ar')];
    }

    /**
     * @param  array{en: string, ar: string}  $names
     * @return array{label: string, label_ar: string}
     */
    private static function called(array $names): array
    {
        return ['label' => $names['en'], 'label_ar' => $names['ar']];
    }
}
