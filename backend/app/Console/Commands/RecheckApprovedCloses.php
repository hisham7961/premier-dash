<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Jobs\RecheckApprovedClose;
use App\Models\ClosingPeriod;
use Illuminate\Console\Command;

/**
 * Queue a second look at every signed close.
 *
 * It only chooses which periods to look at. Whether one still stands is decided by the job, for the
 * one company that period belongs to.
 */
final class RecheckApprovedCloses extends Command
{
    protected $signature = 'premier:recheck-closes';

    protected $description = 'Return a signed close to review where its figures have moved since';

    public function handle(CompanyContext $companies, CapabilityStates $parts): int
    {
        $signed = $companies->runUnscoped(static fn (): array => ClosingPeriod::query()
            ->where('status', '=', ClosingLifecycle::APPROVED)
            ->orderBy('id')
            ->get(['id', 'company_id'])
            ->map(static fn (ClosingPeriod $period): array => [(int) $period->id, (int) $period->company_id])
            ->all());
        $on = $parts->awakeCompanies(CapabilityRegister::CLOSING, array_values(array_unique(array_column($signed, 1))));
        $signed = array_filter($signed, static fn (array $close): bool => in_array($close[1], $on, true));

        foreach ($signed as [$period, $company]) {
            RecheckApprovedClose::dispatch($period, $company);
        }

        $this->info(count($signed).' signed periods queued for a second look.');

        return self::SUCCESS;
    }
}
