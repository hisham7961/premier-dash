<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Models\BooksAuditSweep;
use App\Models\BooksAuditUnit;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The books audit, run over one company and remembered.
 *
 * The checks are `BooksAudit`'s and are asked exactly as a reader's question asks them. What this
 * adds is that nobody has to ask: the work is written down when a run opens, settled one check at a
 * time, and can stop anywhere and be picked up from there.
 *
 * It answers for no reader. What it stores is what the checks said, and who may see which part of
 * it is decided by whoever reads it out.
 */
final class BooksSweep
{
    /** Records one check names over one stretch. Its count is exact whatever the number. */
    public const EVIDENCE = 300;

    /** Whole months before the current one that the daily run looks at. */
    public const RECENT_MONTHS = 12;

    /** The furthest back one run may go. A window from 1900 is a mistyped year. */
    public const MAX_YEARS = 40;

    /** Checks settled in one pass. */
    public const BUDGET = 8;

    /** How long one statement may take before the check is recorded as one that could not finish. */
    private const STATEMENT_SECONDS = 60;

    /** Times a check may take its worker down with it before it is recorded as one that cannot finish. */
    private const TRIES = 3;

    /** Days a daily run is kept. What it found is kept for as long as the company is. */
    private const KEPT_DAYS = 90;

    private const NO_LONGER_ASKED = [
        'en' => 'This check is no longer part of the audit.',
        'ar' => 'لم يعد هذا الفحص جزءاً من التدقيق.',
    ];

    private const STOPPED = [
        'en' => 'This check stopped before it finished, so nothing is known about this period from it. The next run asks it again.',
        'ar' => 'توقف هذا الفحص قبل أن ينتهي، فلا يُعرف منه شيء عن هذه الفترة. ويعيده التشغيل التالي.',
    ];

    public function __construct(
        private readonly BooksAudit $audit,
        private readonly FindingRegister $register,
    ) {}

    /**
     * The current month and the twelve before it.
     *
     * One run a day where nobody asked, so calling this again changes nothing: the run of today is
     * returned, finished or not. A person who asks after it has finished gets a new one, because
     * the books may have moved since. A run left open on an earlier day is closed as it stands.
     */
    public function openRecent(int $companyId, ?User $by = null): BooksAuditSweep
    {
        $today = BusinessTime::today();

        return DB::transaction(function () use ($companyId, $by, $today): BooksAuditSweep {
            $company = $this->hold($companyId);
            $open = $this->openOne($companyId, BooksAuditSweep::RECENT);

            if ($open instanceof BooksAuditSweep && $open->covers_to->toDateString() === $today->toDateString()) {
                return $open;
            }

            if ($open instanceof BooksAuditSweep) {
                $this->close($open, BooksAuditSweep::ABANDONED);
            }

            $done = $by instanceof User ? null : $this->latest($companyId, BooksAuditSweep::RECENT);

            if ($done instanceof BooksAuditSweep && $done->covers_to->toDateString() === $today->toDateString()) {
                return $done;
            }

            return $this->write(
                $company,
                BooksAuditSweep::RECENT,
                [DateRange::of($today->startOfMonth()->subMonthsNoOverflow(self::RECENT_MONTHS), $today)],
                BooksAuditSweep::USUAL_WINDOW,
                $by,
            );
        });
    }

    /**
     * From a date to today, a calendar year at a time.
     *
     * The years before the first record held are written down like the others and come back as not
     * covered. Leaving them out would let a reader take the first year on the list for the first
     * year of the business.
     *
     * @param  ?string  $from  null for the first record held
     * @param  ?string  $formedOn  the day the business was formed, where somebody has recorded it
     * @return array{0: ?BooksAuditSweep, 1: list<string>}
     */
    public function openHistory(int $companyId, ?string $from, ?string $formedOn = null, ?User $by = null): array
    {
        $today = BusinessTime::today();
        $earliest = AuditCoverage::earliestRecord($companyId);

        [$start, $startsAt] = match (true) {
            $from !== null => [$from, BooksAuditSweep::CHOSEN_DATE],
            $formedOn !== null => [$formedOn, BooksAuditSweep::FORMATION],
            $earliest !== null => [$earliest, BooksAuditSweep::EARLIEST_RECORD],
            default => [null, null],
        };

        if ($start === null) {
            return [null, ['nothing_is_held_for_this_company']];
        }

        $start = CarbonImmutable::parse($start, BusinessTime::zone())->startOfDay();

        if ($start->greaterThan($today)) {
            return [null, ['starts_after_today']];
        }

        if ($today->year - $start->year >= self::MAX_YEARS) {
            return [null, ['too_far_back:'.self::MAX_YEARS]];
        }

        return DB::transaction(function () use ($companyId, $start, $startsAt, $today, $by): array {
            $company = $this->hold($companyId);

            if ($this->openOne($companyId, BooksAuditSweep::HISTORY) instanceof BooksAuditSweep) {
                return [null, ['one_is_already_running']];
            }

            $years = [];

            for ($year = $today->year; $year >= $start->year; $year--) {
                $first = CarbonImmutable::create($year, 1, 1, 0, 0, 0, BusinessTime::zone());
                $years[] = DateRange::of($first->max($start), $first->endOfYear()->startOfDay()->min($today));
            }

            return [$this->write($company, BooksAuditSweep::HISTORY, $years, (string) $startsAt, $by), []];
        });
    }

    /**
     * Settle the next few checks, the latest stretch first.
     *
     * Each one is its own transaction with the run held for it, so two callers take turns and
     * never settle one check twice, and whatever is settled stays settled if this stops.
     */
    public function advance(BooksAuditSweep $sweep, int $budget = self::BUDGET): BooksAuditSweep
    {
        for ($settled = 0; $settled < $budget; $settled++) {
            if (! $this->settleOne((int) $sweep->id)) {
                break;
            }
        }

        return $this->find((int) $sweep->id) ?? $sweep;
    }

    /** Stop a run. What it settled is kept, and what it never reached stays not attempted. */
    public function abandon(BooksAuditSweep $sweep): BooksAuditSweep
    {
        return DB::transaction(function () use ($sweep): BooksAuditSweep {
            $held = $this->find((int) $sweep->id, lock: true);

            if ($held instanceof BooksAuditSweep && $held->isOpen()) {
                $this->close($held, BooksAuditSweep::ABANDONED);
            }

            return $held ?? $sweep;
        });
    }

    /**
     * Runs still open for these companies, to be picked up again.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public function unfinished(array $companyIds): array
    {
        return BooksAuditSweep::query()->withoutCompanyScope()
            ->whereIn('company_id', $companyIds)
            ->where('state', BooksAuditSweep::OPEN)
            ->orderBy('id')
            ->pluck('id')->map(intval(...))->all();
    }

    /** Whether an open run still has checks to come. */
    public function hasChecksLeft(int $sweepId): bool
    {
        return $this->find($sweepId)?->isOpen() === true && $this->waiting($sweepId)->exists();
    }

    /** Delete the daily runs nobody will read again, and never the last one a company finished. */
    public function prune(): int
    {
        return BooksAuditSweep::query()->withoutCompanyScope()
            ->where('span', BooksAuditSweep::RECENT)
            ->where('finished_at', '<', now()->subDays(self::KEPT_DAYS))
            ->whereExists(fn ($later) => $later->selectRaw('1')
                ->from('books_audit_sweeps as later')
                ->whereColumn('later.company_id', 'books_audit_sweeps.company_id')
                ->where('later.span', BooksAuditSweep::RECENT)
                ->where('later.state', BooksAuditSweep::COMPLETE)
                ->whereColumn('later.id', '>', 'books_audit_sweeps.id'))
            ->delete();
    }

    /** The last run of this kind to finish, for a company somebody has already been allowed to see. */
    public function latest(int $companyId, string $span): ?BooksAuditSweep
    {
        return BooksAuditSweep::query()->withoutCompanyScope()
            ->where('company_id', $companyId)
            ->complete($span)
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->first();
    }

    // ---------------------------------------------------------------- the work

    /** Whether there is more to do. */
    private function settleOne(int $sweepId): bool
    {
        $reached = null;
        $this->countTheAttempt($sweepId);

        try {
            return DB::transaction(function () use ($sweepId, &$reached): bool {
                $sweep = $this->find($sweepId, lock: true);

                if (! $sweep instanceof BooksAuditSweep || ! $sweep->isOpen()) {
                    return false;
                }

                $unit = $this->waiting($sweepId)->first();

                if ($unit instanceof BooksAuditUnit) {
                    $reached = (int) $unit->id;
                    $this->examine($sweep, $unit);
                }

                return $this->finishIfDone($sweep);
            });
        } catch (Throwable $failure) {
            if ($reached === null) {
                throw $failure;
            }

            // The kind of failure and never its message, which may quote what the query was given.
            Log::warning('audit.check_could_not_finish', ['unit_id' => $reached, 'exception' => $failure::class]);

            return $this->recordFailure($sweepId, $reached);
        }
    }

    /**
     * Outside the transaction the check runs in, which is what a worker that is killed loses. Two
     * callers at once may count one check twice; what is settled is not looked at again.
     */
    private function countTheAttempt(int $sweepId): void
    {
        $this->waiting($sweepId)->first()?->increment('attempts');
    }

    private function examine(BooksAuditSweep $sweep, BooksAuditUnit $unit): void
    {
        if ($unit->attempts > self::TRIES) {
            $this->settle($unit, CheckResult::notChecked(self::STOPPED, CheckResult::FAILED));

            return;
        }

        $check = $this->audit->check((string) $unit->check_key);

        if (! $check instanceof LedgerCheck) {
            $this->settle($unit, CheckResult::notChecked(self::NO_LONGER_ASKED, CheckResult::FAILED));

            return;
        }

        DB::statement("set local statement_timeout = '".self::STATEMENT_SECONDS."s'");

        $result = $this->audit->examine($check, new AuditScope(
            [(int) $sweep->company_id],
            DateRange::of($unit->starts_on, $unit->ends_on),
            self::EVIDENCE,
            besideIds: $sweep->besideCompanyIds(),
        ));

        $method = $this->register->method($check);
        $this->register->keep($sweep, $unit, $method, $result->evidence);
        $this->settle($unit, $result, (int) $method->id);
    }

    private function settle(BooksAuditUnit $unit, CheckResult $result, ?int $methodId = null): void
    {
        $unit->forceFill([
            'state' => match ($result->status) {
                CheckResult::CLEAN => BooksAuditUnit::CLEAN,
                CheckResult::FOUND => BooksAuditUnit::FOUND,
                default => BooksAuditUnit::NOT_CHECKED,
            },
            'books_audit_method_id' => $methodId,
            'code' => $result->code,
            'reason' => $result->said['en'] ?? null,
            'reason_ar' => $result->said['ar'] ?? null,
            'examined' => $result->examined,
            'affected' => $result->affected,
            'evidence_capped' => $result->evidenceCapped,
            'conditions' => $result->figures['conditions'] ?? [],
            'unjudged' => $result->unjudged,
            'affected_periods' => $result->affectedPeriods,
            'settled_at' => now(),
        ])->save();
    }

    private function recordFailure(int $sweepId, int $unitId): bool
    {
        return DB::transaction(function () use ($sweepId, $unitId): bool {
            $sweep = $this->find($sweepId, lock: true);
            $unit = BooksAuditUnit::query()->withoutCompanyScope()
                ->whereKey($unitId)
                ->where('state', BooksAuditUnit::NOT_ATTEMPTED)
                ->first();

            if (! $sweep instanceof BooksAuditSweep || ! $sweep->isOpen()) {
                return false;
            }

            if ($unit instanceof BooksAuditUnit) {
                $this->settle($unit, CheckResult::notChecked(self::STOPPED, CheckResult::FAILED));
            }

            return $this->finishIfDone($sweep);
        });
    }

    /** Whether there is more to do. */
    private function finishIfDone(BooksAuditSweep $sweep): bool
    {
        $sweep->forceFill(['last_advanced_at' => now()])->save();

        if ($this->waiting((int) $sweep->id)->exists() || $this->lookFurtherBack($sweep)) {
            return true;
        }

        $this->register->closeWhatIsGone($sweep);
        $this->close($sweep, BooksAuditSweep::COMPLETE);

        return false;
    }

    /**
     * Before anything is called gone, ask about the months it was also found in and this run was not
     * opened to look at. An account put right in the last year may still be as it was in the year
     * before, and a run that never looked there cannot say it is not.
     *
     * Work like any other, so a second look that takes too long is cut off on its own.
     */
    private function lookFurtherBack(BooksAuditSweep $sweep): bool
    {
        $since = $this->register->monthsNotLookedAt($sweep);
        $upTo = $sweep->covers_from->subDay()->toDateString();
        $rows = [];

        foreach ($this->audit->checks() as $position => $check) {
            if (isset($since[$check->key()])) {
                $rows[] = self::unit($sweep, $check, $position, $since[$check->key()].'-01', $upTo);
            }
        }

        return $rows !== [] && BooksAuditUnit::query()->insert($rows);
    }

    /** @return Builder<BooksAuditUnit> what is left of a run, the latest stretch first */
    private function waiting(int $sweepId): Builder
    {
        return BooksAuditUnit::query()->withoutCompanyScope()
            ->where('books_audit_sweep_id', $sweepId)
            ->where('state', BooksAuditUnit::NOT_ATTEMPTED)
            ->orderByDesc('ends_on')
            ->orderBy('position');
    }

    // ---------------------------------------------------------------- the record

    /**
     * Write a run and every piece of work in it.
     *
     * @param  list<DateRange>  $stretches
     */
    private function write(Company $company, string $span, array $stretches, string $startsAt, ?User $by): BooksAuditSweep
    {
        $companyId = (int) $company->id;
        $starts = array_map(static fn (DateRange $stretch): string => $stretch->startDate(), $stretches);
        $ends = array_map(static fn (DateRange $stretch): string => $stretch->endDate(), $stretches);
        $now = now();

        /** @var BooksAuditSweep $sweep */
        $sweep = BooksAuditSweep::query()->create([
            'company_id' => $companyId,
            'span' => $span,
            'covers_from' => min($starts),
            'covers_to' => max($ends),
            'starts_at' => $startsAt,
            'earliest_record' => AuditCoverage::earliestRecord($companyId),
            'beside_company_ids' => $this->audit->joinedTo($companyId, Company::query()
                ->where('odoo_connection_id', $company->odoo_connection_id)
                ->whereKeyNot($companyId)
                ->orderBy('id')
                ->pluck('id')->map(intval(...))->all()),
            'state' => BooksAuditSweep::OPEN,
            'units_total' => count($stretches) * count($this->audit->checks()),
            'opened_by' => $by?->id,
            'opened_at' => $now,
            'new_since' => $this->latest($companyId, BooksAuditSweep::RECENT)?->finished_at,
        ]);

        foreach ($stretches as $stretch) {
            $rows = [];

            foreach ($this->audit->checks() as $position => $check) {
                $rows[] = self::unit($sweep, $check, $position, $stretch->startDate(), $stretch->endDate());
            }

            BooksAuditUnit::query()->insert($rows);
        }

        return $sweep;
    }

    /** @return array<string, mixed> */
    private static function unit(BooksAuditSweep $sweep, LedgerCheck $check, int $position, string $from, string $to): array
    {
        return [
            'books_audit_sweep_id' => $sweep->id,
            'company_id' => $sweep->company_id,
            'check_key' => $check->key(),
            'position' => $position,
            'starts_on' => $from,
            'ends_on' => $to,
            'state' => BooksAuditUnit::NOT_ATTEMPTED,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /** One caller at a time decides whether a company needs a new run. The sync is not held up by it. */
    private function hold(int $companyId): Company
    {
        return Company::query()->whereKey($companyId)->lock('for no key update')->firstOrFail(['id', 'odoo_connection_id']);
    }

    private function close(BooksAuditSweep $sweep, string $state): void
    {
        $sweep->forceFill(['state' => $state, 'finished_at' => now()])->save();
    }

    private function openOne(int $companyId, string $span): ?BooksAuditSweep
    {
        return BooksAuditSweep::query()->withoutCompanyScope()
            ->where('company_id', $companyId)
            ->where('span', $span)
            ->where('state', BooksAuditSweep::OPEN)
            ->first();
    }

    private function find(int $sweepId, bool $lock = false): ?BooksAuditSweep
    {
        return BooksAuditSweep::query()->withoutCompanyScope()
            ->whereKey($sweepId)
            ->when($lock, static fn ($query) => $query->lockForUpdate())
            ->first();
    }
}
