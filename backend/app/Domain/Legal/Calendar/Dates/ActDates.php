<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Models\LegalGovernanceAct;
use Illuminate\Database\Eloquent\Builder;

/** The days a corporate act starts and stops having effect: an appointment, a mandate, a guarantee. */
final class ActDates implements DatedRecords
{
    public function kind(): string
    {
        return 'act';
    }

    public function between(CalendarSpan $span): iterable
    {
        foreach (['operative_from' => 'begins', 'operative_to' => 'ends'] as $column => $moment) {
            foreach ($span->on($this->standing($span), $column)->orderBy($column)->orderBy('id')->get() as $act) {
                yield new CalendarEntry(
                    kind: $this->kind(),
                    id: (int) $act->id,
                    moment: $moment,
                    on: $act->{$column}->toDateString(),
                    standing: DateStanding::RECORDED,
                    because: 'typed_by_a_person',
                    title: ['en' => $act->title, 'ar' => $act->title_ar ?? $act->title],
                    legalEntityId: (int) $act->legal_entity_id,
                    link: RecordPage::about($act),
                    namesSomebody: $act->isSensitive(),
                );
            }
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }

    /** @return Builder<LegalGovernanceAct> */
    private function standing(CalendarSpan $span): Builder
    {
        return $span->ofTheEntity(LegalGovernanceAct::query())->standing();
    }
}
