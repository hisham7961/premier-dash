<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Business\ExpenseKinds\KindsApplied;
use App\Models\Company;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Put the kinds approved for an account onto its postings, and have every figure read anew.
 *
 * Until it has run, the postings are still of unknown kind and every figure says so.
 */
final class ApplyExpenseKinds implements ShouldQueue
{
    use Queueable;

    /** Applying twice leaves what applying once left. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 300;

    public function __construct(
        public readonly int $companyId,
        public readonly int $accountId,
    ) {}

    public function handle(KindsApplied $kinds): void
    {
        $changed = $kinds->to($this->companyId, $this->accountId);

        // Afterwards, so that no figure of the old postings is kept under the new version.
        KpiCacheVersion::bump();

        if ($changed > 0 && ($account = Company::query()->withoutGlobalScopes()->whereKey($this->companyId)->value('odoo_connection_id')) !== null) {
            KpiCacheVersion::raise((int) $account);
        }
    }

    /** The approval stands, and the next synchronisation applies what stands. */
    public function failed(?Throwable $e): void
    {
        Log::warning('finance.expense_kinds_not_applied', [
            'company_id' => $this->companyId, 'account_id' => $this->accountId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
