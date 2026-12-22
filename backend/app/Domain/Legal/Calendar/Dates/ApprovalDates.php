<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use Illuminate\Database\Eloquent\Builder;

/** The day an approval that was given and never acted on stops being good for anything. */
final class ApprovalDates implements DatedRecords
{
    public function kind(): string
    {
        return 'approval';
    }

    public function between(CalendarSpan $span): iterable
    {
        // Its history says whether it was acted on. A standing one is never marked as spent on its row.
        $unused = $span->on(
            $span->ofTheEntity(Approval::query())
                ->where('status', Approval::APPROVED)
                ->whereDoesntHave('events', static fn (Builder $q): Builder => $q->where('action', ApprovalEvent::CONSUMED)),
            'expires_at',
        )->orderBy('expires_at')->orderBy('id')->get();

        foreach ($unused as $request) {
            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $request->id,
                moment: 'lapses',
                on: $request->expires_at->toDateString(),
                standing: DateStanding::OURS,
                because: 'an_approval_is_good_for_a_time',
                title: self::called((string) $request->operation),
                legalEntityId: $request->legal_entity_id === null ? null : (int) $request->legal_entity_id,
                companyId: $request->company_id === null ? null : (int) $request->company_id,
                jurisdictionId: $request->jurisdiction_id === null ? null : (int) $request->jurisdiction_id,
                link: '/legal/approvals?request='.$request->id,
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }

    /** @return array{en: string, ar: string} */
    public static function called(string $operation): array
    {
        $in = static function (string $locale) use ($operation): string {
            $labels = __('legal.approval_operation', [], $locale);

            return is_array($labels) && is_string($labels[$operation] ?? null) ? $labels[$operation] : $operation;
        };

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }
}
