<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\OutsideAdvisers;
use App\Domain\Legal\Closing\ClosingDuties;
use App\Domain\Legal\Closing\ClosingGuard;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\AdviserAssignment;
use App\Models\ClosingPeriod;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalDocument;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * What an adviser asks of the business: something to be done, or a paper or a figure that is missing.
 *
 * It becomes a task on the one board, on the list of somebody the adviser already works with. They
 * cannot name anybody else, because a list of the business's people is not something they were given.
 *
 * It can be for a closing, which then waits for the answer (`AdviceAwaited`).
 */
final class AdviceRequests
{
    public const OPENED = 'advisor.request_opened';

    public const ANSWERED = 'advisor.request_answered';

    public const CLOSED = 'advisor.request_closed';

    public const WITHDRAWN = 'advisor.request_withdrawn';

    public function __construct(
        private readonly TaskBoard $board,
        private readonly TaskTrail $tasks,
        private readonly AuditLogger $audit,
        private readonly ClosingGuard $closings,
        private readonly Assignments $assignments,
    ) {}

    /**
     * Ask, or find the same question where it was asked already and not finished with.
     *
     * @param  array{kind: string, title: string, detail?: ?string, needed_on?: ?string, asked_of?: ?int}  $given
     * @param  ClosingPeriod|null  $closing  the one that waits for the answer, among those they were offered
     * @return array{0: LegalAdviceRequest|null, 1: list<string>}
     */
    public function raise(User $adviser, UserLegalEntityAccess $engagement, ?AdviceSubject $about, array $given, ?ClosingPeriod $closing = null): array
    {
        $contacts = $this->contacts($engagement);
        $asked = isset($given['asked_of']) ? $contacts->firstWhere('id', (int) $given['asked_of']) : $contacts->first();
        $neededOn = $given['needed_on'] ?? null;

        $problems = array_keys(array_filter([
            'kind_unknown' => ! in_array($given['kind'], LegalAdviceRequest::KINDS, true),
            'not_somebody_you_work_with' => isset($given['asked_of']) && $asked === null,
            'needed_on_has_passed' => $neededOn !== null && $neededOn < EngagementTerms::today(),
            'area_not_opened:'.($about?->area() ?? '') => $about !== null && ! in_array($about->area(), $engagement->areas ?? [], true),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $key = self::keyOf($given['kind'], $given['title'], $about, $closing);

        return DB::transaction(function () use ($adviser, $engagement, $about, $closing, $given, $asked, $neededOn, $key): array {
            // Two presses of the same button meet here, and the second finds what the first wrote.
            OutsideAdvisers::engagementsFor((int) $engagement->legal_entity_id)->whereKey($engagement->id)->lockForUpdate()->first();

            $before = self::asked($engagement, $key)->first();

            if ($before !== null) {
                return [$before, []];
            }

            $request = LegalAdviceRequest::query()->create([
                'legal_entity_id' => $engagement->legal_entity_id,
                'engagement_id' => $engagement->id,
                'asked_by' => $adviser->id,
                'kind' => $given['kind'],
                'title' => mb_substr(trim($given['title']), 0, 200),
                'detail' => filled($given['detail'] ?? null) ? trim((string) $given['detail']) : null,
                'subject_kind' => $about?->kind,
                'subject_id' => $about?->record->getKey(),
                'closing_period_id' => $closing?->id,
                'closing_tied_by' => $closing === null ? null : $adviser->id,
                'needed_on' => $neededOn,
                'asked_of' => $asked?->id,
                'dedupe_key' => $key,
                'state' => LegalAdviceRequest::OPEN,
            ]);

            [$task, $refused] = $this->board->openFor($request, Task::ADVISER_REQUEST, [
                'title' => $request->title,
                'detail' => $request->detail,
                'target_on' => $neededOn,
            ], $adviser, $asked);

            // Everybody they can ask can open the work, so a refusal here is a fault and takes the
            // question with it.
            $this->tasks->opened($task ?? throw new LogicException(implode(' ', $refused)), $adviser);
            $this->audit->log(self::OPENED, $request, [], self::said($request) + ['asked_of' => $asked?->id], $adviser);

            return [$request, []];
        });
    }

    /**
     * Answer it, in words or with a paper that is in the register already.
     *
     * Where a closing waits for it, whoever answers has worked on that period: it is not for its
     * reviewer or its approver, and from then on they are among those who prepared it. Once the period
     * is approved the answer is nothing but an answer.
     *
     * @return list<string>
     */
    public function answer(User $by, LegalAdviceRequest $request, ?string $answer, ?LegalDocument $paper): array
    {
        $answer = filled($answer) ? trim((string) $answer) : null;
        $engagement = $request->engagement;
        // The engagement is what they answer under, whichever companies they are looking at.
        $closing = $request->closing_period_id === null ? null
            : ClosingPeriod::query()->withoutCompanyScope()->unapproved()->find($request->closing_period_id);

        $problems = array_keys(array_filter([
            'request_is_settled' => ! $request->isOpen(),
            'closing_is_theirs_to_sign' => $closing !== null && ClosingDuties::whyNotPrepare($closing, $by) !== null,
            'answer_says_nothing' => $answer === null && $paper === null,
            'needs_copies' => $paper !== null && $engagement?->may_take_copies !== true,
            // It would be an address that answers nobody: the paper does not exist for them.
            'paper_is_privileged' => $paper?->privileged_at !== null && $engagement?->opens_privileged !== true,
            'paper_has_no_file' => $paper !== null && $paper->ai_attachment_id === null,
        ]));

        if ($problems !== []) {
            return $problems;
        }

        return DB::transaction(function () use ($by, $request, $answer, $paper, $closing): array {
            if (self::stateNow($request) !== LegalAdviceRequest::OPEN) {
                return ['request_is_settled'];
            }

            $worked = $closing === null ? [] : $this->closings->worked($closing, $by);

            if ($paper !== null) {
                $this->assignments->give($by, $request->engagement, 'document', (int) $paper->id, ['origin' => AdviserAssignment::HANDED_OVER, 'copy' => true, 'purpose' => $request->title]);
            }

            $this->settle($by, $request, [
                'state' => LegalAdviceRequest::ANSWERED,
                'answer' => $answer,
                'answer_document_id' => $paper?->id,
                'answered_by' => $by->id,
                'answered_at' => now(),
            ], Task::DONE, self::ANSWERED, $worked);

            return [];
        });
    }

    /**
     * The adviser has what they asked for, or no longer needs it.
     *
     * @return list<string>
     */
    public function close(User $adviser, LegalAdviceRequest $request): array
    {
        return DB::transaction(function () use ($adviser, $request): array {
            $state = self::stateNow($request);

            if ($state === LegalAdviceRequest::ANSWERED) {
                $this->settle($adviser, $request, ['state' => LegalAdviceRequest::CLOSED, 'closed_at' => now()], null, self::CLOSED);
            }

            if ($state === LegalAdviceRequest::OPEN) {
                $this->settle($adviser, $request, ['state' => LegalAdviceRequest::WITHDRAWN, 'closed_at' => now()], Task::CANCELLED, self::WITHDRAWN);
            }

            return in_array($state, LegalAdviceRequest::LIVE, true) ? [] : ['request_is_settled'];
        });
    }

    /**
     * Put everything this adviser is waiting for here under the engagement that stands, unless it is about a
     * record that one does not open. Nobody waits for the others any longer: what was answered is finished
     * with, and what was not says why. Inside the caller's transaction.
     */
    public function settleWith(User $adviser, int $legalEntityId, ?UserLegalEntityAccess $now, ?User $by): void
    {
        LegalAdviceRequest::query()
            ->where('legal_entity_id', $legalEntityId)
            ->where('asked_by', $adviser->id)
            ->live()
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->each(function (LegalAdviceRequest $request) use ($now, $by): void {
                $area = $request->subject_kind === null ? null : AdviceSubject::AREA[$request->subject_kind];
                $isOpened = $now !== null && ($area === null || in_array($area, $now->areas ?? [], true));

                match (true) {
                    $isOpened && (int) $request->engagement_id === (int) $now->id => null,
                    $isOpened && self::asked($now, (string) $request->dedupe_key)->doesntExist() => $request->update(['engagement_id' => $now->id]),
                    $request->isOpen() => $this->settle($by, $request, [
                        'state' => LegalAdviceRequest::WITHDRAWN,
                        'closed_at' => now(),
                        'withdrawn_because' => $now === null || $isOpened ? LegalAdviceReview::ENGAGEMENT_ENDED : LegalAdviceReview::NOT_OPENED,
                    ], Task::CANCELLED, self::WITHDRAWN),
                    default => $this->settle($by, $request, ['state' => LegalAdviceRequest::CLOSED, 'closed_at' => now()], null, self::CLOSED),
                };
            });
    }

    /**
     * The people an adviser can ask: whoever engaged them and whoever has asked them for something,
     * as long as they can open the work.
     *
     * @return Collection<int, User>
     */
    public function contacts(UserLegalEntityAccess $engagement): Collection
    {
        $asked = LegalAdviceReview::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)
            ->where('engagement_id', $engagement->id)
            ->whereNotNull('asked_by')
            ->distinct()
            ->pluck('asked_by');

        return User::query()
            ->whereKey($asked->push($engagement->granted_by)->filter()->unique()->all())
            ->with(['role.permissions', 'permissionOverrides'])
            ->orderByRaw('id = ? desc', [(int) $engagement->granted_by])
            ->orderBy('name')
            ->get()
            ->filter(static fn (User $person): bool => WorkHolder::problems($person, (int) $engagement->legal_entity_id) === [])
            ->values();
    }

    /**
     * @param  array<string, mixed>  $columns
     * @param  array<string, mixed>  $worked  what it did to the closing that waited for it
     */
    private function settle(?User $by, LegalAdviceRequest $request, array $columns, ?string $taskState, string $act, array $worked = []): void
    {
        DB::transaction(function () use ($by, $request, $columns, $taskState, $act, $worked): void {
            $request->update($columns);
            $task = $taskState === null ? null : Task::query()->forSubject($request)->where('kind', Task::ADVISER_REQUEST)->whereIn('state', Task::LIVE)->first();

            if ($task !== null) {
                $before = $this->tasks->of($task);
                [$moved, $problems] = $this->board->move($task, (string) $taskState, $by);

                if ($moved !== null && $problems === []) {
                    $this->tasks->changed($moved, $before, $by);
                }
            }

            $this->audit->log($act, $request, $worked, self::said($request) + array_filter([
                'document_id' => $columns['answer_document_id'] ?? null,
                'because' => $columns['withdrawn_because'] ?? null,
            ]), $by);
        });
    }

    /** What has become of it by now, with nobody else changing that until this is done. The first to settle it counts. */
    private static function stateNow(LegalAdviceRequest $request): string
    {
        return (string) LegalAdviceRequest::query()
            ->where('legal_entity_id', $request->legal_entity_id)
            ->lockForUpdate()
            ->findOrFail($request->id)
            ->state;
    }

    /** @return Builder<LegalAdviceRequest> the same question where it was asked under this engagement and is not finished with */
    private static function asked(UserLegalEntityAccess $engagement, string $key): Builder
    {
        return LegalAdviceRequest::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)
            ->where('engagement_id', $engagement->id)
            ->where('dedupe_key', $key)
            ->live();
    }

    /**
     * The same question in other capitals or with another space is the same question. Asked for another
     * closing it is another one: a bank statement is asked for every month.
     */
    private static function keyOf(string $kind, string $title, ?AdviceSubject $about, ?ClosingPeriod $closing): string
    {
        return hash('sha256', implode('|', [
            $kind,
            $about === null ? '-' : $about->kind.':'.$about->record->getKey(),
            mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($title))),
            ...($closing === null ? [] : ['closing:'.$closing->id]),
        ]));
    }

    /** @return array<string, mixed> */
    private static function said(LegalAdviceRequest $request): array
    {
        return array_filter([
            'legal_entity_id' => (int) $request->legal_entity_id,
            'engagement_id' => (int) $request->engagement_id,
            'kind' => (string) $request->kind,
            'subject_kind' => $request->subject_kind,
            'subject_id' => $request->subject_id,
            'closing_period_id' => $request->closing_period_id === null ? null : (int) $request->closing_period_id,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
