<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Models\Approval;
use App\Models\Scopes\ApprovalScope;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * How an office asks the one gate for a yes: about its company as one, or, for a group, about the office itself.
 * What is asked for and what was answered is told in the office.
 */
final readonly class AtTheGate
{
    public function __construct(private ApprovalGate $gate, private OfficeEvents $events, private CompanyContext $companies) {}

    /**
     * The same thing asked for again, over the same words, is the request that waits already. Over other words the
     * one before is replaced.
     *
     * @param  array<string, mixed>  $payload
     * @param  array{deployment?: int|null, order?: int|null}  $about  what the event names
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function ask(WorkforceOffice $office, string $operation, Model $subject, string $version, array $payload, User $by, ?string $note = null, array $about = []): array
    {
        $payload = ['office' => (int) $office->id] + $payload;

        foreach ($this->waiting($operation, $subject) as $before) {
            if ($before->subject_version === $version && $this->gate->covers((string) $before->payload_digest, $payload)) {
                return [$before, []];
            }

            $this->putAside($before, $by);
        }

        [$asked, $problems] = $this->gate->request($operation, $by, $payload,
            legalEntityId: $office->isOfAGroup() ? null : (int) $office->legal_entity_id, subjectType: $subject->getMorphClass(), subjectId: (int) $subject->getKey(), subjectVersion: $version,
            note: $note, workforceOfficeId: $office->isOfAGroup() ? (int) $office->id : null);

        if ($asked !== null) {
            $this->events->tell($office, new OfficeEvent(EventType::ApprovalAsked, Actor::person($by), deployment: $about['deployment'] ?? null, order: $about['order'] ?? null, facts: ['approval' => (int) $asked->id, 'operation' => $operation]));
        }

        return [$asked, $problems];
    }

    /** @param  array{deployment?: int|null, order?: int|null}  $about */
    public function answered(WorkforceOffice $office, Approval $answer, User $by, array $about = []): void
    {
        $this->events->tell($office, new OfficeEvent(EventType::ApprovalGiven, Actor::person($by), deployment: $about['deployment'] ?? null, order: $about['order'] ?? null,
            facts: ['approval' => (int) $answer->id, 'operation' => $answer->operation, 'verdict' => $answer->status]));
    }

    /** What nobody has to answer any more, because it was settled another way. */
    public function drop(string $operation, Model $subject, ?User $by, ?int $but = null): void
    {
        foreach ($this->waiting($operation, $subject) as $one) {
            (int) $one->id === $but || $this->putAside($one, $by);
        }
    }

    /** The clock settles things as well, with nobody before it whose companies would open the request. */
    private function putAside(Approval $one, ?User $by): void
    {
        $this->companies->runUnscoped(fn (): array => $this->gate->supersede((int) $one->id, $by));
    }

    /** What waits about something, whoever has it settled. @return iterable<Approval> */
    public function waiting(string $operation, Model $subject): iterable
    {
        return Approval::query()->withoutGlobalScope(ApprovalScope::class)->pending()->forOperation($operation)->forSubject($subject->getMorphClass(), (int) $subject->getKey())->orderBy('id')->get();
    }

    /** Whether a request is of this office. Another's is not there. */
    public static function isOf(Approval $one, WorkforceOffice $office): bool
    {
        return $office->isOfAGroup() ? (int) $one->workforce_office_id === (int) $office->id : $one->workforce_office_id === null && (int) $one->legal_entity_id === (int) $office->legal_entity_id;
    }
}
