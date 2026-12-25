<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceLayout;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSeat;

/**
 * The houses a reader may enter, side by side: how high each is and in which floors work goes on. Every house is
 * counted for itself and nothing is added up over two of them. Of one that is closed to the reader nothing is said,
 * not even that there are more.
 */
final readonly class Houses
{
    public function __construct(private StateMapping $states) {}

    /**
     * Standing in all offices of the reader.
     *
     * @param  list<WorkforceOffice>  $offices
     * @return list<array<string, mixed>>
     */
    public function of(array $offices, User $reader): array
    {
        if ($offices === []) {
            return [];
        }

        $ids = array_map(static fn (WorkforceOffice $one): int => (int) $one->id, $offices);
        $records = Records::of($offices, $reader);
        $layouts = WorkforceLayout::query()->whereIn('office_id', $ids)->where('state', WorkforceLayout::CURRENT)->get()->keyBy('office_id');
        $desks = WorkforceSeat::query()->whereIn('office_id', $ids)->whereNull('left_at')->get(['office_id', 'deployment_id', 'person_id', 'room'])->groupBy('office_id');

        return array_map(function (WorkforceOffice $office) use ($records, $layouts, $desks): array {
            $body = $layouts->get($office->id)?->body;
            [$floors, $rooms, $states, $working, $all] = [[], [], array_fill_keys(Stands::STATES, 0), 0, 0];

            foreach ($body['floors'] ?? [] as $n => $floor) {
                $floors[$n] = ['id' => $floor['id'], 'at_work' => 0, 'of' => 0];
                $rooms += array_fill_keys(array_column($floor['rooms'], 'id'), $n);
            }

            $sits = ($desks->get($office->id) ?? collect())->mapWithKeys(static fn (WorkforceSeat $one): array => [$one->deployment_id === null ? 'p'.$one->person_id : 'd'.$one->deployment_id => $rooms[$one->room] ?? null]);

            foreach (['p' => $records->people, 'd' => $records->employees] as $kind => $them) {
                foreach ($them->where('office_id', $office->id) as $one) {
                    $seen = ($kind === 'p' ? $this->states->person($one, $records) : $this->states->employee($one, $records))->seen;
                    $states[$seen->state()]++;
                    $all++;
                    $working += (int) $seen->isAtWork();
                    $n = $sits[$kind.$one->id] ?? null;

                    if ($n !== null) {
                        $floors[$n]['of']++;
                        $floors[$n]['at_work'] += (int) $seen->isAtWork();
                    }
                }
            }

            return [
                'id' => 'o'.$office->id, 'office_id' => (int) $office->id, 'kind' => $office->kind, 'name' => $office->displayName('en'), 'name_ar' => $office->displayName('ar'), 'state' => $office->state,
                'is_held' => array_any($records->holdsOver($office), static fn (WorkforceHold $one): bool => true), 'character' => $body['character'] ?? null, 'floors' => count($floors), 'on_floors' => array_values($floors),
                // What the engine lights: the share of those who have their desk on a floor and work now.
                'lit' => array_map(static fn (array $one): float => $one['of'] === 0 ? 0.0 : round($one['at_work'] / $one['of'], 2), array_values($floors)),
                'at_work' => $working, 'of' => $all, 'states' => $states, 'to' => '/workforce/office?office='.$office->id,
            ];
        }, array_values($offices));
    }
}
