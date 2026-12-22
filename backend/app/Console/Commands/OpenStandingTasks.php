<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Work\StandingTasks;
use App\Jobs\OpenStandingTask;
use App\Models\LegalStandingTask;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Queue the recurring legal work whose turn has come, each on its own entity's clock.
 *
 * It only chooses. Whether the turn is still allowed, and whether somebody else already took it, is
 * asked by the job at the moment it runs.
 */
final class OpenStandingTasks extends Command
{
    protected $signature = 'premier:open-standing-tasks';

    protected $description = 'Open the recurring legal tasks whose turn has come';

    public function handle(LegalEntityContext $context, StandingTasks $standing): int
    {
        $now = CarbonImmutable::now();

        /** @var array<int, int> $due the entity of each instruction, by its id */
        $due = $context->runUnscoped(static fn (): array => LegalStandingTask::query()->enabled()
            ->with('legalEntity')
            ->orderBy('id')
            ->get()
            ->filter(static fn (LegalStandingTask $row): bool => $row->legalEntity !== null
                && $row->last_slot !== $standing->slotOf($row, $row->legalEntity, $now)
                && $standing->isDue($row, $row->legalEntity, $now))
            ->mapWithKeys(static fn (LegalStandingTask $row): array => [(int) $row->id => (int) $row->legal_entity_id])
            ->all());

        foreach ($due as $id => $legalEntityId) {
            OpenStandingTask::dispatch($id, $legalEntityId, $now->toIso8601String());
        }

        $this->info(count($due).' recurring legal tasks queued.');

        return self::SUCCESS;
    }
}
