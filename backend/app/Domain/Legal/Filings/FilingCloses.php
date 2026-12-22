<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\PeriodName;
use App\Models\ClosingPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Whether the books behind a filing are closed for every day it covers.
 *
 * A close is approved or it is not, and a day no close covers is a day nobody has signed for. A
 * quarter counts as closed when its own close stands, or when those of its three months do.
 *
 * @phpstan-type Reason array{code: string, message: string, message_ar: string}
 */
final class FilingCloses
{
    /** Enough to act on. The rest are on the close's own page. */
    private const HOLDS_NAMED = 3;

    public function __construct(private readonly ClosingReadiness $readiness) {}

    /**
     * @param  ?User  $reader  whose words the reasons are for; null where only the answer matters
     * @return array{met: bool, reasons: list<Reason>, periods: list<array<string, mixed>>}
     */
    public function covering(int $companyId, string $from, string $to, ?User $reader = null): array
    {
        $periods = ClosingPeriod::query()
            // What a period's readiness reads of it.
            ->with(['company', 'reviewer', 'reviewerAssigner'])
            ->where('company_id', '=', $companyId)
            ->where('period_start', '<=', $to)
            ->where('period_end', '>=', $from)
            ->orderBy('period_start')
            ->orderBy('period_end')
            ->get();

        $standing = $periods->filter(fn (ClosingPeriod $period): bool => $period->isApproved() && $this->readiness->approvalStillStands($period));
        $open = [[$from, $to]];

        foreach ($standing as $period) {
            $open = self::without($open, $period->period_start->toDateString(), $period->period_end->toDateString());
        }

        // One keeps the filing back while a day of it is signed for by no other close.
        $holds = static fn (ClosingPeriod $period): bool => ! $standing->contains('id', $period->id)
            && self::without($open, $period->period_start->toDateString(), $period->period_end->toDateString()) !== $open;

        $listed = $periods->map(static fn (ClosingPeriod $period): array => [
            'id' => (int) $period->id,
            'name' => PeriodName::of($period, 'en'),
            'name_ar' => PeriodName::of($period, 'ar'),
            'from' => $period->period_start->toDateString(),
            'to' => $period->period_end->toDateString(),
            'status' => (string) $period->status,
            'status_label' => ClosingLifecycle::describe((string) $period->status)[0] ?? null,
            'status_label_ar' => ClosingLifecycle::describe((string) $period->status)[1] ?? null,
            'stands' => $standing->contains('id', $period->id),
            'holds' => $holds($period),
        ])->values()->all();

        if ($open === []) {
            return ['met' => true, 'reasons' => [], 'periods' => $listed];
        }

        return ['met' => false, 'reasons' => $reader === null ? [] : $this->why($open, $periods->filter($holds)->all(), $reader), 'periods' => $listed];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $open
     * @param  array<int, ClosingPeriod>  $waiting
     * @return list<Reason>
     */
    private function why(array $open, array $waiting, User $reader): array
    {
        $reasons = [];
        $never = $open;

        foreach ($waiting as $period) {
            $never = self::without($never, $period->period_start->toDateString(), $period->period_end->toDateString());
            $holds = $this->readiness->readFor($period, $reader)['holding_the_close'];
            $said = array_slice($holds, 0, self::HOLDS_NAMED);
            $more = count($holds) - count($said);

            $reasons[] = [
                'code' => 'close_not_approved',
                'message' => implode(' ', [
                    'The close of '.PeriodName::of($period, 'en').' is not approved.',
                    ...array_column($said, 'detail'),
                    ...($more > 0 ? ['And '.$more.' more on the close itself.'] : []),
                ]),
                'message_ar' => implode(' ', [
                    'إقفال '.PeriodName::of($period, 'ar').' غير معتمد.',
                    ...array_column($said, 'detail_ar'),
                    ...($more > 0 ? ['وبنود أخرى عددها '.$more.' في صفحة الإقفال.'] : []),
                ]),
            ];
        }

        foreach ($never as [$from, $to]) {
            $reasons[] = [
                'code' => 'never_closed',
                'message' => 'No close has been opened for '.PeriodName::between($from, $to, 'en').'.',
                'message_ar' => 'لم يُفتح إقفال لدفاتر '.PeriodName::between($from, $to, 'ar').'.',
            ];
        }

        return $reasons;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $stretches
     * @return list<array{0: string, 1: string}>
     */
    private static function without(array $stretches, string $from, string $to): array
    {
        $left = [];

        foreach ($stretches as [$first, $last]) {
            if ($to < $first || $from > $last) {
                $left[] = [$first, $last];

                continue;
            }

            if ($first < $from) {
                $left[] = [$first, CarbonImmutable::parse($from)->subDay()->toDateString()];
            }

            if ($to < $last) {
                $left[] = [CarbonImmutable::parse($to)->addDay()->toDateString(), $last];
            }
        }

        return $left;
    }
}
