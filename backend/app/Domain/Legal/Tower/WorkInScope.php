<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\RecordPage;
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
        $namesParties = $scope->may(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return [
            'open' => Metric::ok((int) $open->clone()->count(), [
                'without_anybody' => (int) $open->clone()->whereNull('assigned_to')->count(),
                'link' => '/legal/inbox',
                'references' => self::references($open),
            ]),
            'stopped' => Metric::ok((int) $stopped->clone()->count(), [
                'rows' => $stopped->clone()->withSubjectNamed()->with('assignee:id,name')
                    ->orderByRaw('target_on asc nulls last')->orderBy('id')->limit(References::CAP)->get()
                    ->map(static function (Task $task) use ($scope, $namesParties): array {
                        $withheld = in_array($task->kind, Task::NAMES_PARTIES, true) && ! $namesParties;
                        $entity = $scope->everyone->get((int) $task->legal_entity_id);

                        return [
                            'id' => (int) $task->id,
                            'title' => $withheld ? null : $task->called(),
                            'is_title_withheld' => $withheld,
                            'because' => $withheld ? null : $task->blocked_reason,
                            'holder' => $task->assignee?->name,
                            'company' => $entity === null ? null : TowerScope::named($entity),
                            'link' => RecordPage::of(RecordPage::about($task->subject), $task->legal_entity_id === null ? null : (int) $task->legal_entity_id),
                        ];
                    })->all(),
                'rows_are_capped_at' => References::CAP,
                'references' => self::references($stopped),
            ]),
        ];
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
