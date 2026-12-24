<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Modules\Workflows\WorkflowVocabulary as Words;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceWorkflowRun;
use App\Models\ComplianceWorkflowRunStep;

/** One time through a workflow, as a line: how far it got, whose turn it is, and by which day. */
final class WorkflowRunView
{
    /** What a line reads of a run. */
    public const WITH = ['legalEntity', 'steps.owner:id,name'];

    /** Of what has ended, how many stand on the page of what they were about. The rest are with their workflow. */
    private const ENDED = 10;

    /** @return array<string, mixed> */
    public static function line(ComplianceWorkflowRun $run): array
    {
        $now = $run->steps->first(static fn (ComplianceWorkflowRunStep $step): bool => in_array($step->state, [Words::CURRENT, Words::AWAITING_APPROVAL], true));
        $state = Words::runLabels()[(string) $run->state] ?? ['en' => $run->state, 'ar' => $run->state];

        return [
            'id' => (int) $run->id,
            'state' => $run->state,
            'state_label' => $state['en'],
            'state_label_ar' => $state['ar'],
            'started_on' => $run->started_on->toDateString(),
            'period' => $run->slot,
            'ended_at' => $run->ended_at?->toIso8601String(),
            'done' => $run->steps->where('state', Words::DONE)->count(),
            'of' => $run->steps->count(),
            'now' => $now === null || ! $run->isRunning() ? null : [
                'title' => $now->title,
                'title_ar' => $now->title_ar ?? $now->title,
                'owner' => $now->owner?->name,
                'due_on' => $now->due_on?->toDateString(),
                'overdue' => $now->due_on !== null && $now->due_on->toDateString() < (new EntityClock)->today($run->legalEntity)->toDateString(),
            ],
        ];
    }

    /**
     * What was begun about an entry or a requirement, for its own page.
     *
     * @return list<array<string, mixed>> what is under way first, then what ended, the latest first
     */
    public static function about(ComplianceRecord|ComplianceRequirement $subject): array
    {
        $begun = ComplianceWorkflowRun::query()
            ->where('legal_entity_id', $subject->legal_entity_id)
            ->where($subject instanceof ComplianceRecord ? 'compliance_record_id' : 'compliance_requirement_id', $subject->id)
            ->with([...self::WITH, 'workflow:id,title,title_ar'])
            ->orderByDesc('id');

        return $begun->clone()->running()->get()
            ->concat($begun->clone()->where('state', '!=', Words::RUNNING)->limit(self::ENDED)->get())
            ->map(static fn (ComplianceWorkflowRun $run): array => [
                ...self::line($run),
                'title' => $run->workflow->title,
                'title_ar' => $run->workflow->title_ar ?? $run->workflow->title,
            ])
            ->values()->all();
    }
}
