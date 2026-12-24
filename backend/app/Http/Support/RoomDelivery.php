<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\DataRooms\RoomGuests;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDataRoomLink;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handing a paper of a room to somebody outside, with a stamp on every page of it.
 *
 * Making the copy takes a moment, and a room can be ended or a paper taken out in that moment. So
 * everything is asked twice, before the file is opened and again once the copy is made, and the copy is
 * counted and written down before the first byte of it goes.
 */
final class RoomDelivery
{
    private const HEADERS = [
        'Content-Type' => 'application/pdf',
        'X-Content-Type-Options' => 'nosniff',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    public function __construct(
        private readonly RoomGuests $guests,
        private readonly LegalDocumentDelivery $papers,
        private readonly EntityClock $clock,
    ) {}

    public function hand(LegalDataRoomLink $link, int $paper, bool $toTakeAway): StreamedResponse|JsonResponse
    {
        [$kept, $why] = $this->guests->paper($link, $paper, $toTakeAway);

        if ($why !== null || $kept === null) {
            return $this->refuse($link, $kept, (string) $why);
        }

        $stamp = RoomStamp::on($link, $link->room, $this->clock->zoneOf($link->room->legalEntity)['zone']);

        try {
            [$bytes, $why] = $this->papers->stamped($kept->document, (string) $kept->sha256, $stamp, [
                'data_room_id' => (int) $link->legal_data_room_id,
                'link_id' => (int) $link->id,
            ]);
        } catch (MissingPdfBrowser) {
            // Never the paper without its stamp.
            return $this->refuse($link, $kept, 'no_printer', 503);
        }

        if ($bytes === null) {
            return $this->refuse($link, $kept, (string) $why);
        }

        if (($closed = $this->guests->whyClosed($link)) !== null) {
            $this->guests->refused($link, $closed, $kept);

            return self::opensNothing();
        }

        [$kept, $why] = $this->guests->paper($link, $paper, $toTakeAway);
        $why ??= $toTakeAway && ! $this->guests->count($kept) ? 'allowance_used' : null;

        if ($why !== null) {
            return $this->refuse($link, $kept, $why);
        }

        $this->guests->served($link, $kept, $toTakeAway, hash('sha256', $bytes));

        return response()->streamDownload(
            static function () use ($bytes): void {
                echo $bytes;
            },
            self::named($kept),
            self::HEADERS + ['Content-Length' => (string) strlen($bytes)],
            $toTakeAway ? 'attachment' : 'inline',
        );
    }

    /** One answer for every link that opens nothing. Which of the reasons it was is not the guest's to learn. */
    public static function opensNothing(): JsonResponse
    {
        return response()->json(['error' => 'not_found'] + self::said('opens_nothing'), 404);
    }

    private function refuse(LegalDataRoomLink $link, ?LegalDataRoomDocument $kept, string $why, int $status = 403): JsonResponse
    {
        $this->guests->refused($link, $why, $kept);

        // What is the matter with a paper here is for whoever shared it. Three reasons are the guest's own.
        $said = in_array($why, ['not_in_this_room', 'not_to_be_taken_away', 'allowance_used'], true) ? $why : 'not_available';

        return response()->json(['error' => $said] + self::said($said, ['count' => (string) $kept?->download_limit]), $status);
    }

    /**
     * @param  array<string, string>  $with
     * @return array{message: string, message_ar: string}
     */
    private static function said(string $what, array $with = []): array
    {
        return [
            'message' => (string) __(RoomView::WORDS.'.guest.'.$what, $with, 'en'),
            'message_ar' => (string) __(RoomView::WORDS.'.guest.'.$what, $with, 'ar'),
        ];
    }

    /** Named after its title here, never after the file as it arrived, which can say whose it was. */
    private static function named(LegalDataRoomDocument $kept): string
    {
        $title = trim((string) preg_replace('~[\s\x00-\x1F\x7F/\\\\%"]+~u', ' ', (string) ($kept->document?->title ?: $kept->document?->title_ar)));

        return mb_strimwidth($title === '' ? 'document' : $title, 0, 120, '').'.pdf';
    }
}
