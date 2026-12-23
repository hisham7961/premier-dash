<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Filings\FilingRegister;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalFiling;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Look again at one filing that was reviewed or approved, and take it back to a draft where its
 * figures have moved or a close under it no longer stands.
 *
 * The filing's own page says so the moment it is opened. This is what makes the register say so
 * for the ones nobody opens.
 */
class RecheckFiling implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [300];

    public int $timeout = 300;

    /** @param  ?int  $companyId  null where the books are the entity's own */
    public function __construct(
        public readonly int $filingId,
        public readonly ?int $companyId,
        public readonly int $legalEntityId,
    ) {
        $this->onQueue('legal');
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
        $look = fn () => $entities->runOnly($this->legalEntityId, function () use ($register): void {
            $filing = LegalFiling::query()->with(['form', 'company', 'legalEntity'])->find($this->filingId);

            if ($filing instanceof LegalFiling) {
                $register->lapse($filing);
            }
        });

        $this->companyId === null ? $look() : $companies->runOver([$this->companyId], $look);
    }

    /** The filing still says so itself the moment somebody opens it. Only the register may be behind. */
    public function failed(?Throwable $e): void
    {
        Log::warning('legal.filing_not_looked_at_again', [
            'legal_filing_id' => $this->filingId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
