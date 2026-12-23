<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Calendar\DayOff;
use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Status\MissingFacts;
use App\Models\LegalObligation;
use Illuminate\Database\Eloquent\Builder;

/** What an entity owes, on the day the rule that dates it says. */
final class DutyDates implements DatedRecords
{
    public function __construct(private readonly WorkingDays $days = new WorkingDays) {}

    public function kind(): string
    {
        return 'duty';
    }

    public function between(CalendarSpan $span): iterable
    {
        $duties = $span->on($this->live($span), 'due_on')->with(['jurisdiction', 'dueByVersion'])
            ->orderBy('due_on')->orderBy('id')->get();
        $trust = RuleProvenance::of($duties->pluck('due_rule_version_id'));

        foreach ($duties as $duty) {
            $dated = $duty->due_rule_version_id === null ? null : (int) $duty->due_rule_version_id;

            // A date worked out from a rule for a duty nobody has established is the rule's date and
            // not yet this entity's.
            [$standing, $because] = match (true) {
                $duty->isUnknown() => [DateStanding::UNCERTAIN, 'nobody_knows_if_it_applies'],
                $duty->isUntold() => [DateStanding::UNCERTAIN, 'nothing_is_recorded_about_it'],
                default => DateStanding::underARule($dated === null ? null : ($trust[$dated] ?? null)),
            };

            $on = $duty->due_on->toDateString();
            $dayOff = $dated === null || $duty->jurisdiction === null
                ? null
                : DayOff::says($duty, $this->days->dayIn($duty->jurisdiction, $on));

            // Its rule moves it off a day off and nobody can say whether this is one.
            if ($dayOff === DayOff::MAY_MOVE && $standing !== DateStanding::UNCERTAIN) {
                [$standing, $because] = [DateStanding::UNCERTAIN, 'it_may_move_off_a_day_off'];
            }

            yield $this->entry($duty, $on, $standing, $because, $dated, $dayOff);
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        $duties = $this->live($span)->whereNull('due_on')->where('applicability', 'yes')->exceptUntold()->orderBy('id')->get();

        foreach ($duties as $duty) {
            $reason = is_array($duty->applicability_reason) ? ($duty->applicability_reason['deadline'] ?? null) : null;

            if (in_array($reason, MissingFacts::NOTHING_IS_MISSING, true)) {
                continue;
            }

            $code = is_string($reason) ? explode(':', $reason, 2)[0] : 'nobody_recorded_a_date';

            yield $this->entry($duty, null, DateStanding::NOT_WORKED_OUT, $code, null);
        }
    }

    /** @return Builder<LegalObligation> */
    private function live(CalendarSpan $span): Builder
    {
        return $span->ofTheEntity(LegalObligation::query()->with('rule'))
            ->where('applicability', '!=', 'no')
            ->when(! $span->withSettled, fn (Builder $q): Builder => $q
                ->whereNotIn('compliance_status', [LegalObligation::COMPLIANT, LegalObligation::NOT_APPLICABLE])
                ->where('lifecycle_state', '!=', LegalObligation::CLOSED));
    }

    private function entry(LegalObligation $duty, ?string $on, string $standing, string $because, ?int $dated, ?string $dayOff = null): CalendarEntry
    {
        return new CalendarEntry(
            kind: $this->kind(),
            id: (int) $duty->id,
            moment: 'falls_due',
            on: $on,
            standing: $standing,
            because: $because,
            title: $duty->called(),
            legalEntityId: (int) $duty->legal_entity_id,
            jurisdictionId: $duty->jurisdiction_id === null ? null : (int) $duty->jurisdiction_id,
            zone: $duty->due_timezone,
            link: RecordPage::about($duty),
            holderId: $duty->owner_id === null ? null : (int) $duty->owner_id,
            ruleVersionId: $dated,
            settled: $duty->compliance_status === LegalObligation::COMPLIANT || $duty->lifecycle_state === LegalObligation::CLOSED,
            handedIn: $duty->wasFiled(),
            movedFrom: $duty->due_moved_from?->toDateString(),
            dayOff: $dayOff,
            untold: $duty->isUntold(),
        );
    }
}
