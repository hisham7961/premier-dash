<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Models\ClosingPeriod;
use App\Models\LegalEntityCompany;
use App\Models\LegalFiling;
use App\Models\LegalObligation;

/**
 * The day the work of a close has to be finished by: when something filed from its figures is due.
 *
 * Read from the duties of the entity whose books they are, and never worked out here. A duty that
 * does not apply is left out; one nobody could decide about is not, because it may. Where no duty on
 * record has a due date there is no deadline to give, and none is given.
 */
final class ClosingDeadlines
{
    /**
     * The next one for each period, over duties whose own period touches it. A quarter's return waits
     * for all three of its months.
     *
     * @param  iterable<ClosingPeriod>  $periods
     * @return array<int, array{due_on: string, obligation_id: int, title: string, title_ar: string}> by period
     */
    public static function nextFor(iterable $periods): array
    {
        $periods = collect($periods);

        $entities = LegalEntityCompany::query()
            ->where('link_state', '=', LegalEntityCompany::VERIFIED)
            ->whereIn('company_id', $periods->pluck('company_id')->filter()->unique()->all())
            ->pluck('legal_entity_id', 'company_id');

        // Of the entity itself where they are its own books, and of the one the company belongs to where not.
        $whose = static fn (ClosingPeriod $period): int => (int) ($period->legal_entity_id ?? $entities->get($period->company_id));
        $asked = $periods->map($whose)->filter()->unique()->values()->all();

        if ($asked === []) {
            return [];
        }

        $duties = LegalObligation::query()
            ->whereIn('legal_entity_id', $asked)
            ->whereNotIn('applicability', ['no', 'exempt'])
            ->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES)
            ->whereNotNull('due_on')
            ->whereNotNull('period_start')
            ->whereNotNull('period_end')
            ->exceptToRegister()
            ->with('rule')
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        // Handed in for these books already, whatever anybody has said on the duty itself.
        $handedIn = LegalFiling::query()
            ->whereIn('legal_obligation_id', $duties->modelKeys())
            ->whereIn('status', [LegalFiling::SUBMITTED, LegalFiling::ACCEPTED])
            ->get(['legal_obligation_id', 'company_id', 'legal_entity_id'])
            ->mapWithKeys(static fn (LegalFiling $filing): array => [$filing->legal_obligation_id.':'.$filing->book()->key() => true]);

        $next = [];

        foreach ($periods as $period) {
            $duty = $duties->first(static fn (LegalObligation $duty): bool => (int) $duty->legal_entity_id === $whose($period)
                && $duty->period_start->toDateString() <= $period->period_end->toDateString()
                && $duty->period_end->toDateString() >= $period->period_start->toDateString()
                && ! $handedIn->has($duty->id.':'.$period->book()->key()));

            if ($duty !== null) {
                $next[(int) $period->id] = [
                    'due_on' => $duty->due_on->toDateString(),
                    'obligation_id' => (int) $duty->id,
                    'title' => $duty->called()['en'],
                    'title_ar' => $duty->called()['ar'],
                ];
            }
        }

        return $next;
    }
}
