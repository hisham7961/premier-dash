<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Models\LegalRisk;
use Illuminate\Database\Eloquent\Builder;

/** The day the law gives for putting an open risk right. */
final class RiskDates implements DatedRecords
{
    public function kind(): string
    {
        return 'risk';
    }

    public function between(CalendarSpan $span): iterable
    {
        $risks = $span->on(
            $span->ofTheEntity(LegalRisk::query())
                ->authoritative()
                ->when(! $span->withSettled, fn (Builder $q): Builder => $q->stillOpen()),
            'statutory_deadline',
        )->orderBy('statutory_deadline')->orderBy('id')->get();

        foreach ($risks as $risk) {
            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $risk->id,
                moment: 'act_by',
                on: $risk->statutory_deadline->toDateString(),
                standing: $risk->attested_at === null ? DateStanding::RECORDED : DateStanding::CONFIRMED,
                because: $risk->attested_at === null ? 'typed_by_a_person' : 'a_person_checked_it',
                title: ['en' => $risk->title, 'ar' => $risk->title_ar],
                legalEntityId: (int) $risk->legal_entity_id,
                jurisdictionId: $risk->jurisdiction_id === null ? null : (int) $risk->jurisdiction_id,
                link: RecordPage::about($risk),
                holderId: $risk->responsible_user_id === null ? null : (int) $risk->responsible_user_id,
                settled: $risk->isClosed(),
                namesSomebody: true,
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }
}
