<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * How much of a period this platform actually holds, for one company.
 *
 * A check over months nobody has read finds nothing in them, and "found nothing" is the sentence
 * an audit may not say about records it never had. So the reach of the copy is stated beside
 * every run, and a period that lies wholly before it is not examined at all.
 */
final class AuditCoverage
{
    public const COVERED = 'covered';

    /** The period begins before the copy does. */
    public const PARTIAL = 'partial';

    /** The whole period lies before the copy begins. */
    public const NOT_COVERED = 'not_covered';

    /** Nothing dated is held for this company, so each check says for itself what is missing. */
    public const NOTHING_HELD = 'nothing_held';

    /** The datasets most checks rest on. The shallowest of them is how deep an answer goes. */
    private const STEPS = ['invoices', 'ledger_lines', 'accounting_entries', 'payments'];

    /**
     * @return list<array{company_id: int, state: string, earliest_record: ?string, reading_reached: ?string, note: ?string, note_ar: ?string}>
     */
    public static function of(AuditScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $known = Company::query()->whereIn('id', $scope->companyIds)->pluck('id')->map(intval(...))->all();

        return array_map(
            static fn (int $companyId): array => self::forCompany($companyId, $scope->range->startDate(), $scope->range->endDate()),
            array_values(array_intersect($scope->companyIds, $known)),
        );
    }

    /** The earliest dated record held for a company, whatever period is asked about. */
    public static function earliestRecord(int $companyId): ?string
    {
        $dates = [];

        foreach (['invoices' => 'invoice_date', 'accounting_entry_lines' => 'date', 'payments' => 'date'] as $table => $column) {
            $earliest = DB::table($table)->where('company_id', $companyId)->whereNull('removed_at')->min($column);

            if ($earliest !== null) {
                $dates[] = substr((string) $earliest, 0, 10);
            }
        }

        return $dates === [] ? null : min($dates);
    }

    /** @return array{company_id: int, state: string, earliest_record: ?string, reading_reached: ?string, note: ?string, note_ar: ?string} */
    private static function forCompany(int $companyId, string $from, string $to): array
    {
        $earliest = self::earliestRecord($companyId);
        $reached = HistoricalCoverage::readBackTo(self::STEPS, [$companyId])?->toDateString();

        $answer = static fn (string $state, ?string $en = null, ?string $ar = null): array => [
            'company_id' => $companyId,
            'state' => $state,
            'earliest_record' => $earliest,
            // Set only while older records are still being read. Null does not mean "everything":
            // it means no reading is known to have stopped part-way.
            'reading_reached' => $reached,
            'note' => $en,
            'note_ar' => $ar,
        ];

        if ($earliest === null) {
            return $answer(self::NOTHING_HELD);
        }

        // An unfinished reading is the stricter limit: a stray older record proves only itself.
        $start = $reached !== null && $reached > $earliest ? $reached : $earliest;

        if ($to < $start) {
            return $answer(
                self::NOT_COVERED,
                'This period ends before '.PeriodName::day($start, 'en').', where this platform\'s copy of the books begins, so none of it was examined.',
                'تنتهي هذه الفترة قبل '.PeriodName::day($start, 'ar').'، وهو بداية النسخة التي تحتفظ بها المنصة من الدفاتر، فلم يُفحَص منها شيء.',
            );
        }

        if ($from < $start) {
            return $answer(
                self::PARTIAL,
                'This platform\'s copy of the books begins on '.PeriodName::day($start, 'en').', so the days before it were not examined.',
                'تبدأ النسخة التي تحتفظ بها المنصة من الدفاتر في '.PeriodName::day($start, 'ar').'، فلم تُفحَص الأيام السابقة لها.',
            );
        }

        return $answer(self::COVERED);
    }
}
