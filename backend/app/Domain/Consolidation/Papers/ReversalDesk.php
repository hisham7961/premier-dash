<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Models\ConsolidationAdjustment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Drafts the entry that turns an approved one round, line by line.
 *
 * It is an entry like any other, so somebody else approves it before it counts, and the two of them
 * stay. An approved entry is taken back in no other way.
 */
final readonly class ReversalDesk
{
    public function __construct(private PaperDesk $desk) {}

    /** @return array{0: Model|null, 1: list<string>} */
    public function draft(ConsolidationAdjustment $entry, string $on, string $reason, string $evidence, User $by): array
    {
        $problem = match (true) {
            ! $entry->isApproved() => 'only_an_approved_entry_is_reversed',
            $entry->reverses_id !== null => 'a_reversal_is_not_reversed',
            $entry->reversal()->exists() => 'it_is_reversed_already',
            $on < $entry->effective_on->toDateString() => 'reversed_before_its_day',
            default => null,
        };

        if ($problem !== null) {
            return [null, [$problem]];
        }

        try {
            return $this->desk->draft(ConsolidationAdjustment::class, $entry->group, [
                'kind' => $entry->kind, 'effective_on' => $on, 'reason' => $reason, 'evidence' => $evidence, 'lines' => EntryPaper::turned($entry),
            ], $by, ['reverses_id' => $entry->id]);
        } catch (UniqueConstraintViolationException) {
            return [null, ['it_is_reversed_already']];
        }
    }
}
