<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\Dates\ApprovalDates;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Worded;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEscalation;
use App\Models\LegalRisk;
use App\Models\LegalSourceChange;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What waits for one person: the work given to them, the decisions they may take, and the duties
 * they were asked to step in on.
 *
 * It lists what is already on record elsewhere and keeps nothing. Finishing a task, deciding a
 * request and answering an escalation each happen where they always did.
 */
final class Inbox
{
    public const TASK = 'task';

    public const DECISION = 'decision';

    public const STEP_IN = 'step_in';

    /** @var list<string> */
    public const KINDS = [self::TASK, self::DECISION, self::STEP_IN];

    public const OVERDUE = 'overdue';

    public const THIS_WEEK = 'next_7_days';

    public const THIS_MONTH = 'next_30_days';

    public const LATER = 'later';

    public const NO_DATE = 'no_date';

    /** @var list<string> the most pressing first */
    public const DUE = [self::OVERDUE, self::THIS_WEEK, self::THIS_MONTH, self::LATER, self::NO_DATE];

    /** What a decision and an escalation are until somebody acts: a task says more about itself. */
    public const WAITING = 'waiting';

    /** @var list<string> */
    public const STATES = [Task::OPEN, Task::IN_PROGRESS, Task::BLOCKED, self::WAITING];

    public const LIMIT = 500;

    /** @var array<int, ?LegalEntity> */
    private array $entities = [];

    /** @var array<int, string> */
    private array $today = [];

    public function __construct(
        private readonly LegalEntityContext $context,
        private readonly ApprovalGate $gate,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    /**
     * @param  array{kind?: ?string, due?: ?string, state?: ?string, entity?: ?int, company?: ?int}  $only
     * @return array{items: list<array<string, mixed>>, counts: array<string, int>, elsewhere: int}
     */
    public function of(User $reader, array $only = []): array
    {
        $this->entities = LegalEntity::query()->whereKey($this->context->ids())->with('jurisdiction')->get()->keyBy('id')->all();

        $company = $only['company'] ?? null;
        $entity = $only['entity'] ?? null;
        $ofTheCompany = $company === null ? [] : $this->holding($company);

        $all = array_values(array_filter(
            array_map(
                fn (array $item): array => [...$item, 'due' => $this->dueState($item['on'], $item['entity_id'])],
                [...$this->tasks($reader), ...$this->decisions($reader), ...$this->escalations($reader)],
            ),
            static fn (array $item): bool => ($entity === null || $item['entity_id'] === $entity)
                && ($company === null || $item['company_id'] === $company
                    || ($item['company_id'] === null && in_array($item['entity_id'], $ofTheCompany, true))),
        ));

        // Counted before the kind, the state and the date narrow the list, so that a reader who has
        // narrowed it still sees what they are not looking at.
        $counts = ['total' => count($all)];

        foreach (['kind' => self::KINDS, 'due' => self::DUE] as $by => $values) {
            foreach ($values as $value) {
                $counts[$value] = count(array_filter($all, static fn (array $item): bool => $item[$by] === $value));
            }
        }

        $items = array_values(array_filter($all, static fn (array $item): bool => (($only['kind'] ?? null) === null || $item['kind'] === $only['kind'])
            && (($only['due'] ?? null) === null || $item['due'] === $only['due'])
            && (($only['state'] ?? null) === null || $item['state'] === $only['state'])));

        // By the date that matters, and what has none by how long it has waited.
        usort($items, static fn (array $a, array $b): int => [$a['on'] === null, $a['on'], $a['since'], $a['id']]
            <=> [$b['on'] === null, $b['on'], $b['since'], $b['id']]);

        return [
            'items' => $this->worded(array_slice($items, 0, self::LIMIT)),
            'counts' => $counts,
            'elsewhere' => $this->elsewhere($reader),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function tasks(User $reader): array
    {
        $named = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $items = [];

        foreach (Task::query()->live()->assignedTo((int) $reader->id)->with(['subject', 'assigner:id,name'])->get() as $task) {
            // A corrective action says who the dispute is with. It is still theirs to do, so it is
            // listed with its words withheld and not left out.
            $withheld = $task->kind === Task::RISK_CORRECTIVE_ACTION && ! $named;
            $target = $task->target_on?->toDateString();
            $statutory = $task->statutoryDueOn();

            $items[] = [
                'kind' => self::TASK,
                'id' => (int) $task->id,
                'title' => $withheld ? null : ['en' => $task->title, 'ar' => $task->title],
                'is_title_withheld' => $withheld,
                'detail' => $withheld ? null : $task->detail,
                'what' => Worded::of('task_kind', (string) $task->kind),
                'state' => (string) $task->state,
                'blocked_reason' => $withheld ? null : $task->blocked_reason,
                'on' => self::earlier($target, $statutory),
                'target_on' => $target,
                'statutory_due_on' => $statutory,
                'since' => ($task->assigned_at ?? $task->created_at)?->toIso8601String(),
                'from' => $task->assigner?->only(['id', 'name']),
                'entity_id' => $task->legal_entity_id === null ? null : (int) $task->legal_entity_id,
                'company_id' => $task->company_id === null ? null : (int) $task->company_id,
                'link' => self::whereItIs($task->subject),
            ];
        }

        return $items;
    }

    /**
     * Requests this reader may decide, leaving out their own where a second person is asked for.
     *
     * @return list<array<string, mixed>>
     */
    private function decisions(User $reader): array
    {
        $items = [];

        foreach (Approval::query()->pending()->with('requester:id,name')->orderBy('id')->get() as $request) {
            $own = (int) $request->requested_by === (int) $reader->id;

            if (! $this->gate->mayDecide($reader, (string) $request->operation)
                || ($own && ApprovalOperation::needsASecondPerson((string) $request->operation))) {
                continue;
            }

            $items[] = [
                'kind' => self::DECISION,
                'id' => (int) $request->id,
                'title' => ApprovalDates::called((string) $request->operation),
                'is_title_withheld' => false,
                'detail' => $request->request_note,
                'what' => null,
                'state' => self::WAITING,
                'blocked_reason' => null,
                'on' => null,
                'target_on' => null,
                'statutory_due_on' => null,
                'since' => $request->requested_at?->toIso8601String(),
                'from' => $request->requester?->only(['id', 'name']),
                'entity_id' => $request->legal_entity_id === null ? null : (int) $request->legal_entity_id,
                'company_id' => $request->company_id === null ? null : (int) $request->company_id,
                'link' => '/legal/approvals?request='.$request->id,
            ];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private function escalations(User $reader): array
    {
        $items = [];

        $asked = LegalObligationEscalation::query()
            ->where('raised_to', $reader->id)
            ->whereNull('answered_at')
            ->with(['obligation.rule', 'raiser:id,name'])
            ->get();

        foreach ($asked as $escalation) {
            $duty = $escalation->obligation;

            $items[] = [
                'kind' => self::STEP_IN,
                'id' => (int) $escalation->id,
                'title' => $duty?->called(),
                'is_title_withheld' => false,
                'detail' => $escalation->reason,
                'what' => null,
                'state' => self::WAITING,
                'blocked_reason' => null,
                'on' => $duty?->due_on?->toDateString(),
                'target_on' => null,
                'statutory_due_on' => $duty?->due_on?->toDateString(),
                'since' => $escalation->raised_at?->toIso8601String(),
                'from' => $escalation->raiser?->only(['id', 'name']),
                'entity_id' => (int) $escalation->legal_entity_id,
                'company_id' => null,
                'link' => $duty === null ? null : '/legal/status/'.$duty->id,
            ];
        }

        return $items;
    }

    /**
     * How much of this reader's own work belongs to entities they reach and are not looking at.
     *
     * Choosing one company narrows every legal page to it. On a list of a person's own work that
     * would read as having nothing to do, so the rest is counted and nothing else is said of it.
     */
    private function elsewhere(User $reader): int
    {
        $unseen = array_values(array_diff(LegalEntityContext::grantedTo($reader), $this->context->ids()));

        if ($unseen === []) {
            return 0;
        }

        return $this->context->runUnscoped(static fn (): int => Task::query()->withoutGlobalScope(TaskScope::class)
            ->live()->assignedTo((int) $reader->id)->whereIn('legal_entity_id', $unseen)->count()
            + LegalObligationEscalation::query()
                ->where('raised_to', $reader->id)->whereNull('answered_at')->whereIn('legal_entity_id', $unseen)->count());
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function worded(array $items): array
    {
        $companyIds = array_values(array_unique(array_filter(array_column($items, 'company_id'))));
        $companies = $companyIds === [] ? collect() : Company::query()->whereKey($companyIds)->pluck('name', 'id');

        return array_map(function (array $item) use ($companies): array {
            $entity = $item['entity_id'] === null ? null : ($this->entities[$item['entity_id']] ?? null);
            $company = $item['company_id'] === null ? null : $companies->get($item['company_id']);

            return [
                'key' => $item['kind'].':'.$item['id'],
                'kind' => Worded::of('inbox_kind', $item['kind']),
                'id' => $item['id'],
                'what' => $item['what'],
                'title' => $item['title'],
                'is_title_withheld' => $item['is_title_withheld'],
                'detail' => $item['detail'],
                'state' => Worded::of('work_state', $item['state']),
                'blocked_reason' => $item['blocked_reason'],
                'due' => Worded::of('due_state', $item['due']),
                'on' => $item['on'],
                'days_left' => $item['on'] === null ? null : (int) CarbonImmutable::parse($this->todayFor($item['entity_id']))
                    ->diffInDays(CarbonImmutable::parse($item['on']), false),
                'target_on' => $item['target_on'],
                'statutory_due_on' => $item['statutory_due_on'],
                'since' => $item['since'],
                'from' => $item['from'],
                'entity' => $entity === null ? null : [
                    'id' => (int) $entity->id, 'name' => $entity->displayName('en'), 'name_ar' => $entity->displayName('ar'),
                ],
                'company' => $company === null ? null : ['id' => $item['company_id'], 'name' => $company],
                'link' => RecordPage::of($item['link'], $item['entity_id']),
            ];
        }, $items);
    }

    /** Late by the day it is where the entity answers to the law. */
    private function dueState(?string $on, ?int $entityId): string
    {
        if ($on === null) {
            return self::NO_DATE;
        }

        $today = CarbonImmutable::parse($this->todayFor($entityId));

        return match (true) {
            $on < $today->toDateString() => self::OVERDUE,
            $on <= $today->addDays(7)->toDateString() => self::THIS_WEEK,
            $on <= $today->addDays(30)->toDateString() => self::THIS_MONTH,
            default => self::LATER,
        };
    }

    private function todayFor(?int $entityId): string
    {
        $entity = $entityId === null ? null : ($this->entities[$entityId] ?? null);

        return $entity === null
            ? BusinessTime::today()->toDateString()
            : $this->today[(int) $entity->id] ??= $this->clock->today($entity)->toDateString();
    }

    /** @return list<int> */
    private function holding(int $companyId): array
    {
        return array_values(array_map(
            static fn (LegalEntity $entity): int => (int) $entity->id,
            array_filter($this->entities, static fn (?LegalEntity $entity): bool => $entity !== null
                && in_array($companyId, EntityBooks::verifiedCompanies($entity), true)),
        ));
    }

    private static function earlier(?string $a, ?string $b): ?string
    {
        return $a === null || $b === null ? $a ?? $b : min($a, $b);
    }

    private static function whereItIs(?Model $subject): ?string
    {
        return match (true) {
            $subject instanceof LegalObligation => '/legal/status/'.$subject->id,
            $subject instanceof LegalRisk => '/legal/risks/'.$subject->id,
            $subject instanceof LegalCase => '/legal/cases/'.$subject->id,
            $subject instanceof LegalCorrespondence => '/legal/correspondence/'.$subject->id,
            $subject instanceof LegalDocument => '/legal/documents/'.$subject->id,
            $subject instanceof LegalSourceChange => '/legal/sources/changes/'.$subject->id,
            default => null,
        };
    }
}
