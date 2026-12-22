<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Obligations\LicenceRenewals;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalEntity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Look at one company's licences and put the ones that are about to end on its register of duties.
 *
 * It runs once a day, because a licence comes near its end without anybody writing anything, and
 * again when somebody changes a licence, so that a renewal is closed while they are looking at it.
 * It reads this one company and nothing else. Running it twice makes one duty.
 */
final class RenewLicences implements LegalWork, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public int $timeout = 120;

    public function __construct(public readonly int $legalEntityId)
    {
        $this->onQueue('legal');
        $this->afterCommit();
    }

    public function handle(LegalEntityContext $context, LicenceRenewals $renewals): void
    {
        $context->runOnly($this->legalEntityId, function () use ($renewals): void {
            $entity = LegalEntity::query()->registered()->live()->find($this->legalEntityId);

            if (! $entity instanceof LegalEntity) {
                // Closed or never formed. Nobody renews a licence for it.
                return;
            }

            $done = $renewals->bringUpToDate($entity);

            if ($done['nowhere'] !== []) {
                // Its profile says the same to a reader: the company's place is not on record.
                Log::info('A licence ends soon and neither it nor its company says where.', [
                    'legal_entity_id' => $this->legalEntityId, 'fact_ids' => $done['nowhere'],
                ]);
            }
        });
    }

    /** The register keeps what it had, and the next daily look takes this up again. */
    public function failed(?Throwable $e): void
    {
        Log::warning('The licences of a company were not looked at.', [
            'legal_entity_id' => $this->legalEntityId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
