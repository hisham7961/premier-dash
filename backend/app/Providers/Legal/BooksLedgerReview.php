<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Legal\Closing\BookClock;
use App\Domain\Legal\Closing\LedgerReview;
use App\Domain\Reporting\Statements\LedgerCoverage;
use App\Domain\Reporting\Statements\PeriodFigures;
use App\Domain\Support\PeriodName;
use App\Models\ClosingPeriod;
use Carbon\CarbonImmutable;

/**
 * The books audit, answered in the closing workspace's own terms.
 *
 * Here and not in the legal module because it joins two modules that may not import each other.
 * It runs every check over the period's own company for no reader in particular: what a close is
 * signed against is the state of the books, and the readiness decides what each reader is shown.
 */
final class BooksLedgerReview implements LedgerReview
{
    public function __construct(
        private readonly BooksAudit $audit,
        private readonly PeriodFigures $figures,
        private readonly OwnBooksClose $own,
    ) {}

    public function for(ClosingPeriod $period): array
    {
        if ($period->book()->isOwn()) {
            return $this->own->review($period);
        }

        $company = (int) $period->company_id;
        $range = DateRange::of(
            (string) $period->period_start?->toDateString(),
            (string) $period->period_end?->toDateString(),
        );

        $report = $this->audit->runForTheBooks(new AuditScope([$company], $range, booksAlone: true));
        $coverage = LedgerCoverage::of($company);
        $gaps = self::gaps($coverage, $range, BookClock::endOf($period->book(), $range->endDate()));
        $unread = array_filter($report['not_checked'], static fn (array $row): bool => $row['required'] && ! $row['nothing_to_check']);

        return [
            // Clean is a statement about every check a close needs, so one that could not run takes it away.
            'clean' => $report['clean'] && $unread === [] && $gaps === [],
            'checks_run' => $report['checks_run'],
            'findings' => array_map(self::finding(...), $report['findings']),
            'not_checked' => array_map(self::unchecked(...), $report['not_checked']),
            'withheld' => [],
            'gaps' => $gaps,
            'figures' => $this->figures($period),
            'read_at' => $coverage->lastReadAt?->toIso8601String(),
            'reason' => null,
            'reason_ar' => null,
        ];
    }

    public function figures(ClosingPeriod $period): array
    {
        return $period->book()->isOwn() ? $this->own->figures($period) : $this->figures->of(
            (int) $period->company_id,
            (string) $period->period_start?->toDateString(),
            (string) $period->period_end?->toDateString(),
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function finding(array $row): array
    {
        return [
            'key' => $row['check'],
            'label' => $row['title'],
            'label_ar' => $row['title_ar'],
            ...array_diff_key($row, array_flip(['check', 'title', 'title_ar', 'figures'])),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function unchecked(array $row): array
    {
        return [
            'key' => $row['check'],
            'label' => $row['title'],
            'label_ar' => $row['title_ar'],
            'reason' => $row['reason'],
            'reason_ar' => $row['reason_ar'],
            'nothing_to_check' => $row['nothing_to_check'],
            'required' => $row['required'] ?? true,
        ];
    }

    /**
     * Where the books themselves fall short of the period, whatever the checks made of them.
     *
     * @return list<array{key: string, reason: string, reason_ar: string}>
     */
    private static function gaps(LedgerCoverage $coverage, DateRange $range, CarbonImmutable $over): array
    {
        $gaps = [];
        $heldFrom = $coverage->heldFrom?->toDateString();

        if (! $coverage->everRead) {
            return [[
                'key' => self::NEVER_READ,
                'reason' => 'This company\'s ledger has never been read from Odoo, so there are no books to close.',
                'reason_ar' => 'لم يُقرأ دفتر الأستاذ لهذه الشركة من أودو قط، فلا دفاتر يمكن إقفالها.',
            ]];
        }

        if ($heldFrom !== null && ! $coverage->reachesBackTo($range->startDate())) {
            $gaps[] = [
                'key' => 'books_before_coverage',
                'reason' => 'The ledger has only been read back to '.PeriodName::day($heldFrom, 'en').', so part of this period is missing from it.',
                'reason_ar' => 'لم يُقرأ دفتر الأستاذ إلا رجوعاً إلى '.PeriodName::day($heldFrom, 'ar').'، فجزء من هذه الفترة ناقص منه.',
            ];
        }

        if ($coverage->readSince($range->endDate(), $over) !== true) {
            $gaps[] = [
                'key' => 'books_not_read_since',
                'reason' => 'The books have not been read from Odoo since this period ended, so entries made on its last days may be missing.',
                'reason_ar' => 'لم تُقرأ الدفاتر من أودو منذ انتهاء هذه الفترة، فقد تنقصها قيود من أيامها الأخيرة.',
            ];
        }

        return $gaps;
    }
}
