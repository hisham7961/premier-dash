<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;

/** Tells one person that a result waits for them to look at it. It names the work and nothing of what is in it. */
final readonly class ReviewNotices
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function waits(WorkforceReview $review, WorkforceOrder $order, WorkforceOffice $office, ?User $by): void
    {
        $person = OfficesInReach::person($review->reviewer_user_id, (int) $office->id);

        // Whoever the order names as its reviewer is told by the board when it comes to them.
        if ($person === null || (int) $person->id === (int) $by?->id || ($review->kind === WorkforceReview::DUE && $order->reviewer_user_id === (int) $person->id)) {
            return;
        }

        $companies = $office->companyIds();
        $title = (string) $order->task()->withoutGlobalScopes()->value('title');

        $this->dispatcher->dispatch(new Candidate(
            type: NotificationTypes::WORKFORCE_WAITS, companyId: null, dedupeKey: 'workforce_review:'.$review->id, severity: 'info',
            title: (string) __('workforce_quality.notices.'.$review->kind, locale: 'en'), titleAr: (string) __('workforce_quality.notices.'.$review->kind, locale: 'ar'), body: $title, bodyAr: $title,
            data: ['review_id' => (int) $review->id, 'order_id' => (int) $order->id, 'office_id' => (int) $office->id], deepLink: '/workforce/quality/reviews/'.$review->id.'?office='.$office->id,
            onlyForUserId: (int) $person->id, ageExempt: true, announceOnFirstRun: true, legalEntityId: $companies[0],
            alsoRequires: $review->needs, needsCompanies: array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies)))),
        ), new DetectionWindow(null, now()->toImmutable()));
    }
}
