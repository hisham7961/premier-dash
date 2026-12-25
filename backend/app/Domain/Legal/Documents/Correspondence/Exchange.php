<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Work\WhoHasIt;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceDraft;
use App\Models\LegalCorrespondenceEvent;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * An authority's letter, our answer, their answer to that, as the one exchange it is.
 *
 * Each letter is its own record with its own state. This follows what each replies to, up to the
 * first and down to the last, and puts everything that happened to any of them in the order it
 * happened.
 */
final class Exchange
{
    /** An exchange is a handful of letters. The bound is there so a damaged row costs a short answer. */
    private const MOST_LETTERS = 60;

    /** @return Collection<int, LegalCorrespondence> every letter of the exchange, oldest first */
    public function lettersWith(LegalCorrespondence $letter): Collection
    {
        $first = $letter;
        $seen = [(int) $letter->id => true];

        while (count($seen) < self::MOST_LETTERS && $first->replies_to_id !== null && ! isset($seen[(int) $first->replies_to_id])) {
            $earlier = LegalCorrespondence::query()
                ->whereKey($first->replies_to_id)
                ->where('legal_entity_id', $letter->legal_entity_id)
                ->first();

            if ($earlier === null) {
                break;
            }

            $seen[(int) $earlier->id] = true;
            $first = $earlier;
        }

        $found = [(int) $first->id];
        $newest = $found;

        while ($newest !== [] && count($found) < self::MOST_LETTERS) {
            $newest = LegalCorrespondence::query()
                ->where('legal_entity_id', $letter->legal_entity_id)
                ->whereIn('replies_to_id', $newest)
                ->whereNotIn('id', $found)
                ->orderBy('id')
                ->limit(self::MOST_LETTERS)
                ->pluck('id')
                ->map(intval(...))
                ->all();
            $found = [...$found, ...$newest];
        }

        return LegalCorrespondence::query()
            ->whereIn('id', $found)
            ->withAnswered()
            ->with([
                'document.attachment', 'authority:id,name,name_ar', 'jurisdiction:id,name,name_ar',
                'demandReviewer:id,name', 'deadlineReviewer:id,name',
            ])
            ->orderBy('id')
            ->get();
    }

    /**
     * What happened, in order. Facts and no sentences: each client words them in its own language.
     *
     * The caller masks what a reader may not see. `words` marks what would need it.
     *
     * @param  Collection<int, LegalCorrespondence>  $letters
     * @return list<array<string, mixed>>
     */
    public function timeline(Collection $letters): array
    {
        $ids = $letters->modelKeys();

        if ($ids === []) {
            return [];
        }

        // The legal officer opens a reply and writes its first words with the rights of whoever let it. Nobody did that here.
        $officers = array_fill_keys($letters->loadMissing('officerItem')->filter(static fn (LegalCorrespondence $letter): bool => $letter->isTheOfficers())->modelKeys(), true);
        $person = static fn (int $letter, bool $first, ?string $name): ?string => $first && isset($officers[$letter]) ? null : $name;

        $moves = LegalCorrespondenceEvent::query()
            ->whereIn('legal_correspondence_id', $ids)
            ->with(['actedBy:id,name', 'proofDocument:id,legal_entity_id'])
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalCorrespondenceEvent $event): array => self::entry('moved', (int) $event->legal_correspondence_id, $event->acted_at, $person((int) $event->legal_correspondence_id, $event->from_state === null, $event->actedBy?->name)) + [
                'from' => $event->from_state,
                'to' => (string) $event->to_state,
                'approval_id' => $event->approval_id === null ? null : (int) $event->approval_id,
                'proof_kind' => $event->proof_document_id !== null ? 'document' : ($event->hasProof() ? 'reference' : null),
                // A paper proves it all the same, for a reader who is not told which.
                'proof_document_id' => $event->proofDocument === null ? null : (int) $event->proofDocument->id,
                'proof_received_on' => $event->proof_received_on?->toDateString(),
                'words' => array_filter([
                    'note' => $event->note,
                    'proof_reference' => $event->proof_reference,
                    'proof_party' => $event->proof_party,
                ]),
            ]);

        $drafts = LegalCorrespondenceDraft::query()
            ->whereIn('legal_correspondence_id', $ids)
            ->with('author:id,name')
            ->orderBy('version')
            ->get(['id', 'legal_entity_id', 'legal_correspondence_id', 'version', 'method', 'authored_by', 'authored_at'])
            ->map(static fn (LegalCorrespondenceDraft $draft): array => self::entry('draft_saved', (int) $draft->legal_correspondence_id, $draft->authored_at, $person((int) $draft->legal_correspondence_id, (int) $draft->version === 1, $draft->author?->name)) + [
                'version' => (int) $draft->version,
                'method' => (string) $draft->method,
            ]);

        $settled = $letters->flatMap(static fn (LegalCorrespondence $letter): array => array_filter([
            $letter->requested_action_reviewed_at === null ? null : self::entry('demand_settled', (int) $letter->id, $letter->requested_action_reviewed_at, $letter->demandReviewer?->name),
            $letter->response_due_reviewed_at === null ? null : self::entry('deadline_settled', (int) $letter->id, $letter->response_due_reviewed_at, $letter->deadlineReviewer?->name) + [
                'on' => $letter->responseDueOn(),
            ],
        ]));

        $found = LegalCorrespondenceRequirement::query()
            ->whereIn('legal_correspondence_id', $ids)
            ->whereNotNull('decided_at')
            ->with('decider:id,name')
            ->get()
            ->map(static fn (LegalCorrespondenceRequirement $item): array => self::entry('item_'.$item->state, (int) $item->legal_correspondence_id, $item->decided_at, $item->decider?->name) + [
                'words' => array_filter(['title' => $item->title, 'title_ar' => $item->title_ar]),
            ]);

        $tasks = Task::query()
            ->where('subject_type', (new LegalCorrespondence)->getMorphClass())
            ->whereIn('subject_id', $ids)
            ->with(['creator:id,name', 'completer:id,name'])
            ->get()
            ->flatMap(static fn (Task $task): array => array_filter([
                self::entry('task_opened', (int) $task->subject_id, $task->created_at, $task->creator?->name) + ['task_id' => (int) $task->id, 'words' => ['title' => $task->title]],
                $task->completed_at === null ? null : self::entry('task_done', (int) $task->subject_id, $task->completed_at, WhoHasIt::finishedBy($task, Auth::user())) + ['task_id' => (int) $task->id, 'words' => ['title' => $task->title]],
            ]));

        return collect([...$moves, ...$drafts, ...$settled, ...$found, ...$tasks, ...$this->decisions($ids)])
            ->sortBy([['at', 'asc'], static fn (array $one, array $other): int => self::step($one) <=> self::step($other), ['correspondence_id', 'asc']])
            ->values()
            ->all();
    }

    /**
     * What has to be answered next: the nearest day somebody confirmed, or the first letter whose
     * day nobody has settled. The second is said as a question and never as a date.
     *
     * @param  Collection<int, LegalCorrespondence>  $letters
     * @return array{correspondence_id: int, deadline: array<string, mixed>}|null
     */
    public function next(Collection $letters, ?CarbonImmutable $now = null): ?array
    {
        $days = new WorkingDays;
        $open = $letters
            ->map(static fn (LegalCorrespondence $letter): array => [
                'correspondence_id' => (int) $letter->id,
                'deadline' => ResponseDeadline::of($letter, $letter->isAnswered(), $now, $days),
            ]);

        return $open
            ->filter(static fn (array $row): bool => in_array($row['deadline']['position'], [ResponseDeadline::OVERDUE, ResponseDeadline::DUE], true))
            ->sortBy('deadline.on')
            ->first()
            ?? $open->first(static fn (array $row): bool => in_array($row['deadline']['position'], ResponseDeadline::OPEN_QUESTIONS, true));
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function decisions(array $ids): array
    {
        $approvals = Approval::query()
            ->forOperation(ApprovalOperation::CORRESPONDENCE_SEND)
            ->where('subject_type', LegalCorrespondence::class)
            ->whereIn('subject_id', $ids)
            ->pluck('subject_id', 'id');

        return ApprovalEvent::query()
            ->whereIn('approval_id', $approvals->keys())
            // Spending it is the letter being recorded as sent, which is there already.
            ->whereNotIn('action', [ApprovalEvent::CONSUMED, ApprovalEvent::REFUSED])
            ->with('actor:id,name')
            ->orderBy('id')
            ->get()
            ->map(static fn (ApprovalEvent $event): array => self::entry('approval_'.$event->action, (int) $approvals[$event->approval_id], $event->occurred_at, $event->actor?->name) + [
                'approval_id' => (int) $event->approval_id,
                // A request is closed by the platform when the letter changes under it, and the note
                // then is a word for why and not something a person wrote.
                ...($event->action === ApprovalEvent::SUPERSEDED
                    ? ['because' => $event->note]
                    : ['words' => array_filter(['note' => $event->note])]),
            ])
            ->all();
    }

    /**
     * Where an event stands among others of the same second.
     *
     * One act can record several, and a letter can only be written after it was opened, approved
     * after it was written and sent after it was approved.
     *
     * @param  array<string, mixed>  $entry
     */
    private static function step(array $entry): int
    {
        return match (true) {
            in_array($entry['to'] ?? null, [CorrespondenceVocabulary::RECEIVED, CorrespondenceVocabulary::INTERNAL_DRAFT], true) && $entry['from'] === null => 0,
            str_ends_with((string) $entry['kind'], '_settled') => 1,
            $entry['kind'] === 'draft_saved' => 3,
            $entry['kind'] === 'approval_requested' => 4,
            str_starts_with((string) $entry['kind'], 'approval_') => 5,
            $entry['kind'] === 'moved' => 6,
            default => 2,
        };
    }

    /** @return array<string, mixed> */
    private static function entry(string $kind, int $letterId, ?CarbonImmutable $at, ?string $by): array
    {
        return ['kind' => $kind, 'correspondence_id' => $letterId, 'at' => $at?->toIso8601String(), 'by' => $by];
    }
}
