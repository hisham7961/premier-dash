<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Models\LegalCorrespondence;
use Illuminate\Console\Command;

/**
 * Grades again the letters from authorities that still wait for an answer.
 *
 * How serious a letter is depends on how long is left, and that changes overnight with nobody
 * touching anything. Without this a letter graded a month before its deadline would still be shown
 * with a month's grade on the day it is due.
 */
final class GradeCorrespondence extends Command
{
    protected $signature = 'premier:grade-correspondence';

    protected $description = 'Grade again the letters from authorities that still wait for an answer, now that a day has passed';

    public function handle(CorrespondenceThread $letters, LegalEntityContext $context, CapabilityStates $parts): int
    {
        $entities = $parts->awake(CapabilityRegister::CORRESPONDENCE, $context->runUnscoped(static fn (): array => LegalCorrespondence::query()
            ->unanswered()
            ->distinct()
            ->orderBy('legal_entity_id')
            ->pluck('legal_entity_id')
            ->map(intval(...))
            ->all()));

        $changed = 0;

        foreach ($entities as $legalEntityId) {
            $changed += $this->grade($letters, $context, (int) $legalEntityId);
        }

        $this->info(sprintf('%d letter(s) changed grade across %d legal entities.', $changed, count($entities)));

        return self::SUCCESS;
    }

    private function grade(CorrespondenceThread $letters, LegalEntityContext $context, int $legalEntityId): int
    {
        return $context->runOnly($legalEntityId, static fn (): int => $letters->gradeWaiting($legalEntityId));
    }
}
