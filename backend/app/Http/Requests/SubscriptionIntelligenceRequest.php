<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Business\Subscriptions\RenewalSchedule;
use Illuminate\Validation\Rule;

/**
 * The period a recurring-revenue bridge is drawn over, and how many cohorts to follow.
 *
 * The range rules are the analytics ones, unchanged, so the dashboard's own window can be handed
 * straight to this endpoint. What the engine does with it differs from every other analytics
 * endpoint in one way worth stating here: the window is narrowed to what this platform observed
 * before anything is computed, and the response says it was narrowed. A bridge over a period
 * nobody looked at is not a bridge of nought — see `SubscriptionCoverage`.
 */
final class SubscriptionIntelligenceRequest extends AnalyticsRequest
{
    /** A month ahead: what an owner can still act inside, and the renewals detector's own window. */
    private const DEFAULT_RENEWAL_DAYS = 30;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // How many months of cohorts to follow. Twenty-four is the cap because a cohort table
            // is read as a grid and a hundred rows of it is not read at all.
            'months' => ['sometimes', 'integer', 'min:1', 'max:24'],
            // How far ahead the renewal window reaches. A year is the cap: beyond that a list of
            // renewals is a report of the contract book rather than something to prepare for.
            'days' => ['sometimes', 'integer', 'min:1', 'max:'.RenewalSchedule::MAX_DAYS],
            // How the growth series is bucketed. Validated here against the same grains the
            // analytics engine knows, so a reader cannot ask for a bucket nothing can produce.
            'grain' => ['sometimes', 'string', Rule::in(['day', 'week', 'month', 'quarter', 'year'])],
        ];
    }

    /**
     * How the observed growth series is bucketed.
     *
     * Monthly by default: a book of recurring revenue is read month by month, and a daily series
     * over a long period is a texture rather than a set of figures anyone reads.
     */
    public function seriesGrain(): string
    {
        return (string) $this->string('grain', 'month');
    }

    /** How far ahead the renewal window reaches, in days. */
    public function renewalDays(): int
    {
        return (int) $this->integer('days', self::DEFAULT_RENEWAL_DAYS);
    }

    public function cohortMonths(): int
    {
        return (int) $this->input('months', 6);
    }
}
