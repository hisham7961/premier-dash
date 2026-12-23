<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal\Concerns;

use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\ProblemWords;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What every compliance endpoint does alike: who is asking, whose row it is, and how a refusal reads. */
trait AnswersForCompliance
{
    private function reader(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** A row of another entity is not found, whoever asks, so a guessed id says nothing. */
    private function sameEntity(LegalEntity $entity, Model $row): void
    {
        abort_unless((int) $row->getAttribute('legal_entity_id') === (int) $entity->id, 404);
    }

    private function moduleOr404(string $key): ComplianceModule
    {
        $module = ComplianceModuleRegistry::get($key);
        abort_if($module === null, 404);

        return $module;
    }

    /** Some modules hold more than the legal centre's own permission opens. */
    private function mayRead(ComplianceModule $module, User $reader): bool
    {
        return $reader->hasPermission($module->permission);
    }

    /** @return list<string> */
    private function readableModules(User $reader): array
    {
        return array_keys(array_filter(
            ComplianceModuleRegistry::every(),
            fn (ComplianceModule $module): bool => $this->mayRead($module, $reader),
        ));
    }

    /**
     * Ask a colleague to review a requirement or an entry, on the one task board.
     *
     * @return array{0: Task|null, 1: list<string>}
     */
    private function openReviewTask(Request $request, LegalEntity $entity, Model $subject, string $title, TaskBoard $tasks): array
    {
        $data = $request->validate([
            'assigned_to' => ['required', 'integer'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (! WorkHolder::mayBe((int) $data['assigned_to'], (int) $entity->id)) {
            return [null, ['unknown:assigned_to']];
        }

        [$task, $problems] = $tasks->openFor($subject, Task::COMPLIANCE_REVIEW, [
            'title' => $title,
            'detail' => $data['detail'] ?? null,
            'target_on' => $data['target_on'] ?? null,
        ], $this->reader($request), User::query()->findOrFail((int) $data['assigned_to']));

        // Asked again while the first review is open, the board answers with that one and nothing is new.
        if ($task !== null && $task->wasRecentlyCreated) {
            app(TaskTrail::class)->opened($task, $this->reader($request), ['assigned_to' => (int) $data['assigned_to']]);
        }

        // Asked of somebody else, a yes would tell the reader that a person was asked who never was.
        return $task !== null && (int) $task->assigned_to !== (int) $data['assigned_to']
            ? [null, ['a_review_is_open']]
            : [$task, $problems];
    }

    /**
     * A closed list as a client offers it: the value to send back and its name in both languages.
     *
     * @param  array<string, array{en: string, ar: string}>  $labels
     * @return list<array{value: string, label: string, label_ar: string}>
     */
    private static function choices(array $labels): array
    {
        return array_map(
            static fn (string $value, array $words): array => ['value' => $value, 'label' => $words['en'], 'label_ar' => $words['ar']],
            array_keys($labels),
            array_values($labels),
        );
    }

    /**
     * The words both clients print for what a requirement can say.
     *
     * @return array<string, list<array{value: string, label: string, label_ar: string}>>
     */
    private static function requirementWords(): array
    {
        return [
            'source_classes' => self::choices(RequirementVocabulary::sourceLabels()),
            'statuses' => self::choices(RequirementVocabulary::statusLabels()),
            'applicability' => self::choices(RequirementVocabulary::applicabilityLabels()),
            'platforms' => self::choices(RequirementVocabulary::platformLabels()),
        ];
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems, ?RecordKind $kind = null): JsonResponse
    {
        $details = ProblemWords::explain($problems, $kind);

        return response()->json([
            'error' => 'unprocessable',
            'message' => implode(' ', array_unique(array_column($details, 'en'))),
            'message_ar' => implode(' ', array_unique(array_column($details, 'ar'))),
            'problems' => $problems,
            'details' => $details,
        ], 422);
    }
}
