<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Obligations\ObligationDesk;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\Task;

/**
 * Move each duty on as far as the work on it shows, and no further.
 *
 * Somebody has it, or somebody has started on it: those two can be read off the task and the filing.
 * That it was filed, accepted or refused happened somewhere else, and a person says so with the paper.
 */
final class Stages implements OfficerStep
{
    public function __construct(private readonly ObligationDesk $desk) {}

    public function key(): string
    {
        return 'stages';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::FOLLOW_DUTIES;
    }

    public function part(): ?string
    {
        return null;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS];
    }

    public function take(OfficerTurn $turn): void
    {
        $duties = LegalObligation::query()
            ->with('legalEntity')
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->where('applicability', '=', 'yes')
            ->whereIn('lifecycle_state', [LegalObligation::DRAFT, LegalObligation::ASSIGNED])
            ->orderBy('id')
            ->get();

        $filings = LegalFiling::query()
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->whereIn('legal_obligation_id', $duties->modelKeys())
            ->orderBy('id')
            ->pluck('id', 'legal_obligation_id');

        $tasks = Task::query()
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->where('subject_type', '=', (new LegalObligation)->getMorphClass())
            ->whereIn('subject_id', $duties->modelKeys())
            ->whereIn('state', Task::LIVE)
            ->orderBy('id')
            ->get(['id', 'subject_id', 'state', 'assigned_to'])
            ->groupBy('subject_id');

        foreach ($duties as $duty) {
            $about = $tasks->get($duty->id);
            $started = $about?->firstWhere('state', Task::IN_PROGRESS);
            $held = $about?->first(static fn (Task $task): bool => $duty->owner_id !== null && (int) $task->assigned_to === (int) $duty->owner_id);

            [$to, $kind, $id] = match (true) {
                $filings->has($duty->id) => [LegalObligation::IN_PROGRESS, 'filing', (int) $filings->get($duty->id)],
                $started !== null => [LegalObligation::IN_PROGRESS, 'task', (int) $started->id],
                $held !== null && $duty->lifecycle_state === LegalObligation::DRAFT => [LegalObligation::ASSIGNED, 'task', (int) $held->id],
                default => [null, '', 0],
            };

            if ($to !== null) {
                $turn->move('duty', (int) $duty->id, $to, $kind, $id, fn (): array => $this->desk->progress($duty, $to, $turn->by)[1]);
            }
        }

        $turn->saw('waits_for_a_person', LegalObligation::query()
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->where('applicability', '=', 'yes')
            ->whereIn('lifecycle_state', [LegalObligation::IN_PROGRESS, LegalObligation::SUBMITTED, LegalObligation::REJECTED])
            ->count());
    }
}
