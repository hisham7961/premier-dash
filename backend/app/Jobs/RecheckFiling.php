<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Filings\FilingRegister;
use App\Models\LegalFiling;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Look again at one filing that was reviewed or approved, and take it back to a draft where its
 * figures have moved or a close under it no longer stands.
 *
 * The filing's own page says so the moment it is opened. This is what makes the register say so
 * for the ones nobody opens.
 */
class RecheckFiling implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public readonly int $filingId,
        public readonly int $companyId,
        public readonly int $legalEntityId,
    ) {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'filing-recheck:'.$this->filingId;
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(CompanyContext $companies, LegalEntityContext $entities, FilingRegister $register): void
    {
        // The queue runs as nobody. The company and the entity are the filing's own, and they are
        // the only ones this looks at.
        $companies->runOver([$this->companyId], fn () => $entities->runOver([$this->legalEntityId], function () use ($register): void {
            $filing = LegalFiling::query()->with(['form', 'company', 'legalEntity'])->find($this->filingId);

            if ($filing instanceof LegalFiling) {
                $register->lapse($filing);
            }
        }));
    }
}
