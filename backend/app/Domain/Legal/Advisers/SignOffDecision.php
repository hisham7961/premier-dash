<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\Vouching;
use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\LegalAdviceReview;
use App\Models\User;

/**
 * Who may put an adviser's name under a rule's text or a report: that adviser, and nobody for them.
 *
 * Holding the permission to approve rules is not enough here. An approval of this kind says that a
 * professional stands behind a version, and somebody else saying it would be a false statement
 * about that professional. So it is asked as well whether a colleague vouches for the account it comes
 * from.
 */
final class SignOffDecision implements DecisionRule
{
    public function __construct(
        private readonly WhatMayBeAsked $asked,
        private readonly Vouching $vouching,
    ) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return (int) (((array) $request->payload)['adviser_id'] ?? 0) === (int) $by->id;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        if (! $this->entrusts($request, $by)) {
            return ['only_the_one_asked'];
        }

        $review = LegalAdviceReview::query()->find($request->subject_id);

        if ($review === null || ! $review->isOpen()) {
            return ['unknown:subject'];
        }

        if ($decision !== Approval::APPROVED) {
            return [];
        }

        if ($this->vouching->whyNotSign($by, $review->asked_by) !== null) {
            return ['your_account_is_not_vouched_for'];
        }

        $now = AdviceSubject::of($review);

        return $now === null || $now->digest !== $request->subject_version ? ['state_moved'] : $this->asked->now($review, $now);
    }

    /** What follows from it is written with the verdict, in the same transaction, by {@see Reviews}. */
    public function decided(Approval $decided, User $by): void {}
}
