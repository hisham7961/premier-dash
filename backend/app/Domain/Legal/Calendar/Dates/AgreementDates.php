<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Models\IntercompanyArrangement;

/**
 * The last day of what two related parties agreed, a loan, a shared cost, a fee or a royalty, and the
 * day a dividend between them is payable.
 *
 * One with no last day may have been agreed without one, so nobody is asked for it. What was paid
 * under a dividend of this kind is on no record, so its day is told ahead and never called missed.
 */
final class AgreementDates implements DatedRecords
{
    private const DAYS = ['effective_to' => 'ends', 'payable_on' => 'payable'];

    public function kind(): string
    {
        return 'agreement';
    }

    public function between(CalendarSpan $span): iterable
    {
        foreach (self::DAYS as $column => $moment) {
            $rows = $span->on($span->ofTheEntity(IntercompanyArrangement::query()->with('party:id,counterparty_legal_entity_id')), $column);

            foreach ($rows->orderBy($column)->orderBy('id')->get() as $agreed) {
                yield new CalendarEntry(
                    kind: $this->kind(),
                    id: (int) $agreed->id,
                    moment: $moment,
                    on: $agreed->{$column}->toDateString(),
                    standing: DateStanding::RECORDED,
                    because: 'typed_by_a_person',
                    title: ['en' => $agreed->title, 'ar' => $agreed->title],
                    legalEntityId: (int) $agreed->legal_entity_id,
                    link: RecordPage::about($agreed),
                    // Whoever typed the name of an agreement often named the other side in it.
                    namesSomebody: true,
                    withEntity: $agreed->party?->counterparty_legal_entity_id === null ? null : (int) $agreed->party->counterparty_legal_entity_id,
                );
            }
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }
}
