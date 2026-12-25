<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Events;

use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Writes down what happened, inside the transaction of the change itself: where the change is taken back, its event
 * and its number are as well, so the numbers of an office have no gap.
 *
 * It takes the row of the office and holds it until the transaction ends. Tell an event last, after every other row
 * is locked, and make no call to anybody between it and the end.
 */
final readonly class OfficeEvents
{
    public function tell(WorkforceOffice $office, OfficeEvent $event): WorkforceEvent
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('An event is told in the transaction of what happened.');
        }

        $row = DB::selectOne('UPDATE workforce_offices SET last_seq = last_seq + 1 WHERE id = ? RETURNING last_seq', [$office->id], false);

        if ($row === null) {
            throw new LogicException('There is no such office.');
        }

        return WorkforceEvent::query()->create([
            'office_id' => $office->id,
            'seq' => (int) $row->last_seq,
            'type' => $event->type,
            'version' => $event->type->version(),
            'at' => ($event->at === null ? now() : Carbon::instance($event->at))->utc(),
            'actor_kind' => $event->actor->kind,
            'actor_id' => $event->actor->id,
            'deployment_id' => $event->deployment,
            'order_id' => $event->order,
            'run_id' => $event->run,
            'meeting_id' => $event->meeting,
            'department_id' => $event->department,
            'person_id' => $event->person,
            'facts' => (object) $event->facts,
        ]);
    }

    /**
     * What came after a number, in its order. An office that is not in scope has none.
     *
     * @return list<WorkforceEvent>
     */
    public function after(WorkforceOffice $office, int $seq, int $atMost = 200): array
    {
        return WorkforceEvent::query()->where('office_id', $office->id)->where('seq', '>', $seq)->orderBy('seq')->limit($atMost)->get()->all();
    }
}
