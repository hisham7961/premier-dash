<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a record is waiting on: a request nobody has decided, or an approval nobody has used.
 *
 * Read only, so that a screen can say which of the two steps is next. Whether the approval still fits
 * the record is the gate's question, and it is asked again when the approval is spent.
 */
final class OpenApprovals
{
    /**
     * @param  class-string|string  $type
     * @param  iterable<int>  $ids
     * @param  string|null  $operation  one of the things a record may wait for, where it has several
     * @return array<int, array{id: int, status: string}> by the record's id, the newest of each
     */
    public static function of(string $type, iterable $ids, ?string $operation = null): array
    {
        $open = [];

        $rows = Approval::query()
            ->where('subject_type', $type)
            ->when($operation !== null, static fn (Builder $q): Builder => $q->where('operation', $operation))
            ->whereIn('subject_id', collect($ids)->map(static fn (int|string $id): int => (int) $id)->unique()->values()->all())
            ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
            ->whereNull('consumed_at')
            ->orderBy('id')
            ->get(['id', 'subject_id', 'status', 'expires_at', 'consumed_at']);

        foreach ($rows as $row) {
            if (! $row->hasExpired()) {
                $open[(int) $row->subject_id] = ['id' => (int) $row->id, 'status' => (string) $row->status];
            }
        }

        return $open;
    }

    /** @param class-string $type @return array{id: int, status: string}|null */
    public static function for(string $type, int $id): ?array
    {
        return self::of($type, [$id])[$id] ?? null;
    }
}
