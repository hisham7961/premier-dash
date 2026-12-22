<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Documents\Correspondence\Checklist;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalCorrespondenceView;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The work a letter gives: what has to be found to send, and who is doing what about it.
 *
 * Tasks go on the one shared board and are moved, assigned and closed where every other task is.
 */
final class LegalCorrespondenceWorkController extends Controller
{
    public function __construct(
        private readonly Checklist $checklist,
        private readonly TaskBoard $board,
        private readonly LegalCorrespondenceView $view,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** List something the authority asked to be sent. */
    public function addItem(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admit($entity, $correspondence);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_required' => ['sometimes', 'boolean'],
            // The passage of the letter that asks for it.
            'finding_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        [$item, $problems] = $this->checklist->add($correspondence, $data, $request->user());

        return $this->view->answer([$item === null ? null : $correspondence->fresh(), $problems], $request->user(), 201);
    }

    /** Say that an item was found, that there is none, or that it is still to be looked for. */
    public function decideItem(
        Request $request,
        LegalEntity $entity,
        LegalCorrespondence $correspondence,
        LegalCorrespondenceRequirement $requirement,
    ): JsonResponse {
        $this->view->admit($entity, $correspondence);
        abort_unless((int) $requirement->legal_correspondence_id === (int) $correspondence->id, 404);

        $data = $request->validate([
            'state' => ['required', 'string', 'in:'.implode(',', LegalCorrespondenceRequirement::STATES)],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$item, $problems] = $this->checklist->decide(
            $requirement,
            (string) $data['state'],
            isset($data['legal_document_id']) ? (int) $data['legal_document_id'] : null,
            $data['note'] ?? null,
            $request->user(),
        );

        return $this->view->answer([$item === null ? null : $correspondence->fresh(), $problems], $request->user());
    }

    public function removeItem(
        Request $request,
        LegalEntity $entity,
        LegalCorrespondence $correspondence,
        LegalCorrespondenceRequirement $requirement,
    ): JsonResponse {
        $this->view->admit($entity, $correspondence);
        abort_unless((int) $requirement->legal_correspondence_id === (int) $correspondence->id, 404);

        [$gone, $problems] = $this->checklist->remove($requirement, $request->user());

        return $this->view->answer([$gone ? $correspondence->fresh() : null, $problems], $request->user());
    }

    /** Give somebody something to do about this letter. */
    public function openTask(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admit($entity, $correspondence);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'assign_to' => ['sometimes', 'nullable', 'integer'],
        ]);

        $to = isset($data['assign_to']) ? User::query()->find((int) $data['assign_to']) : null;

        if (isset($data['assign_to'])) {
            $problems = $to === null
                ? ['assignee_not_found']
                : WorkHolder::problems($to, (int) $correspondence->legal_entity_id, $correspondence->company_id === null ? null : (int) $correspondence->company_id);

            if ($problems !== []) {
                return $this->view::refused($problems);
            }
        }

        [$task, $problems] = $this->board->openFor(
            $correspondence,
            Task::CORRESPONDENCE_ACTION,
            ['title' => $data['title'], 'detail' => $data['detail'] ?? null, 'target_on' => $data['target_on'] ?? null],
            $request->user(),
            $to,
        );

        if ($task !== null) {
            $this->audit->log('legal.task.opened', $task, [], [
                'kind' => (string) $task->kind,
                'correspondence_id' => (int) $correspondence->id,
                'assigned_to' => $to?->id,
            ], $request->user());
        }

        return $this->view->answer([$task === null ? null : $correspondence->fresh(), $problems], $request->user(), 201);
    }

    /** Who a task about this letter could be given to: whoever can open the letter. */
    public function people(LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admit($entity, $correspondence);

        $people = collect(WorkHolder::forEntity((int) $entity->id));

        if ($correspondence->company_id !== null) {
            $reaching = User::query()->whereKey($people->pluck('id')->all())->get()
                ->filter(static fn (User $person): bool => $person->canAccessCompany((int) $correspondence->company_id))
                ->modelKeys();
            $people = $people->whereIn('id', $reaching);
        }

        return response()->json(['data' => $people->values()->all()]);
    }
}
