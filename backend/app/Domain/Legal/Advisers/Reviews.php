<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Engagement;
use App\Domain\Access\Vouching;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\AdviserAssignment;
use App\Models\AdvisorStanding;
use App\Models\Approval;
use App\Models\LegalAdviceReview;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Asking an adviser for a verdict on one record, and taking it down.
 *
 * A verdict is bound to the version the adviser had in front of them. It changes nothing about that
 * record: it closes no duty, puts no rule in force and files no return. What it closes is the task
 * it was asked for with.
 *
 * Accepting a rule's text or a report is a signature, and is an approval of its own that only the
 * adviser who was asked can give. It rests on a professional standing that is current that day, and on
 * the word of a colleague, who is not whoever asks, that the account is the adviser's own.
 */
final class Reviews
{
    public const ASKED = 'advisor.review_asked';

    public const ANSWERED = 'advisor.reviewed';

    public const WITHDRAWN = 'advisor.review_withdrawn';

    public function __construct(
        private readonly ApprovalGate $gate,
        private readonly TaskBoard $board,
        private readonly TaskTrail $tasks,
        private readonly Standings $standings,
        private readonly WhatMayBeAsked $asked,
        private readonly Vouching $vouching,
        private readonly Assignments $assignments,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{question?: ?string, wanted_by?: ?string}  $given
     * @return array{0: LegalAdviceReview|null, 1: list<string>}
     */
    public function ask(User $by, UserLegalEntityAccess $engagement, AdviceSubject $subject, array $given): array
    {
        $problems = $this->problemsAsking($by, $engagement, $subject, $given['wanted_by'] ?? null);

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var User $adviser */
        $adviser = $engagement->user;

        return [DB::transaction(function () use ($by, $engagement, $adviser, $subject, $given): LegalAdviceReview {
            $review = LegalAdviceReview::query()->create([
                'legal_entity_id' => $engagement->legal_entity_id,
                'engagement_id' => $engagement->id,
                'reviewer_id' => $adviser->id,
                'asked_by' => $by->id,
                'asked_at' => now(),
                'subject_kind' => $subject->kind,
                'subject_id' => $subject->record->getKey(),
                'subject_facts' => $subject->facts,
                'asked_digest' => $subject->digest,
                'question' => filled($given['question'] ?? null) ? trim((string) $given['question']) : null,
                'wanted_by' => $given['wanted_by'] ?? null,
                'state' => LegalAdviceReview::OPEN,
            ]);

            // Whoever is asked about a record has to be able to read it, and a report is a file.
            $this->opens($by, $engagement, $review);

            // A task has one title, so it is written for whoever has to do it.
            $language = $adviser->locale === 'en' ? 'en' : 'ar';
            [$task, $refused] = $this->board->openFor($review, Task::ADVISER_REVIEW, [
                'title' => (string) __('legal_advisers.task.review.'.$subject->kind, ['name' => $language === 'en' ? $subject->title : $subject->titleAr], $language),
                'detail' => $review->question,
                'target_on' => $review->wanted_by,
            ], $by, $adviser);
            // Whether they can be given it was asked above, so a refusal here is a fault and takes
            // the question with it.
            $this->tasks->opened($task ?? throw new LogicException(implode(' ', $refused)), $by);

            // Whoever asks is the one who requests, and the adviser the one who decides, so the two
            // are never the same person.
            if (AdviceSubject::isSigned($subject->kind)) {
                [$request] = $this->gate->request(
                    AdviceSubject::SIGNED[$subject->kind],
                    $by,
                    self::payload($review, $subject->digest),
                    legalEntityId: (int) $review->legal_entity_id,
                    subjectType: LegalAdviceReview::class,
                    subjectId: (int) $review->id,
                    subjectVersion: $subject->digest,
                    recipient: mb_substr((string) $adviser->name, 0, 190),
                );
                $review->update(['approval_id' => $request?->id]);
            }

            $this->audit->log(self::ASKED, $review, [], self::said($review) + ['adviser_id' => (int) $adviser->id], $by);

            return $review;
        }), []];
    }

    /**
     * Take down what the adviser said, on the version they say they read.
     *
     * @param  string  $seen  the digest of the record as it was shown to them
     * @return array{0: LegalAdviceReview|null, 1: list<string>}
     */
    public function answer(User $adviser, LegalAdviceReview $review, string $verdict, ?string $remarks, string $seen): array
    {
        return DB::transaction(function () use ($adviser, $review, $verdict, $remarks, $seen): array {
            $held = self::held($review);
            $remarks = filled($remarks) ? trim((string) $remarks) : null;
            $seen = strtolower($seen);
            $subject = AdviceSubject::of($held);

            $problems = $this->problemsAnswering($held, $subject, $verdict, $remarks, $seen);
            $standing = null;

            if ($problems === [] && $held->approval_id !== null) {
                [$standing, $problems] = $this->decide($adviser, $held, $subject, $verdict, $seen);
            }

            if ($problems !== []) {
                return [null, $problems];
            }

            $held->update([
                'state' => LegalAdviceReview::ANSWERED,
                'verdict' => $verdict,
                'remarks' => $remarks,
                'answered_facts' => $subject?->facts,
                'answered_digest' => $subject?->digest,
                'answered_at' => now(),
                'standing_id' => $standing?->id,
                'signed_as' => $standing === null ? null : Standings::inWords($standing),
                'vouching_id' => $standing === null ? null : $this->vouching->reliedOn($adviser, $held->asked_by)?->id,
            ]);
            $this->settleTask($held, Task::DONE, $adviser);
            $this->audit->log(self::ANSWERED, $held, [], self::said($held) + [
                'verdict' => $verdict,
                'standing_id' => $standing?->id,
                'the_record_had_moved' => $held->answered_digest !== $held->asked_digest,
            ], $adviser);

            return [$held, []];
        });
    }

    /**
     * Ask no longer.
     *
     * @param  ?User  $by  nobody where the engagement ran out by itself
     * @param  ?string  $because  why, where it was the engagement and not a person that ended the question
     * @return list<string>
     */
    public function withdraw(?User $by, LegalAdviceReview $review, ?string $because = null): array
    {
        return DB::transaction(function () use ($by, $review, $because): array {
            // The adviser may be answering it at this moment, and the first of the two counts.
            if (! self::held($review)->isOpen()) {
                return ['review_is_settled'];
            }

            $review->update([
                'state' => LegalAdviceReview::WITHDRAWN,
                'withdrawn_at' => now(),
                'withdrawn_by' => $by?->id,
                'withdrawn_because' => $because,
            ]);
            $this->settleTask($review, Task::CANCELLED, $by);
            $this->assignments->endWithTheQuestion($by, $review->loadMissing('engagement')->engagement, (string) $review->subject_kind, (int) $review->subject_id);

            if ($review->approval_id !== null) {
                $this->gate->supersede((int) $review->approval_id, $by);
            }

            $this->audit->log(self::WITHDRAWN, $review, [], self::said($review) + array_filter(['because' => $because]), $by);

            return [];
        });
    }

    /**
     * Put every question this adviser has open here where it belongs now: under the engagement that stands,
     * where that one opens the record. The others are asked no longer, and say why. Inside the caller's
     * transaction.
     */
    public function settleWith(User $adviser, int $legalEntityId, ?UserLegalEntityAccess $now, ?User $by): void
    {
        LegalAdviceReview::query()
            ->where('legal_entity_id', $legalEntityId)
            ->where('reviewer_id', $adviser->id)
            ->where('state', LegalAdviceReview::OPEN)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->each(function (LegalAdviceReview $review) use ($now, $by): void {
                $subject = AdviceSubject::of($review);
                $isShut = $now !== null && $subject !== null && $this->asked->under($now, $subject) !== [];
                $isHere = $now !== null && (int) $review->engagement_id === (int) $now->id;

                match (true) {
                    $isHere && ! $isShut => null,
                    $isShut => $this->withdraw($by, $review, LegalAdviceReview::NOT_OPENED),
                    $now === null || $subject === null || self::isAsked($now, $subject) => $this->withdraw($by, $review, LegalAdviceReview::ENGAGEMENT_ENDED),
                    default => $this->movesTo($now, $review, $by),
                };
            });
    }

    /** A question that goes on under the next engagement goes on with its record. */
    private function movesTo(UserLegalEntityAccess $now, LegalAdviceReview $review, ?User $by): void
    {
        $review->update(['engagement_id' => $now->id]);
        $this->opens($by, $now, $review);
    }

    private function opens(?User $by, UserLegalEntityAccess $engagement, LegalAdviceReview $review): void
    {
        $this->assignments->give($by, $engagement->loadMissing('user'), (string) $review->subject_kind, (int) $review->subject_id, [
            'origin' => AdviserAssignment::ASKED_ABOUT, 'copy' => $review->subject_kind === AdviceSubject::REPORT, 'purpose' => $review->question,
        ]);
    }

    /**
     * What the adviser's signature is bound to: this question, this person and this version.
     *
     * @return array<string, mixed>
     */
    public static function payload(LegalAdviceReview $review, string $digest): array
    {
        return [
            'review_id' => (int) $review->id,
            'subject' => (string) $review->subject_kind,
            'subject_id' => (int) $review->subject_id,
            'version_sha256' => $digest,
            'adviser_id' => (int) $review->reviewer_id,
        ];
    }

    /**
     * The adviser's own decision on the approval that was asked of them. Anything but accepting is a
     * signature not given.
     *
     * @return array{0: AdvisorStanding|null, 1: list<string>}
     */
    private function decide(User $adviser, LegalAdviceReview $review, ?AdviceSubject $subject, string $verdict, string $seen): array
    {
        $signs = $verdict === LegalAdviceReview::ACCEPTED;
        $standing = $signs ? $this->standings->reliedOn($adviser, (string) $review->engagement?->discipline, $subject) : null;

        if ($signs && $standing === null) {
            return [null, ['no_current_standing']];
        }

        // The digest is made again from what they say they saw, so a version that moved after the
        // question was put cannot be signed by answering the old one.
        $digest = ApprovalDigest::of(self::payload($review, $seen));

        if (! $signs) {
            // Asked about one version and answered on another: the request is closed all the same.
            [$closed] = $this->gate->reject((int) $review->approval_id, $adviser, $digest);

            if ($closed === null) {
                $this->gate->supersede((int) $review->approval_id, $adviser);
            }

            return [null, []];
        }

        [$decided, $refused] = $this->gate->approve(
            (int) $review->approval_id,
            $adviser,
            $digest,
            qualification: $standing === null ? null : Standings::inWords($standing),
        );

        return $decided === null
            ? [null, array_map(static fn (string $why): string => match ($why) {
                'digest_mismatch', 'state_moved' => 'moved_since_asked',
                'not_pending' => 'sign_off_not_waiting',
                default => $why,
            }, $refused)]
            : [$standing, []];
    }

    /** @return list<string> */
    private function problemsAsking(User $by, UserLegalEntityAccess $engagement, AdviceSubject $subject, ?string $wantedBy): array
    {
        if (Engagement::stateOf($engagement) !== Engagement::STANDING || $engagement->user === null) {
            return ['engagement_not_standing'];
        }

        return [
            ...WorkHolder::problems($engagement->user, (int) $engagement->legal_entity_id, kind: Task::ADVISER_REVIEW),
            ...$this->asked->under($engagement, $subject),
            ...AdviceSubject::isSigned($subject->kind) ? array_filter([$this->vouching->whyNotSign($engagement->user, (int) $by->id)]) : [],
            ...array_keys(array_filter([
                'not_your_report' => ! $subject->mayBeAskedAboutBy($by),
                'wanted_by_has_passed' => $wantedBy !== null && $wantedBy < EngagementTerms::today(),
                'wanted_after_the_end' => $wantedBy !== null && $engagement->expires_at !== null
                    && $wantedBy > $engagement->expires_at->setTimezone(EngagementTerms::zone())->toDateString(),
                'already_asked_this' => self::isAsked($engagement, $subject),
            ])),
        ];
    }

    private static function isAsked(UserLegalEntityAccess $engagement, AdviceSubject $subject): bool
    {
        return LegalAdviceReview::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)
            ->where('engagement_id', $engagement->id)
            ->where('subject_kind', $subject->kind)
            ->where('subject_id', $subject->record->getKey())
            ->where('state', LegalAdviceReview::OPEN)
            ->exists();
    }

    /** The question as it is at this moment, and nobody else's until this is done with it. */
    private static function held(LegalAdviceReview $review): LegalAdviceReview
    {
        return LegalAdviceReview::query()
            ->where('legal_entity_id', $review->legal_entity_id)
            ->lockForUpdate()
            ->findOrFail($review->id);
    }

    /** @return list<string> */
    private function problemsAnswering(LegalAdviceReview $review, ?AdviceSubject $subject, string $verdict, ?string $remarks, string $seen): array
    {
        if (! $review->isOpen()) {
            return ['review_is_settled'];
        }

        $ended = $this->asked->now($review, $subject);

        if ($ended !== []) {
            return $ended;
        }

        return array_keys(array_filter([
            'verdict_unknown' => ! in_array($verdict, LegalAdviceReview::VERDICTS, true),
            'query_says_nothing' => $verdict === LegalAdviceReview::QUERIED && $remarks === null,
            'record_gone' => $subject === null,
            // They read one version and this is another: they read it again, and say what they find.
            'record_moved' => $subject !== null && ! hash_equals($subject->digest, $seen),
        ]));
    }

    private function settleTask(LegalAdviceReview $review, string $state, ?User $by): void
    {
        $task = Task::query()->forSubject($review)->where('kind', Task::ADVISER_REVIEW)->whereIn('state', Task::LIVE)->first();

        if ($task === null) {
            return;
        }

        $before = $this->tasks->of($task);
        [$moved, $problems] = $this->board->move($task, $state, $by);

        if ($moved !== null && $problems === []) {
            $this->tasks->changed($moved, $before, $by);
        }
    }

    /** @return array<string, mixed> what the trail keeps: which record and which version, and never the words */
    private static function said(LegalAdviceReview $review): array
    {
        return [
            'legal_entity_id' => (int) $review->legal_entity_id,
            'engagement_id' => (int) $review->engagement_id,
            'subject_kind' => (string) $review->subject_kind,
            'subject_id' => (int) $review->subject_id,
            'version_sha256' => (string) ($review->answered_digest ?? $review->asked_digest),
        ];
    }
}
