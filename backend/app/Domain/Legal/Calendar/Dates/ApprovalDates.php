<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Models\Approval;

/** The day a request for a decision lapses if nobody answers it. */
final class ApprovalDates implements DatedRecords
{
    public function kind(): string
    {
        return 'approval';
    }

    public function between(CalendarSpan $span): iterable
    {
        $waiting = $span->on(
            $span->ofTheEntity(Approval::query())->where('status', Approval::PENDING),
            'expires_at',
        )->orderBy('expires_at')->orderBy('id')->get();

        foreach ($waiting as $request) {
            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $request->id,
                moment: 'lapses',
                on: $request->expires_at->toDateString(),
                standing: DateStanding::OURS,
                because: 'a_request_is_open_for_a_time',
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
