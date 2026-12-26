<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Domain\Workforce\Office\OfficeRecords;
use App\Domain\Workforce\Office\Picture;
use App\Domain\Workforce\Office\Projection;
use App\Domain\Workforce\Orders\OrderRights;
use App\Domain\Workforce\Talk\WhatItDoes;
use App\Domain\Workforce\Who;
use App\Http\Support\WorkforceWorkView;
use App\Models\Approval;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceReview;
use App\Models\WorkforceRun;
use Illuminate\Database\Eloquent\Builder;

/**
 * The panel of whoever was chosen in the picture: how they stand, what they do step by step, what came of it, what
 * waits for the reader there, and which acts are open. Each part comes from the piece that owns it.
 */
final readonly class FigureAnswer
{
    private const EVENTS = 30;

    private const LINES = 5;

    public function __construct(private Seats $seats, private Picture $picture, private Projection $projection, private WhatItDoes $work, private ApprovalCenter $approvals) {}

    /** @return array<string, mixed>|null null for whoever is not in the picture of this office */
    public function whole(string $who, WorkforceOffice $office, User $reader): ?array
    {
        $records = OfficeRecords::of([$office], $reader);
        $drawn = $this->picture->of($office, $reader, $records, $this->seats->of($office));
        $figure = $drawn['figures'][$who] ?? null;

        if ($figure === null) {
            return null;
        }

        $one = $figure['being'] === 'ai' ? $records->employees->get((int) substr($who, 1)) : $records->people->get($figure['person']);

        return [
            'as_of' => now()->utc()->toIso8601ZuluString(), 'office_id' => (int) $office->id, 'figure' => $figure,
            'work' => $this->workOf($figure, $office, $reader),
            'gathering' => array_find($drawn['gatherings'], static fn (array $sits): bool => in_array($who, $sits['figures'], true)),
            ...($one instanceof WorkforceDeployment ? $this->employee($one, $figure, $office, $reader) : $this->person($one)),
        ];
    }

    /**
     * What this reader may do with the work somebody is at, and what they saw of it: an act on it goes with both.
     *
     * @param  array<string, mixed>  $figure
     * @return array{order: int, seen: int, may: list<string>}|null
     */
    private function workOf(array $figure, WorkforceOffice $office, User $reader): ?array
    {
        $order = $figure['doing'] === null ? null : WorkforceOrder::query()->seenBy($reader)->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->where('office_id', $office->id)->find($figure['doing']['order']);

        return $order === null ? null : ['order' => (int) $order->id, 'seen' => $order->lock_version, 'may' => array_values(array_intersect(['cancel'], OrderRights::of($order, $reader, $office)->acts()))];
    }

    /**
     * @param  array<string, mixed>  $figure
     * @return array<string, mixed>
     */
    private function employee(WorkforceDeployment $one, array $figure, WorkforceOffice $office, User $reader): array
    {
        $one->loadMissing(['managerPerson', 'managerEmployee.employee', 'managerEmployee.department', 'reviewerPerson', 'reviewerEmployee.employee', 'reviewerEmployee.department']);
        [$doing, $heldUp, $done] = [$this->work->doing($one, $reader, self::LINES), $this->work->heldUp($one, $reader, self::LINES), $this->work->done($one, $reader, self::LINES)];
        $open = OfficeRecords::openAmong(array_column([...$doing, ...$heldUp, ...$done], 'id'), $reader);
        $told = static fn (array $lines): array => array_values(array_filter($lines, static fn (array $line): bool => isset($open[$line['id']])));
        $cost = $this->work->cost($one, $office, $reader);
        $run = $figure['doing'] === null ? null : WorkforceRun::query()->with(['deployment.employee', 'deployment.department', 'version', 'steps'])->where('order_id', $figure['doing']['order'])->orderByDesc('number')->first();
        $events = WorkforceEvent::query()->where('office_id', $office->id)->where('deployment_id', $one->id)->orderByDesc('seq')->limit(self::EVENTS)->get()->all();

        return [
            'manager' => Who::person($one->managerPerson) ?? Who::employee($one->managerEmployee), 'reviewer' => Who::person($one->reviewerPerson) ?? Who::employee($one->reviewerEmployee), 'answers_for_it' => Who::person($one->responsible), 'level' => $one->level,
            'doing' => $told($doing), 'held_up' => $told($heldUp), 'done' => $told($done),
            'steps' => $run === null ? [] : WorkforceWorkView::run($run, $office, $reader, withSteps: true)['steps'],
            'reviews' => $this->reviews($one, $office, $reader), 'approvals' => $this->approvals($one, $office, $reader),
            'timeline' => $this->projection->told($events, $office, $reader)[0],
            // Null where costs are not the reader's to see. What is not known yet stands as `unknown`.
            'cost' => $cost === null ? null : ['actual' => $cost->actual, 'estimated' => $cost->estimated, 'unknown' => $cost->unknown],
        ];
    }

    /** @return array<string, mixed> of a person what they set themselves and began on the board, and nothing that would follow them */
    private function person(WorkforcePerson $one): array
    {
        $one->loadMissing('manager');

        return [
            'manager' => Who::person($one->manager), 'reviewer' => null, 'answers_for_it' => null, 'level' => null, 'doing' => [], 'held_up' => [], 'done' => [], 'steps' => [], 'reviews' => [], 'approvals' => [], 'timeline' => [], 'cost' => null,
        ];
    }

    /** @return list<array{id: int, what: string, order: int, is_yours: bool, to: string}> looks that wait: at what it made, or for it to give */
    private function reviews(WorkforceDeployment $one, WorkforceOffice $office, User $reader): array
    {
        return OfficeNeedsScope::openTo(WorkforceReview::query()->where('office_id', $office->id)->where('state', WorkforceReview::WAITING), $reader)
            ->where(static fn (Builder $either): Builder => $either->where('worker_id', $one->id)->orWhere('reviewer_deployment_id', $one->id))->orderBy('id')->limit(self::LINES)->get()
            ->map(static fn (WorkforceReview $two): array => [
                'id' => (int) $two->id, 'what' => $two->reviewer_deployment_id === (int) $one->id ? 'gives' : 'gets', 'order' => $two->order_id, 'is_yours' => $two->reviewer_user_id === (int) $reader->id, 'to' => '/workforce/quality/reviews/'.$two->id.'?office='.$office->id,
            ])->all();
    }

    /** @return list<array{id: int, order: int, to: string}> what this reader can decide of its work */
    private function approvals(WorkforceDeployment $one, WorkforceOffice $office, User $reader): array
    {
        $waits = array_filter($this->approvals->waitingFor($reader, $office, ofTheWorkforceAlone: true), static fn (Approval $two): bool => $two->subject_type === (new WorkforceOrder)->getMorphClass());
        $its = $waits === [] ? [] : WorkforceOrder::query()->where('deployment_id', $one->id)->whereKey(array_column($waits, 'subject_id'))->pluck('id')->map(intval(...))->all();

        return array_values(array_map(static fn (Approval $two): array => ['id' => (int) $two->id, 'order' => (int) $two->subject_id, 'to' => '/workforce/approvals/'.$two->id.'?office='.$office->id], array_filter($waits, static fn (Approval $two): bool => in_array((int) $two->subject_id, $its, true))));
    }
}
