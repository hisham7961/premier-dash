<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Closing\ClosingDeadlines;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\Detectors\Detector;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\ClosingPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A filing is due soon and the books it is made from are not closed.
 *
 * It says how many steps and how much missing information are still open, and which day it is all
 * needed by. What is missing is said on the page and not here: an entry in that register can name a
 * customer or a bank.
 *
 * It lives here because it has to know both sides, and `Notifications` may not import `Legal`.
 */
final class ClosingDeadlineDetector implements Detector
{
    use BidiText;

    /** How long before the day it starts to say so. Somebody's own rule can only make this shorter. */
    public const LEAD_DAYS = 30;

    /** It is said once on reaching each of these, and not every morning for a month. */
    private const MARKS = [0, 1, 3, 7, 14, self::LEAD_DAYS];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
        private readonly ClosingReadiness $readiness,
    ) {}

    public function type(): string
    {
        return NotificationTypes::LEGAL_CLOSING_UNFINISHED;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $today = $window->businessToday();

        foreach ($this->booksWithOpenPeriods($today) as [$book, $entityId]) {
            $due = $this->companies->runOver($book->isOwn() ? [] : [$book->companyId], fn (): array => $this->entities->runOnly(
                $entityId,
                fn (): array => $this->openWorkByDueDate($book, $today),
            ));

            foreach ($due as $date => $open) {
                yield $this->said($book, (string) $date, $open, $today);
            }
        }
    }

    /** @return list<array{0: Book, 1: int}> one set of books and the entity they are, or are verified to be, of */
    private function booksWithOpenPeriods(CarbonImmutable $today): array
    {
        return DB::table('legal_closing_periods as p')
            ->leftJoin('legal_entity_companies as l', static function ($join): void {
                $join->on('l.company_id', '=', 'p.company_id')->where('l.link_state', '=', 'verified');
            })
            ->where('p.status', '<>', ClosingLifecycle::APPROVED)
            ->where('p.period_start', '<=', $today->toDateString())
            // Without an entity there is no filing the close could be late for. Own books are the entity's.
            ->where(static fn ($either) => $either->whereNotNull('l.legal_entity_id')->orWhereNull('p.company_id'))
            ->distinct()
            ->orderBy('p.company_id')
            ->orderByRaw('coalesce(l.legal_entity_id, p.legal_entity_id)')
            ->selectRaw('p.company_id, coalesce(l.legal_entity_id, p.legal_entity_id) as legal_entity_id')
            ->get()
            ->map(static fn (object $row): array => [
                $row->company_id === null ? Book::ofEntity((int) $row->legal_entity_id) : Book::ofCompany((int) $row->company_id),
                (int) $row->legal_entity_id,
            ])
            ->all();
    }

    /** @return array<string, list<array{id: int, name: string, name_ar: string, steps: int, missing: int}>> */
    private function openWorkByDueDate(Book $book, CarbonImmutable $today): array
    {
        $periods = $book->narrow(ClosingPeriod::query())
            ->where('status', '<>', ClosingLifecycle::APPROVED)
            ->orderBy('period_start')
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $soon = array_filter(
            ClosingDeadlines::nextFor($periods),
            static fn (array $deadline): bool => $deadline['due_on'] >= $today->toDateString()
                && $deadline['due_on'] <= $today->addDays(self::LEAD_DAYS)->toDateString(),
        );
        $byDate = [];

        foreach ($this->readiness->openWork($periods->whereIn('id', array_keys($soon))) as $periodId => $open) {
            if ($open['steps'] + $open['missing'] > 0) {
                $byDate[$soon[$periodId]['due_on']][] = ['id' => $periodId, 'name' => PeriodName::of($periods[$periodId], 'en'), 'name_ar' => PeriodName::of($periods[$periodId], 'ar'), ...$open];
            }
        }

        return $byDate;
    }

    /** @param  list<array{id: int, name: string, name_ar: string, steps: int, missing: int}>  $open */
    private function said(Book $book, string $date, array $open, CarbonImmutable $today): Candidate
    {
        $days = (int) $today->diffInDays(CarbonImmutable::parse($date, $today->getTimezone())->startOfDay(), absolute: false);
        $mark = min(array_filter(self::MARKS, static fn (int $mark): bool => $mark >= $days));
        $steps = array_sum(array_column($open, 'steps'));
        $missing = array_sum(array_column($open, 'missing'));

        return new Candidate(
            type: $this->type(),
            companyId: $book->companyId,
            dedupeKey: 'closing_unfinished:'.($book->companyId ?? $book->key()).":{$date}:{$mark}",
            severity: $days <= 7 ? 'danger' : 'warning',
            title: 'A filing is due on '.PeriodName::day($date, 'en').' and the closing is not finished',
            titleAr: 'موعد تقديم إقرار في '.PeriodName::day($date, 'ar').' والإقفال لم يكتمل',
            // A count after its noun, so that neither language needs another form of the noun.
            body: 'Closing periods: '.implode(', ', array_column($open, 'name')).". Steps still open: {$steps}. Missing information: {$missing}.",
            bodyAr: 'فترات الإقفال: '.implode('، ', array_map(self::isolated(...), array_column($open, 'name_ar')))
                .'. خطوات لم تكتمل: '.self::isolated((string) $steps).'. بيانات ناقصة: '.self::isolated((string) $missing).'.',
            data: [
                'closing_period_ids' => array_column($open, 'id'),
                'due_on' => $date,
                'days_remaining' => $days,
                'steps_open' => $steps,
                'missing_open' => $missing,
            ],
            deepLink: count($open) === 1 ? RecordPage::PAGES[ClosingPeriod::class].$open[0]['id'] : '/legal/closing',
            days: $days,
            daysComparison: 'at_most',
            ageExempt: true,
            announceOnFirstRun: true,
            // Own books have no company, and what is said of them reaches whoever holds the entity.
            legalEntityId: $book->entityId,
        );
    }
}
