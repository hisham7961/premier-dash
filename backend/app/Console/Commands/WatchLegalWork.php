<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Monitoring\Watch\WatchedCompanies;
use App\Models\LegalEntity;
use App\Providers\Legal\WatchedSubject;
use App\Providers\Legal\WorkWatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Write one line into the log for each thing the legal work depends on, whether it is over its limit or not.
 *
 * What belongs to legal entities is counted for one entity after another, each held to itself, and only the
 * counts are added. No line says whose anything is.
 */
final class WatchLegalWork extends Command
{
    protected $signature = 'premier:watch-legal-work';

    protected $description = 'Count what the legal work depends on and write a line in the log for each';

    public function handle(WorkWatch $watch, LegalEntityContext $entities, CompanyContext $companies): int
    {
        /** @var list<LegalEntity> $all */
        $all = $entities->runUnscoped(static fn (): array => LegalEntity::query()->registered()->live()->orderBy('id')->get()->all());
        $over = 0;

        foreach ($watch->subjects() as $subject) {
            $count = $subject->ofEntities ? $this->added($subject, $all, $entities, $companies) : $subject->count();
            $over += $subject->isOver($count) ? 1 : 0;

            Log::log($subject->isOver($count) ? 'warning' : 'info', $subject->event(), [
                'subject' => $subject->key, 'count' => $count, 'limit' => $subject->limit,
                'over' => $subject->isOver($count), 'notice' => $subject->alert,
            ]);
        }

        $this->info(count($watch->subjects()).' things looked at, '.$over.' over their limit.');

        return self::SUCCESS;
    }

    /** @param  list<LegalEntity>  $all */
    private function added(WatchedSubject $subject, array $all, LegalEntityContext $entities, CompanyContext $companies): int
    {
        return array_sum(array_map(
            static fn (LegalEntity $entity): int => (int) $entities->runOnly(
                (int) $entity->id,
                static fn (): ?int => $companies->runOver(WatchedCompanies::of($entity)['read'], $subject->count(...)),
            ),
            $all,
        ));
    }
}
