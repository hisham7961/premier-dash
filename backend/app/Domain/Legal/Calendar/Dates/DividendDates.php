<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Governance\ActField;
use App\Domain\Legal\Governance\Dividend;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\RecordPage;
use App\Models\LegalGovernanceAct;

/**
 * The day a dividend the owners decided on is to be paid.
 *
 * It is settled once all of it is on record as paid, and until then it stays open: that nobody wrote a
 * payment down does not say that nothing was paid. One whose day was over before the decision itself
 * was put on record is history somebody typed in, and is neither done nor missed.
 */
final class DividendDates implements DatedRecords
{
    public function kind(): string
    {
        return 'dividend';
    }

    public function between(CalendarSpan $span): iterable
    {
        foreach ($this->declared($span) as [$act, $on, $isPaid, $isHistory]) {
            if ($span->holds($on)) {
                [$standing, $because] = $isHistory && ! $isPaid
                    ? [DateStanding::UNCERTAIN, 'nothing_says_whether_it_was_paid']
                    : [DateStanding::RECORDED, 'typed_by_a_person'];

                yield $this->entry($act, $on, $standing, $because, $isPaid, $isHistory);
            }
        }
    }

    /** Declared, still to be paid, and nobody said by when. */
    public function withoutADate(CalendarSpan $span): iterable
    {
        foreach ($this->declared($span) as [$act, $on, $isPaid]) {
            if ($on === null && ! $isPaid) {
                yield $this->entry($act, null, DateStanding::NOT_WORKED_OUT, 'nobody_recorded_a_date');
            }
        }
    }

    /** @return iterable<array{0: LegalGovernanceAct, 1: ?string, 2: bool, 3: bool}> each with its day, whether it is paid and whether that day was over when it was recorded */
    private function declared(CalendarSpan $span): iterable
    {
        $acts = $span->ofTheEntity(LegalGovernanceAct::query())->standing()->ofKind(GovernanceActKind::DIVIDEND_DECLARATION)
            ->get()->sortBy(static fn (LegalGovernanceAct $act): array => [self::dayOf($act) ?? '', (int) $act->id]);
        $known = Dividend::paidOf($acts->toBase());

        foreach ($acts as $act) {
            $on = self::dayOf($act);
            $told = $known[(int) $act->id] ?? null;
            $isPaid = $told !== null && $told['left']->money()?->isZero() === true;
            $since = $told['since'] ?? $act->recorded_at;

            if (! $isPaid || $span->withSettled) {
                yield [$act, $on, $isPaid, $on !== null && $since !== null && BusinessTime::dayOf($since) > $on];
            }
        }
    }

    private function entry(LegalGovernanceAct $act, ?string $on, string $standing, string $because, bool $isPaid = false, bool $isHistory = false): CalendarEntry
    {
        return new CalendarEntry(
            kind: $this->kind(),
            id: (int) $act->id,
            moment: 'pay_by',
            on: $on,
            standing: $standing,
            because: $because,
            title: ['en' => $act->title, 'ar' => $act->title_ar ?? $act->title],
            legalEntityId: (int) $act->legal_entity_id,
            link: RecordPage::about($act),
            settled: $isPaid,
            namesSomebody: $act->isSensitive(),
            untold: $isHistory && ! $isPaid,
        );
    }

    private static function dayOf(LegalGovernanceAct $act): ?string
    {
        return ActField::dateIn((array) $act->particulars, 'payment_date');
    }
}
