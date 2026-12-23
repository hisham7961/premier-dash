<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Worded;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use Illuminate\Database\Eloquent\Builder;

/**
 * What was made of each registration limit: the duty on record that stands on it, with the last day to
 * register or why there is none.
 *
 * Read and never worked out here, so that the page about limits and the notice cannot name another day
 * than the duty and the calendar do.
 */
final class LimitDuties
{
    /**
     * @param  list<int>  $rules
     * @return array<int, LegalObligation> by the rule that states the limit, for those that were asked about at all
     */
    public static function of(LegalEntity $entity, array $rules, string $today): array
    {
        $found = [];

        foreach (LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('legal_rule_id', $rules)
            ->where(static fn (Builder $when): Builder => $when->whereNull('period_start')->orWhere(
                static fn (Builder $now): Builder => $now->whereDate('period_start', '<=', $today)->whereDate('period_end', '>=', $today),
            ))
            ->orderBy('id')->get() as $duty) {
            $found[(int) $duty->legal_rule_id] = $duty;
        }

        return $found;
    }

    /** @return array{id: int, link: string, applicability: string, due_on: string|null, no_date: array{code: string, en: string, ar: string}|null, is_done: bool} */
    public static function told(LegalObligation $duty): array
    {
        $why = $duty->applicability_reason['deadline'] ?? null;
        $code = is_string($why) ? explode(':', $why, 2)[0] : null;

        return [
            'id' => (int) $duty->id,
            'link' => (string) RecordPage::of(RecordPage::PAGES[LegalObligation::class].$duty->id, (int) $duty->legal_entity_id),
            'applicability' => (string) $duty->applicability,
            'due_on' => $duty->due_on?->toDateString(),
            // Where somebody is registered, or the limit is not passed, no day is missing.
            'no_date' => $duty->due_on !== null || $code === null || ! isset(MissingFacts::NO_DATE[$code]) ? null : Worded::of('no_date', $code),
            'is_done' => $duty->wasFiled(),
        ];
    }
}
