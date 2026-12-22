<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Models\LegalCase;
use Illuminate\Database\Eloquent\Builder;

/** The hearings, decisions and last days to act of the matters that are still open. */
final class CaseDates implements DatedRecords
{
    private const MOMENTS = ['action_deadline' => 'act_by', 'hearing_on' => 'hearing', 'decision_on' => 'decision'];

    public function kind(): string
    {
        return 'case';
    }

    public function between(CalendarSpan $span): iterable
    {
        foreach (self::MOMENTS as $column => $moment) {
            foreach ($span->on($this->open($span), $column)->orderBy($column)->orderBy('id')->get() as $case) {
                yield $this->entry($case, $moment, $case->{$column}->toDateString(), DateStanding::RECORDED, 'typed_by_a_person');
            }
        }
    }

    /** An open matter with no day to act by is one somebody has to ask about. */
    public function withoutADate(CalendarSpan $span): iterable
    {
        foreach ($this->open($span)->whereNull('action_deadline')->orderBy('id')->get() as $case) {
            if ($case->isClosed() || $case->hearing_on !== null) {
                continue;
            }

            yield $this->entry($case, 'act_by', null, DateStanding::NOT_WORKED_OUT, 'nobody_recorded_a_date');
        }
    }

    /** @return Builder<LegalCase> */
    private function open(CalendarSpan $span): Builder
    {
        return $span->ofTheEntity(LegalCase::query())
            ->authoritative()
            ->when(! $span->withSettled, fn (Builder $q): Builder => $q->stillOpen());
    }

    private function entry(LegalCase $case, string $moment, ?string $on, string $standing, string $because): CalendarEntry
    {
        return new CalendarEntry(
            kind: $this->kind(),
            id: (int) $case->id,
            moment: $moment,
            on: $on,
            standing: $standing,
            because: $because,
            title: ['en' => $case->title, 'ar' => $case->title_ar],
            legalEntityId: (int) $case->legal_entity_id,
            jurisdictionId: $case->jurisdiction_id === null ? null : (int) $case->jurisdiction_id,
            link: RecordPage::about($case),
            holderId: $case->responsible_user_id === null ? null : (int) $case->responsible_user_id,
            settled: $case->isClosed(),
            namesSomebody: true,
        );
    }
}
