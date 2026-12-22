<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Models\AuditLog;
use App\Models\LegalAdviceNote;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * What an adviser did for one entity, out of the one audit trail.
 *
 * Nothing is kept a second time. The entries are those the adviser made while they were working for
 * this entity, and beside them the acts on their engagement: who gave it, changed it and ended it.
 */
final class AdviserActivity
{
    /** @return LengthAwarePaginator<int, AuditLog> */
    public static function of(UserLegalEntityAccess $engagement, int $perPage = 50): LengthAwarePaginator
    {
        $adviser = (int) $engagement->user_id;

        return AuditLog::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)
            ->where(static fn (Builder $about): Builder => $about
                ->where('user_id', $adviser)
                ->orWhere(static fn (Builder $done): Builder => $done
                    ->where('action', 'like', 'advisor.%')
                    ->where('subject_type', User::class)
                    ->where('subject_id', (string) $adviser)))
            // An entry about a privileged note says that there is one, so it goes with the note.
            ->where(static fn (Builder $shown): Builder => $shown
                ->whereNull('subject_type')
                ->orWhere('subject_type', '<>', LegalAdviceNote::class)
                ->orWhereIn('subject_id', self::notesShownTo($engagement)))
            ->with('user:id,name,deleted_at')
            ->orderByDesc('id')
            ->paginate(min(200, max(1, $perPage)));
    }

    /** @return list<string> the notes this reader is given, by the scope that keeps the others from them */
    private static function notesShownTo(UserLegalEntityAccess $engagement): array
    {
        return LegalAdviceNote::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)
            ->pluck('id')
            ->map(strval(...))
            ->all();
    }
}
