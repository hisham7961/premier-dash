<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Strategy\Officer\Terms;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Tasks of the center, where nobody gives one unasked for beyond what the mandate of the company allows.
 *
 * What a person gives is not touched. What a piece opens by itself is opened where the mandate lets that be done
 * alone, and only so often in a day; else it stays an offer somebody follows.
 */
final readonly class TasksWithinTheMandate implements StrategyTasks
{
    public function __construct(private StrategyTasks $tasks, private Mandates $mandates, private KindsOfWork $kinds, private EntityClock $clock, private InsideOneCompany $inside) {}

    public function open(Model $record, string $kind, TaskAsk $ask, ?User $by, ?User $for = null): array
    {
        $companyId = (int) $record->getAttribute('legal_entity_id');
        $no = $by === null && $companyId !== 0 ? $this->inside->run($companyId, fn (): ?string => $this->whyNot($companyId)) : null;

        return $no === null ? $this->tasks->open($record, $kind, $ask, $by, $for) : [null, [$no]];
    }

    public function about(Model $record, User $reader): array
    {
        return $this->tasks->about($record, $reader);
    }

    private function whyNot(int $companyId): ?string
    {
        $mandate = $this->mandates->of($companyId);
        $day = $this->clock->today(LegalEntity::query()->findOrFail($companyId));

        return match (true) {
            $mandate->modeOf(Duties::LOCAL_TASKS) !== Terms::ALONE => 'the_mandate_leaves_it_to_a_person',
            Task::query()->where('legal_entity_id', $companyId)->whereNull('created_by')->whereIn('kind', array_keys($this->kinds->all()))
                ->where('created_at', '>=', $day->utc())->count() >= $mandate->terms->limits['tasks_a_day'] => 'enough_tasks_for_today',
            default => null,
        };
    }
}
