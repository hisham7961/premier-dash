<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\DataRooms\RoomGuests;
use App\Domain\Legal\DataRooms\RoomLog;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\User;

/**
 * What a room can show about what it shared, from digests and nothing else.
 *
 * Each paper by the digest it had when it was put in, held against the file on record now. And of a
 * file somebody brings: whether it is one of the copies that left, through whose link and when.
 */
final class RoomProof
{
    public function __construct(private readonly RoomView $view) {}

    /** @return array{documents: list<array<string, mixed>>} */
    public function of(LegalDataRoom $room, User $reader): array
    {
        $shown = DocumentDisclosure::visibleTo($reader);

        return ['documents' => $this->view->papersIn($room, everything: true)->map(static function (LegalDataRoomDocument $kept) use ($shown): array {
            $file = $kept->document?->attachment;
            // A digest says nothing to anybody that the file itself would, so one that is held is compared.
            [$bytes, $why] = ($file?->awaitsAScan() === true ? $file->intact() : $file?->toHandOver()) ?? [null, 'integrity:bytes_discarded'];
            $says = match (true) {
                $bytes !== null && hash_equals((string) $kept->sha256, hash('sha256', $bytes)) => 'kept',
                in_array($why, ['integrity:bytes_discarded', 'quarantined:file'], true) => 'gone',
                default => 'not_kept',
            };

            return [
                'id' => (int) $kept->id,
                'document_id' => (int) $kept->legal_document_id,
                ...RoomView::named($kept->document, $shown),
                'version' => $kept->version,
                'sha256' => $kept->sha256,
                'released' => $kept->approval_id !== null,
                'taken_out_at' => $kept->removed_at?->toIso8601String(),
                'says' => ['key' => $says, ...Words::text(RoomView::WORDS.'.proof.'.$says)],
            ];
        })->all()];
    }

    /** @return array<string, mixed> */
    public function about(LegalDataRoom $room, string $sha256, User $reader): array
    {
        $shown = DocumentDisclosure::visibleTo($reader);
        $left = RoomLog::copy($room, $sha256);

        if ($left !== null) {
            $said = (array) $left->context;
            $paper = $this->view->papersIn($room, everything: true)->firstWhere('legal_document_id', $said['document_id'] ?? 0);

            return self::says('left_by', $sha256) + [
                'through' => $room->links()->whereKey($said['link_id'] ?? 0)->value('holder'),
                'at' => $left->created_at?->toIso8601String(),
                'taken_away' => $left->action === RoomGuests::DOWNLOADED,
                'document' => $paper === null ? null : RoomView::named($paper->document, $shown) + ['version' => $said['version'] ?? null],
            ];
        }

        $original = $this->view->papersIn($room, everything: true)->firstWhere('sha256', $sha256);

        return $original === null ? self::says('unknown', $sha256) : self::says('is_the_original', $sha256) + [
            'document' => RoomView::named($original->document, $shown) + ['version' => $original->version],
        ];
    }

    /** @return array<string, mixed> */
    private static function says(string $what, string $sha256): array
    {
        return ['sha256' => $sha256, 'says' => ['key' => $what, ...Words::text(RoomView::WORDS.'.proof.'.$what)]];
    }
}
