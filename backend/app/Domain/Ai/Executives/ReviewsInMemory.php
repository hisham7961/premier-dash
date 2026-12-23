<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Workspace\Memory\MemoryEntry;
use App\Domain\Legal\Workspace\Memory\MemoryStore;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalExecutiveRun;
use App\Models\User;

/**
 * The reviews the executives went through together, as part of the entity's history.
 *
 * A reader who may have one step of a review sees that it took place, and what it came to only if they
 * may have every step it came to it by.
 */
final readonly class ReviewsInMemory implements MemoryStore
{
    public function __construct(private ReviewRead $reviews) {}

    public function kind(): string
    {
        return self::REVIEW;
    }

    public function events(LegalEntity $entity, User $reader, string $zone): array
    {
        return ['executives_reviewed' => LegalExecutiveRun::query()
            ->where('legal_executive_runs.legal_entity_id', $entity->id)
            ->whereIn('legal_executive_runs.state', [LegalExecutiveRun::FINISHED, LegalExecutiveRun::INCOMPLETE])
            ->selectRaw('legal_executive_runs.id as id, (legal_executive_runs.finished_at at time zone ?)::date as day, legal_executive_runs.finished_at as moment, true as stated', [$zone])];
    }

    public function read(string $event, array $ids, LegalEntity $entity, User $reader): array
    {
        $out = [];

        foreach (LegalExecutiveRun::query()->with(['steps', 'onBehalfOf'])->where('legal_entity_id', $entity->id)->whereKey($ids)->get() as $run) {
            if (! $this->reviews->showsAnythingOf($run, $reader)) {
                continue;
            }

            $line = $this->reviews->line($run, $reader);
            $said = $line['conclusion'];
            ['from' => $from, 'to' => $to] = $line['period'];
            $out[(int) $run->id] = MemoryEntry::of(
                title: ['en' => $line['cause']['en'], 'ar' => $line['cause']['ar']],
                detail: ['en' => PeriodName::between($from, $to, 'en'), 'ar' => PeriodName::between($from, $to, 'ar')],
                state: $said === null || $said['withheld'] ? null : MemoryEntry::state((string) $said['code'], $said),
                by: $line['asked_by'],
                href: RecordPage::of(RecordPage::about($run), (int) $entity->id),
            );
        }

        return $out;
    }
}
