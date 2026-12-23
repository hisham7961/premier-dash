<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Acts;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Legal\Audit\RemediationRequests;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\Work\RequestsOutOfReach;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Models\Approval;
use App\Models\BooksAuditFinding;
use App\Models\Company;
use App\Models\LegalAdviceRequest;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * What a yes to a proposed act means: a person has the work, and nothing has left.
 *
 * It takes the permission to approve acts besides the one the gate asks for, because what is taken up
 * here ends outside. A record that moved while the request waited is a different proposal. And one about
 * a letter is answered, either way, by whoever could open the letter.
 */
final readonly class ProposalDecision implements DecisionRule
{
    public function __construct(
        private TaskBoard $board,
        private TaskTrail $trail,
        private RemediationRequests $corrections,
        private RequestsOutOfReach $elsewhere,
    ) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        if ($this->elsewhere->among([$request]) !== []) {
            return ['not_permitted'];
        }

        if ($decision !== Approval::APPROVED) {
            return [];
        }

        if (! $by->hasPermission(Permissions::LEGAL_APPROVE_ACTIONS)) {
            return ['not_permitted'];
        }

        $record = $this->recordOf($request);

        return match (true) {
            $record === null => ['unknown:subject'],
            ! ActsWanted::stillWanted($record), ActsWanted::standsAt($record) !== $request->subject_version => ['state_moved'],
            default => [],
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $record = $decided->isApproved() ? $this->recordOf($decided) : null;

        if ($record === null) {
            return;
        }

        $locale = OfficerProposals::localeOf($by);
        $act = (string) $decided->payload['act'];
        $title = (string) __('legal_acts.task.title', ['act' => OfficerWords::plain('operation.'.$act, $locale), 'about' => $this->aboutIn($record, $locale)], $locale);

        if ($record instanceof BooksAuditFinding) {
            $this->correct($record, $title, $by);

            return;
        }

        [$task, $problems] = $this->board->openFor($record, self::kindFor($record), [
            'title' => $title,
            'detail' => (string) __('legal_acts.task.detail.'.$act, [], $locale),
            'target_on' => $decided->payload['due_on'] ?? null,
        ], $by);

        if ($task === null) {
            // Both or neither: a yes that left nobody with the work would read as work under way.
            throw new RuntimeException('Taking up a proposed act opened no work: '.implode(', ', $problems));
        }

        if ($task->wasRecentlyCreated) {
            $this->trail->opened($task, $by, ['approval_id' => (int) $decided->id]);
        }
    }

    /** A correction in the books is asked of a person, the way the audit asks for one. Nothing here changes them. */
    private function correct(BooksAuditFinding $finding, string $note, User $by): void
    {
        $company = Company::query()->find($finding->company_id);
        $entity = $company === null ? null : EntityBooks::entityOf($company);
        $problems = ['no_legal_entity'];

        if ($entity instanceof LegalEntity) {
            [$request, $problems] = $this->corrections->open($entity, $finding, $note, $by);

            if ($request !== null) {
                return;
            }
        }

        throw new RuntimeException('Taking up a correction asked nobody for it: '.implode(', ', $problems));
    }

    private function recordOf(Approval $request): ?Model
    {
        $about = $request->payload['about'] ?? [];

        return ActsWanted::record((string) ($about['kind'] ?? ''), (int) ($about['id'] ?? 0));
    }

    private static function kindFor(Model $record): string
    {
        return match (true) {
            $record instanceof LegalObligation => Task::OBLIGATION_FILING,
            $record instanceof LegalEntityRegistration => Task::REGISTRATION_RENEWAL,
            $record instanceof LegalCorrespondence => Task::CORRESPONDENCE_ACTION,
            $record instanceof LegalAdviceRequest => Task::ADVISER_REQUEST,
            default => Task::GENERAL,
        };
    }

    /** What it is about, in the reader's words and with nothing that somebody typed. */
    private function aboutIn(Model $record, string $locale): string
    {
        return ActWords::about($record)[$locale];
    }
}
