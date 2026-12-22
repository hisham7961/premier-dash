<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Modules\ComplianceUpkeep;
use App\Jobs\KeepComplianceRegisters as Upkeep;
use App\Models\LegalEntity;
use Illuminate\Console\Command;

/**
 * Queue the daily upkeep of the compliance registers, one job an entity.
 *
 * Every entity, a dissolved or a planned one too: erasing a person's data when its retention ends is
 * owed whatever became of the business. {@see ComplianceUpkeep} decides
 * what else an entity needs.
 */
final class KeepComplianceRegisters extends Command
{
    protected $signature = 'premier:keep-compliance-registers
        {--entity= : One legal entity by id}
        {--dry-run : Say how many entities would be looked at, and queue nothing}';

    protected $description = 'Erase personal data past its retention, open recurring workflows, and refresh legal requirements';

    public function handle(LegalEntityContext $context): int
    {
        $named = $this->option('entity');

        /** @var list<int> $ids */
        $ids = $context->runUnscoped(static fn (): array => LegalEntity::query()
            ->when($named !== null, static fn ($query) => $query->whereKey((int) $named))
            ->orderBy('id')->pluck('id')->map(intval(...))->all());

        if ($ids === [] && $named !== null) {
            $this->error('No legal entity with id '.(int) $named.'.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info(count($ids).' legal entities would be looked at.');

            return self::SUCCESS;
        }

        foreach ($ids as $id) {
            Upkeep::dispatch($id);
        }

        $this->info(count($ids).' legal entities queued.');

        return self::SUCCESS;
    }
}
