<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;

/**
 * How far back one company's mirrored books reach, and when they were last read.
 *
 * A balance is a sum over everything that came before it, so it is only as good as the history
 * behind it; and a month read before it ended is a month with days missing. Neither shows in the
 * figures themselves, which is why both are answered here and stated beside them.
 */
final readonly class LedgerCoverage
{
    /** The records a statement is built from. */
    private const STEPS = ['ledger_lines', 'invoices'];

    private function __construct(
        public bool $everRead,
        /** The first day the mirror can answer for, or null where nothing records a limit. */
        public ?CarbonImmutable $heldFrom,
        /** The older of the last successful reads, or null where none is recorded. */
        public ?CarbonImmutable $lastReadAt,
    ) {}

    public static function of(int $companyId): self
    {
        $connection = Company::query()->whereKey($companyId)->value('odoo_connection_id');

        $reads = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection)
            ->whereIn('step_key', self::STEPS)
            ->where(static fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
            ->whereNotNull('last_success_at')
            ->get(['step_key', 'last_success_at']);

        $oldest = $reads->min('last_success_at');

        return new self(
            everRead: $reads->contains('step_key', 'ledger_lines') || (new LedgerBalances)->holdsAnything($companyId),
            heldFrom: HistoricalCoverage::readBackTo(['ledger_lines'], [$companyId]),
            lastReadAt: $reads->pluck('step_key')->unique()->count() < count(self::STEPS) || $oldest === null
                ? null
                : CarbonImmutable::parse($oldest),
        );
    }

    /** Whether everything that happened from this day on was asked for. */
    public function reachesBackTo(string $date): bool
    {
        return $this->heldFrom === null
            || ! CarbonImmutable::parse($date, BusinessTime::zone())->startOfDay()->lessThan($this->heldFrom);
    }

    /**
     * Whether the books were read again after this business day was over.
     *
     * Null where no read is recorded at all, which is not the same as "no": nobody can say.
     *
     * @param  CarbonImmutable|null  $over  when that day was over where the books are kept, if not by the clock of the business
     */
    public function readSince(string $date, ?CarbonImmutable $over = null): ?bool
    {
        return $this->lastReadAt === null
            ? null
            : $this->lastReadAt->greaterThanOrEqualTo($over ?? BusinessTime::dayStart($date)->addDay());
    }
}
