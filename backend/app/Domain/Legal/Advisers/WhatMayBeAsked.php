<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\EngagementInForce;
use App\Domain\Access\OutsideAdvisers;
use App\Models\LegalAdviceReview;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;

/**
 * What can be put to an adviser under one engagement, and for how long.
 *
 * A question lives as long as the engagement it was put under. Where another takes its place the question
 * goes on under that one, if that one opens the record, and is taken back otherwise. So the same thing is
 * asked when a question is put, when it is handed on and when it is answered or signed, and it is asked here.
 */
final readonly class WhatMayBeAsked
{
    public function __construct(private EngagementInForce $engagements, private OpensReports $reports, private Assignments $assignments) {}

    /** @return list<string> why this record cannot be put to an adviser on these terms, or nothing */
    public function under(UserLegalEntityAccess $engagement, AdviceSubject $subject): array
    {
        $problems = self::shut($engagement, $subject->kind);

        return $problems === [] && $subject->record instanceof ReportExport && ! $this->reports->opens($subject->record, $engagement)
            ? ['report_needs_more']
            : $problems;
    }

    /**
     * Why whoever was asked can no longer answer, or nothing.
     *
     * @param  AdviceSubject|null  $subject  the record as it is now, where it is still there
     * @return list<string>
     */
    public function now(LegalAdviceReview $review, ?AdviceSubject $subject): array
    {
        $standing = $this->standing($review->reviewer, (int) $review->legal_entity_id);

        return match (true) {
            $standing === null || (int) $standing->id !== (int) $review->engagement_id => ['asked_under_an_ended_engagement'],
            ! $this->assignments->stands($standing, (string) $review->subject_kind, (int) $review->subject_id) => ['record_no_longer_opened'],
            $subject !== null && $this->under($standing, $subject) !== [] => ['record_no_longer_opened'],
            default => [],
        };
    }

    /**
     * Whether an engagement opened the record to them when they answered.
     *
     * No answer is taken down without that today. It was not always asked, and one from before says so.
     */
    public function wasOpenWhenAnswered(LegalAdviceReview $review): bool
    {
        $opened = static fn (UserLegalEntityAccess $one): bool => self::shut($one, (string) $review->subject_kind) === []
            && ($one->starts_at ?? $one->created_at)?->greaterThan($review->answered_at) !== true
            && $one->revoked_at?->lessThan($review->answered_at) !== true
            && $one->expires_at?->lessThan($review->answered_at) !== true;

        return $opened($review->engagement)
            || OutsideAdvisers::engagementsFor((int) $review->legal_entity_id, (int) $review->reviewer_id)->get()->contains($opened);
    }

    /** The engagement an adviser has for this entity today. */
    public function standing(?User $adviser, int $legalEntityId): ?UserLegalEntityAccess
    {
        return $adviser === null ? null : $this->engagements->standing($adviser)->firstWhere('legal_entity_id', $legalEntityId);
    }

    /** @return list<string> what keeps back every record of this kind, whichever it is */
    private static function shut(UserLegalEntityAccess $engagement, string $kind): array
    {
        $area = AdviceSubject::AREA[$kind];

        return array_keys(array_filter([
            'area_not_opened:'.$area => ! in_array($area, $engagement->areas ?? [], true),
            'needs_copies' => $kind === AdviceSubject::REPORT && ! $engagement->may_take_copies,
        ]));
    }
}
