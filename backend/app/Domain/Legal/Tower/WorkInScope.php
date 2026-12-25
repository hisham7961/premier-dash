<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Models\LegalObligation;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;

/**
 * The work open for these companies, how much of it has nobody, and what is stopped and why.
 *
 * It is everybody's work, where the inbox is one person's. Work that names the other side of a
 * dispute is listed with its words withheld from a reader who may not know who that is.
 */
final class WorkInScope
{
    /** @return array{open: Metric, stopped: Metric} */
    public function of(TowerScope $scope): array
    {
        $open = $scope->narrow(Task::query()->live());
        $stopped = $scope->narrow(Task::query()->where('state', Task::BLOCKED));

        return [
            'open' => Metric::ok((int) $open->clone()->count(), [
                'without_anybody' => (int) $open->clone()->heldByNobody()->count(),
                'rows' => $this->rows($scope, $open),
                'rows_are_capped_at' => References::CAP,
                'references' => self::references($open),
            ]),
            'stopped' => Metric::ok((int) $stopped->clone()->count(), [
                'rows' => $this->rows($scope, $stopped),
                'rows_are_capped_at' => References::CAP,
                'references' => self::references($stopped),
            ]),
        ];
    }

    /**
     * What is stopped first, then by the day it is wanted.
     *
     * @param  Builder<Task>  $tasks
     * @return list<array<string, mixed>>
     */
    private function rows(TowerScope $scope, Builder $tasks): array
    {
        $stopped = $tasks->clone()->withSubjectNamed()->with('assignee:id,name')
            ->orderByRaw('state = ? desc, target_on asc nulls last', [Task::BLOCKED])->orderBy('id')->limit(References::CAP)->get();
        $closed = WorkIsAbout::to($scope->reader)->closedAmong($stopped);

        return $stopped
            ->map(static function (Task $task) use ($scope, $closed): array {
                $withheld = isset($closed[(int) $task->id]);
                $entityId = $task->legal_entity_id === null ? null : (int) $task->legal_entity_id;
                $entity = $entityId === null ? null : $scope->everyone->get($entityId);

                return [
                    'id' => (int) $task->id,
                    'title' => $withheld ? null : $task->called(),
                    'is_title_withheld' => $withheld,
                    'what' => TaskSubjects::called((string) $task->kind),
                    'state' => Worded::of('work_state', (string) $task->state),
                    'because' => $withheld ? null : $task->blocked_reason,
                    'on' => $task->target_on?->toDateString(),
                    'holder' => WhoHasIt::named($task, $scope->reader),
                    'who_has_it' => WhoHasIt::of($task, $scope->reader),
                    'company' => $entity === null ? null : TowerScope::named($entity),
                    'link' => RecordPage::of(RecordPage::ofWork($task), $entityId),
                ];
            })->all();
    }

    /**
     * @param  Builder<Task>  $tasks
     * @return array<string, array<string, mixed>>
     */
    private static function references(Builder $tasks): array
    {
        return References::of([
            References::JURISDICTIONS => $tasks->clone()->whereNotNull('jurisdiction_id')->distinct()->pluck('jurisdiction_id')->all(),
            References::OBLIGATIONS => $tasks->clone()->where('subject_type', (new LegalObligation)->getMorphClass())
                ->distinct()->pluck('subject_id')->all(),
        ]);
    }
}
