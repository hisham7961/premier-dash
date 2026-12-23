<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Risk\FinePayments;
use App\Models\LegalRisk;
use App\Models\LegalRiskFine;
use Illuminate\Database\Eloquent\Builder;

/**
 * The day the law gives for putting an open risk right, and the day its fine is to be paid by.
 *
 * A fine on a tax is paid on the register of that tax, which knows whether it was, so it has no day
 * here. One on the risk itself has its day for as long as something of it is not paid, whether or not
 * the risk is closed.
 */
final class RiskDates implements DatedRecords
{
    public function kind(): string
    {
        return 'risk';
    }

    public function between(CalendarSpan $span): iterable
    {
        yield from $this->toPutRight($span);
        yield from $this->toPay($span);
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }

    /** @return iterable<CalendarEntry> */
    private function toPutRight(CalendarSpan $span): iterable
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

    /** @return iterable<CalendarEntry> */
    private function toPay(CalendarSpan $span): iterable
    {
        $fines = $span->on($span->ofTheEntity(LegalRiskFine::query())->standing()->where('on_tax_register', false), 'due_on')
            ->with('risk')->orderBy('due_on')->orderBy('id')->get();

        foreach ($fines as $fine) {
            // What is left in a currency nobody can convert is not known to be nothing.
            $paid = FinePayments::left($fine)->money()?->isPositive() === false;

            if ($fine->risk === null || ($paid && ! $span->withSettled)) {
                continue;
            }

            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $fine->legal_risk_id,
                moment: 'pay_by',
                on: $fine->due_on->toDateString(),
                standing: DateStanding::RECORDED,
                because: 'typed_by_a_person',
                title: ['en' => $fine->risk->title, 'ar' => $fine->risk->title_ar],
                legalEntityId: (int) $fine->legal_entity_id,
                jurisdictionId: $fine->risk->jurisdiction_id === null ? null : (int) $fine->risk->jurisdiction_id,
                link: RecordPage::about($fine),
                holderId: $fine->risk->responsible_user_id === null ? null : (int) $fine->risk->responsible_user_id,
                settled: $paid,
                namesSomebody: true,
            );
        }
    }
}
