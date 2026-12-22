<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Models\LegalChangeImpact;
use App\Models\LegalSourceChange;

/**
 * The day a change in an official text is said to take effect, before any rule follows it.
 *
 * Somebody read the day in the new text. No approved rule speaks for it yet, so it is never certain
 * here; once a rule does, the rule's own date is on the calendar.
 */
final class ChangeDates implements DatedRecords
{
    public function __construct(private readonly LegalEntityContext $entities) {}

    public function kind(): string
    {
        return 'change';
    }

    public function between(CalendarSpan $span): iterable
    {
        $concerned = LegalChangeImpact::query()
            ->whereIn('legal_entity_id', $span->entityId === null ? $this->entities->ids() : [$span->entityId])
            ->select('legal_source_change_id');

        $changes = $span->on(
            LegalSourceChange::query()->with('source')
                ->whereIn('id', $concerned)
                ->where('state', '!=', LegalSourceChange::REFUSED),
            'takes_effect_on',
        )->orderBy('takes_effect_on')->orderBy('id')->get();

        foreach ($changes as $change) {
            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $change->id,
                moment: 'takes_effect',
                on: $change->takes_effect_on->toDateString(),
                standing: DateStanding::UNCERTAIN,
                because: 'no_approved_rule_follows_it_yet',
                title: ['en' => $change->source?->name, 'ar' => $change->source?->name_ar ?? $change->source?->name],
                legalEntityId: $span->entityId,
                jurisdictionId: $change->source?->jurisdiction_id === null ? null : (int) $change->source->jurisdiction_id,
                link: RecordPage::about($change),
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }
}
