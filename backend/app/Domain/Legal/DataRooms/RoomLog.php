<?php

declare(strict_types=1);

namespace App\Domain\Legal\DataRooms;

use App\Models\AuditLog;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Everything done about one room and in it, out of the one audit trail: who made it and changed it,
 * and which link opened which paper, took a copy or was turned away.
 */
final class RoomLog
{
    /** @return LengthAwarePaginator<int, AuditLog> */
    public static function of(LegalDataRoom $room, int $perPage = 50): LengthAwarePaginator
    {
        return self::entries($room)
            ->with('user:id,name,deleted_at')
            ->orderByDesc('id')
            ->paginate(min(200, max(1, $perPage)));
    }

    /**
     * The copy with this digest, as it left. Each one carries its own stamp, so no two are the same
     * and the digest of a file somebody brings back says which link it went out by, and when.
     */
    public static function copy(LegalDataRoom $room, string $sha256): ?AuditLog
    {
        return self::entries($room)
            ->whereIn('action', [RoomGuests::VIEWED, RoomGuests::DOWNLOADED])
            ->where('context->copy_sha256', $sha256)
            ->orderBy('id')
            ->first();
    }

    /** @return Builder<AuditLog> */
    private static function entries(LegalDataRoom $room): Builder
    {
        return AuditLog::query()
            ->where('legal_entity_id', $room->legal_entity_id)
            ->where('subject_type', LegalDataRoom::class)
            ->where('subject_id', (string) $room->id)
            // An entry about a paper this reader is not shown says that there is one, so it goes with it.
            ->where(static fn (Builder $shown): Builder => $shown
                ->whereNull('context->document_id')
                ->orWhereIn('context->document_id', self::papersShown($room)));
    }

    /** @return list<string> */
    private static function papersShown(LegalDataRoom $room): array
    {
        return LegalDataRoomDocument::query()
            ->where('legal_data_room_id', $room->id)
            ->whereHas('document')
            ->pluck('legal_document_id')
            ->map(strval(...))
            ->unique()
            ->values()
            ->all();
    }
}
