<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Jobs\RenewLicences;
use App\Models\LegalEntity;
use Illuminate\Console\Command;

/**
 * The daily look at which licences and certificates are about to end.
 *
 * It runs because a day has passed and for no other reason: nothing about the company has to have
 * changed for its licence to come within ninety days of its end. This chooses the companies and
 * queues one look for each; what is due is worked out there, held to that company.
 */
final class RaiseLicenceRenewals extends Command
{
    protected $signature = 'premier:licence-renewals';

    protected $description = 'Put the renewal of every licence and certificate that is about to end on the register of duties';

    public function handle(LegalEntityContext $context): int
    {
        /** @var list<int> $entities */
        $entities = $context->runUnscoped(static fn (): array => LegalEntity::query()->registered()->live()->orderBy('id')
            ->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());

        foreach ($entities as $entity) {
            RenewLicences::dispatch($entity);
        }

        $this->info(sprintf('%d companies queued.', count($entities)));

        return self::SUCCESS;
    }
}
