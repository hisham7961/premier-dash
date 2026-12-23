<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Filings\SubmissionGate;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalFilingSubmission;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ask an authority's system what became of one filing that was sent to it from here.
 *
 * It asks and writes down what it hears. It sends nothing, and whether the filing was accepted or
 * rejected is the authority's to say.
 */
class AskAboutFiling implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> Its turn is taken before it asks. The next one makes up for it. */
    public array $backoff = [];

    public int $timeout = 120;

    /** @param  ?int  $companyId  null where the books are the entity's own */
    public function __construct(
        public readonly int $submissionId,
        public readonly ?int $companyId,
        public readonly int $legalEntityId,
    ) {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'filing-asked-about:'.$this->submissionId;
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(CompanyContext $companies, LegalEntityContext $entities, SubmissionGate $gate): void
    {
        // The queue runs as nobody, over the one company and the one entity the filing is of.
        $ask = fn () => $entities->runOnly($this->legalEntityId, function () use ($gate): void {
            $submission = LegalFilingSubmission::query()->with('filing')->find($this->submissionId);

            if ($submission instanceof LegalFilingSubmission) {
                $gate->askInTurn($submission);
            }
        });

        $this->companyId === null ? $ask() : $companies->runOver([$this->companyId], $ask);
    }

    /** The filing goes on saying that no answer is on record, and is asked about again at its next turn. */
    public function failed(?Throwable $e): void
    {
        Log::warning('legal.filing_not_asked_about', [
            'legal_filing_submission_id' => $this->submissionId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
