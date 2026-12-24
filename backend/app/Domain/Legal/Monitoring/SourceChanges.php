<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Discovery\TellsOfTheLaw;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Support\Reading\TextComparison;
use App\Models\Approval;
use App\Models\LegalChangeImpact;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceText;
use App\Models\LegalSourceVersion;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What happens to a difference between two texts: noticed, read by a person, decided by a person.
 *
 * Nothing here moves a rule. Accepting a change says that it is one, what kind, and from when; what
 * to do about it is a recommendation, and a rule changes only by a new version approved on its own.
 */
final readonly class SourceChanges
{
    public function __construct(
        private ApprovalGate $gate,
        private TaskBoard $tasks,
        private ChangeImpact $impact,
        private ChangeRecommendations $recommendations,
        private AuditLogger $audit,
        private TellsOfTheLaw $outside,
    ) {}

    /** The same new words against the same version are one change however often they are read. */
    public function notice(
        LegalSource $source,
        LegalSourceText $after,
        ?LegalSourceVersion $inForce,
        ?LegalSourceText $before,
        string $foundBy,
        ?LegalSourceCheck $check = null,
        ?User $by = null,
    ): LegalSourceChange {
        $change = LegalSourceChange::query()->createOrFirst([
            'legal_source_id' => $source->id,
            'after_digest' => (string) $after->normalised_digest,
            'before_version_id' => $inForce?->id,
        ], [
            'detected_at' => CarbonImmutable::now(),
            'found_by' => $foundBy,
            'legal_source_check_id' => $check?->id,
            'before_text_id' => $before?->id,
            'after_text_id' => $after->id,
            'comparison' => TextComparison::between(
                $before instanceof LegalSourceText ? $before->words() : $inForce?->original_text,
                $after->words(),
            ),
        ]);

        if ($change->wasRecentlyCreated) {
            $this->audit->log('legal.source_change.detected', $change, [], [
                'legal_source_id' => $source->id,
                'found_by' => $foundBy,
                'before_version_id' => $inForce?->id,
            ], $by);
        }

        return $change;
    }

    /** Who it concerns, what could be done, and somebody to read it. Safe to ask for again. */
    public function follow(LegalSourceChange $change): void
    {
        if (! $change->isOpen()) {
            return;
        }

        /** @var LegalSource $source */
        $source = $change->source;

        $this->recommendations->derive($change, $this->impact->rulesCiting($source));
        $this->impact->assess($change);
        $this->outside->reads($change, LegalChangeImpact::query()->where('legal_source_change_id', $change->id)->pluck('legal_entity_id')->map(intval(...))->all());
        [$reader, $namedBy] = $this->readerOf($source);
        $this->tasks->openFor($change, Task::SOURCE_REVIEW, [
            'title' => (string) $source->name,
            'target_on' => BusinessTime::today()->addDays(self::daysToRead())->toDateString(),
        ], $namedBy, $reader);
    }

    /**
     * Somebody has read it and says what kind of change it is.
     *
     * @return array{0: ?LegalSourceChange, 1: list<string>}
     */
    public function read(LegalSourceChange $change, User $by, string $kind, ?string $takesEffectOn, ?string $note): array
    {
        return DB::transaction(function () use ($change, $by, $kind, $takesEffectOn, $note): array {
            [$row, $problems] = $this->open($change);

            if (! $row instanceof LegalSourceChange) {
                return [null, $problems];
            }

            $problems = array_values(array_filter([
                in_array($kind, LegalSourceChange::KINDS, true) ? null : 'unknown:change_kind',
                $takesEffectOn !== null && ! self::isDate($takesEffectOn) ? 'not_a_date:takes_effect_on' : null,
                $kind === LegalSourceChange::FUTURE_EFFECTIVE && $takesEffectOn === null ? 'missing:takes_effect_on' : null,
                $kind === LegalSourceChange::FUTURE_EFFECTIVE && $takesEffectOn !== null
                    && $takesEffectOn <= BusinessTime::today()->toDateString() ? 'already_in_effect:takes_effect_on' : null,
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            // What was asked for was the earlier reading, so the question is asked again.
            if ($row->approval instanceof Approval && $row->approval->isPending()) {
                $this->gate->withdraw((int) $row->approval->id, $by, null);
                $row->approval_id = null;
            }

            $row->forceFill([
                'change_kind' => $kind,
                'takes_effect_on' => $takesEffectOn,
                'reading_note' => $note,
                'read_by' => $by->id,
                'read_at' => CarbonImmutable::now(),
            ])->save();

            LegalSourceCheck::query()
                ->whereKey($row->legal_source_check_id)
                ->where('changed', true)
                ->whereNull('reviewed_at')
                ->update(['reviewed_at' => CarbonImmutable::now()]);

            // A note is read where the change is, by whoever may open it. The trail says that there is one.
            $this->audit->log('legal.source_change.read', $row, [], [
                'change_kind' => $kind,
                'takes_effect_on' => $takesEffectOn,
                'fields' => trim((string) $note) === '' ? [] : ['reading_note'],
            ], $by);

            return [$row->fresh(), []];
        });
    }

    /** @return array{0: ?LegalSourceChange, 1: list<string>} */
    public function ask(LegalSourceChange $change, User $by, ?string $note = null): array
    {
        return DB::transaction(function () use ($change, $by, $note): array {
            [$row, $problems] = $this->open($change);

            if (! $row instanceof LegalSourceChange) {
                return [null, $problems];
            }

            if ($row->source?->isObserved() === true) {
                return [null, ['the_source_is_only_observed']];
            }

            [$approval, $problems] = $this->approvalFor($row, $by, $note);

            if (! $approval instanceof Approval) {
                return [null, $problems];
            }

            return [$row->fresh(), []];
        });
    }

    /**
     * It is a change, of this kind, from this day.
     *
     * @return array{0: ?LegalSourceChange, 1: list<string>}
     */
    public function accept(LegalSourceChange $change, User $by, ?string $note = null): array
    {
        return DB::transaction(function () use ($change, $by, $note): array {
            [$row, $problems] = $this->open($change);

            if (! $row instanceof LegalSourceChange) {
                return [null, $problems];
            }

            if ($row->source?->isObserved() === true) {
                return [null, ['the_source_is_only_observed']];
            }

            [$approval, $problems] = $this->approvalFor($row, $by, $note);

            if ($approval instanceof Approval && $approval->isPending()) {
                [$approval, $problems] = $this->gate->approve((int) $approval->id, $by, (string) $approval->payload_digest, $note);
            }

            if ($approval instanceof Approval) {
                [$approval, $problems] = $this->gate->consume(ApprovalOperation::SOURCE_CHANGE_ACCEPT, (int) $approval->id, $by, self::payload($row), 'source_change:'.$row->id);
            }

            if (! $approval instanceof Approval) {
                return [null, $problems];
            }

            return [$this->settle($row, LegalSourceChange::ACCEPTED, $approval, $by, $note), []];
        });
    }

    /** @return array{0: ?LegalSourceChange, 1: list<string>} */
    public function refuse(LegalSourceChange $change, User $by, string $note): array
    {
        if (trim($note) === '') {
            return [null, ['missing:reason']];
        }

        return DB::transaction(function () use ($change, $by, $note): array {
            [$row, $problems] = $this->open($change);

            if (! $row instanceof LegalSourceChange) {
                return [null, $problems];
            }

            [$approval, $problems] = $this->approvalFor($row, $by, null);

            if ($approval instanceof Approval && $approval->isPending()) {
                [$approval, $problems] = $this->gate->reject((int) $approval->id, $by, (string) $approval->payload_digest, trim($note));
            }

            if (! $approval instanceof Approval) {
                return [null, $problems];
            }

            return [$this->settle($row, LegalSourceChange::REFUSED, $approval, $by, trim($note)), []];
        });
    }

    /**
     * What an approval of this change is bound to. The words are in it by their digest, so an
     * approval given for one reading never covers another.
     *
     * @return array<string, mixed>
     */
    public static function payload(LegalSourceChange $change): array
    {
        return [
            'legal_source_change_id' => (int) $change->id,
            'legal_source_id' => (int) $change->legal_source_id,
            'after_digest' => (string) $change->after_digest,
            'change_kind' => (string) $change->change_kind,
            'takes_effect_on' => $change->takes_effect_on?->toDateString(),
        ];
    }

    public static function daysToRead(): int
    {
        return max(1, (int) config('premier.legal.monitoring.days_to_read_a_change', 7));
    }

    /** @return array{0: ?Approval, 1: list<string>} */
    private function approvalFor(LegalSourceChange $row, User $by, ?string $note): array
    {
        if (! $row->isRead()) {
            return [null, ['nobody_has_said_what_kind_of_change_it_is']];
        }

        $approval = $row->approval;

        if ($approval instanceof Approval && ($approval->isPending() || ($approval->status === Approval::APPROVED && $this->gate->stillGivenBy($approval)))) {
            return [$approval, []];
        }

        [$approval, $problems] = $this->gate->request(
            ApprovalOperation::SOURCE_CHANGE_ACCEPT,
            $by,
            self::payload($row),
            jurisdictionId: $row->source?->jurisdiction_id,
            subjectType: 'legal_source_change',
            subjectId: (int) $row->id,
            subjectVersion: (string) $row->after_digest,
            note: $note,
        );

        if ($approval instanceof Approval) {
            $row->forceFill(['approval_id' => $approval->id])->save();
            $row->setRelation('approval', $approval);
        }

        return [$approval, $problems];
    }

    private function settle(LegalSourceChange $row, string $state, Approval $approval, User $by, ?string $note): LegalSourceChange
    {
        $row->forceFill([
            'state' => $state,
            'approval_id' => $approval->id,
            'decided_by' => $approval->decided_by ?? $by->id,
            'decided_at' => $approval->decided_at ?? CarbonImmutable::now(),
            'decision_note' => $note,
        ])->save();

        $task = Task::query()->withoutGlobalScope(TaskScope::class)
            ->forSubject($row)->where('kind', Task::SOURCE_REVIEW)->live()->first();

        if ($task instanceof Task) {
            $this->tasks->move($task, Task::DONE, $by);
        }

        $this->audit->log('legal.source_change.'.$state, $row, [], [
            'approval_id' => (int) $approval->id,
            'change_kind' => $row->change_kind,
            'takes_effect_on' => $row->takes_effect_on?->toDateString(),
            'fields' => trim((string) $note) === '' ? [] : ['decision_note'],
        ], $by);

        return $row->fresh() ?? $row;
    }

    /** @return array{0: ?LegalSourceChange, 1: list<string>} */
    private function open(LegalSourceChange $change): array
    {
        /** @var LegalSourceChange $row */
        $row = LegalSourceChange::query()->with(['source', 'approval'])->lockForUpdate()->findOrFail($change->id);

        return $row->isOpen() ? [$row, []] : [null, ['already:'.$row->state]];
    }

    /**
     * The person named to read this source, with whoever named them, or nobody.
     *
     * Nobody is a valid answer. An unassigned change is shown to everybody who may decide it, and a
     * name on it who can no longer act would hide it from the people who can.
     *
     * @return array{0: ?User, 1: ?User}
     */
    private function readerOf(LegalSource $source): array
    {
        $reader = $source->reader;

        return $reader instanceof User && $source->readerNamer instanceof User && self::mayReadChanges($reader)
            ? [$reader, $source->readerNamer]
            : [null, null];
    }

    /** Somebody who can open the change and decide it. */
    public static function mayReadChanges(User $person): bool
    {
        return WorkHolder::problems($person, null, kind: Task::SOURCE_REVIEW) === [];
    }

    private static function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
